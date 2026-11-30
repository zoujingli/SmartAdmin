<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Service;

use Hyperf\DbConnection\Db;
use Library\Constants\Status;
use Library\Events\Annotation\Auth;
use Library\Events\Processor\AuthProcessor;
use Library\Interfaces\RbacUserInterface;
use Library\Support\PluginManifestCatalog;
use Platform\Model\PlatformNode;
use Platform\Model\PlatformUser;
use Platform\Support\PlatformNodeRegistry;

use function Hyperf\Support\make;

/**
 * 鉴权注册表同步服务。
 * 负责将插件清单菜单节点与 `#[Auth]` 注解统一汇总到 `platform_node`。
 */
final class AuthRegistryService
{
    /**
     * 平台与客户业务共用 platform_node 注册表，但按插件身份域同步各自清单，
     * 让系统角色可以授权 project/smart 等业务节点，同时避免平台角色授权树混入业务节点。
     *
     * @var array<int, string>
     */
    private const MENU_IDENTITIES = ['platform', 'system'];

    /**
     * 执行鉴权节点同步并返回详细报告。
     *
     * @return array{
     *   added:int,
     *   updated:int,
     *   disabled:int,
     *   touched:int,
     *   added_nodes:array<int, string>,
     *   updated_nodes:array<int, string>,
     *   disabled_nodes:array<int, string>
     * }
     */
    public function syncWithReport(bool $syncAnnotation = true, bool $syncMenu = true, bool $dryRun = false): array
    {
        $now = $this->currentTimestamp();
        $actorId = $this->resolveActorId();
        $desired = $this->buildDesiredNodes($syncAnnotation, $syncMenu);
        $desiredNodes = array_keys($desired);
        $existing = $this->loadExistingNodes();
        $renamedNodes = [];
        // 只迁移本次概览节点的完整前缀；复用原节点 ID，角色关系不做删除重建。
        foreach ($desiredNodes as $node) {
            if ($node !== 'platform.overview' && !str_starts_with($node, 'platform.overview.')) {
                continue;
            }
            $legacy = 'platform.data' . substr($node, strlen('platform.overview'));
            if (!isset($existing[$legacy])) {
                continue;
            }
            if (isset($existing[$node])) {
                throw new \RuntimeException(sprintf('权限节点重命名冲突：%s 与 %s 同时存在，请先人工核对授权。', $legacy, $node));
            }
            $existing[$node] = $existing[$legacy];
            unset($existing[$legacy]);
            $renamedNodes[] = $legacy;
        }
        $diff = $this->diffDesiredNodes($desired, $existing);
        $addedNodes = array_keys($diff['missing']);
        $updatedNodes = array_keys($diff['dirty']);
        $disabledNodes = $this->resolveDisabledNodes(
            $this->resolveSyncSources($syncAnnotation, $syncMenu),
            [...$desiredNodes, ...$renamedNodes]
        );

        if ($dryRun) {
            return $this->buildReport(
                count($addedNodes),
                count($updatedNodes),
                count($disabledNodes),
                count($desiredNodes),
                $addedNodes,
                $updatedNodes,
                $disabledNodes,
            );
        }

        Db::beginTransaction();
        try {
            $added = 0;

            foreach ($diff['missing'] as $node => $row) {
                PlatformNode::query()->create($this->makeCreatePayload($node, $row, $actorId, $now));
                ++$added;
            }

            $updated = 0;
            foreach ($diff['dirty'] as $node => $change) {
                PlatformNode::query()
                    ->where('id', $change['id'])
                    ->update(['node' => $node, ...$this->makeUpdatePayload($change['row'], $actorId, $now)]);
                ++$updated;
            }

            $disabled = $this->disableNodes($disabledNodes, $actorId, $now);

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollBack();
            throw $e;
        }

        // 提交后再失效权限缓存，避免并发请求在新版本下缓存尚未提交的旧节点；缓存失败不伪报数据库回滚。
        if ($renamedNodes !== []) {
            make(AuthCacheService::class)->bumpGlobalVersion();
        }

        return $this->buildReport($added, $updated, $disabled, count($desiredNodes), $addedNodes, $updatedNodes, $disabledNodes);
    }

    /**
     * 直接执行同步并返回汇总结果。
     */
    public function sync(bool $syncAnnotation = true, bool $syncMenu = true): array
    {
        $result = $this->syncWithReport($syncAnnotation, $syncMenu, false);

        return [
            'added' => $result['added'],
            'updated' => $result['updated'],
            'disabled' => $result['disabled'],
            'touched' => $result['touched'],
        ];
    }

    /**
     * 构建期望的鉴权节点快照。
     *
     * @return array<string, array{name:string,type:string,source:string,ref:string,status:int,meta:string}>
     */
    private function buildDesiredNodes(bool $syncAnnotation, bool $syncMenu): array
    {
        $result = [];

        if ($syncAnnotation) {
            $list = AuthProcessor::getAuthList(true);
            foreach ($list as $item) {
                $prepared = $this->buildAnnotationNode($item);
                if ($prepared === null) {
                    continue;
                }

                $result[$prepared['node']] = $prepared['row'];
            }
        }

        if ($syncMenu) {
            foreach (self::MENU_IDENTITIES as $identity) {
                foreach (PluginManifestCatalog::rows($identity) as $menu) {
                    $prepared = $this->buildMenuNode($menu, $identity);
                    if ($prepared === null) {
                        continue;
                    }

                    $node = $prepared['node'];

                    if (isset($result[$node])) {
                        // 清单名称优先于注解名称，确保权限树使用 plugin.json 的业务语义。
                        $menuName = trim((string)($menu['name'] ?? ''));
                        if ($menuName !== '') {
                            $result[$node]['name'] = $menuName;
                        }
                        $result[$node]['meta'] = $this->mergeMeta(
                            (string)($result[$node]['meta'] ?? ''),
                            PlatformNodeRegistry::menuMeta(
                                (int)($menu['id'] ?? 0),
                                (string)($menu['type'] ?? ''),
                                (int)($menu['status'] ?? Status::ENABLED),
                            ) + ['identity_domain' => $identity]
                        );
                        continue;
                    }

                    $result[$node] = $prepared['row'];
                }
            }
        }

        return $result;
    }

    /**
     * 加载当前注册表中的全部节点，便于做增量比对。
     *
     * @return array<string, PlatformNode>
     */
    private function loadExistingNodes(): array
    {
        return PlatformNode::query()
            ->get(['id', 'node', 'name', 'type', 'source', 'ref', 'status', 'meta'])
            ->keyBy('node')
            ->all();
    }

    /**
     * @param array<string, array{name:string,type:string,source:string,ref:string,status:int,meta:string}> $desired
     * @param array<string, PlatformNode> $existing
     * @return array{
     *   missing: array<string, array{name:string,type:string,source:string,ref:string,status:int,meta:string}>,
     *   dirty: array<string, array{id:int,row:array{name:string,type:string,source:string,ref:string,status:int,meta:string}}>
     * }
     */
    private function diffDesiredNodes(array $desired, array $existing): array
    {
        $missing = [];
        $dirty = [];

        foreach ($desired as $node => $row) {
            $exists = $existing[$node] ?? null;
            if (!$exists instanceof PlatformNode) {
                $missing[$node] = $row;
                continue;
            }

            // 清单名称为空时保留历史节点名称，避免同步后权限树只剩编码。
            if (trim((string)$row['name']) === '' && trim((string)$exists->name) !== '') {
                $row['name'] = (string)$exists->name;
            }

            if ((string)$exists->node !== $node || $this->isNodeRowDirty($exists, $row)) {
                $dirty[$node] = [
                    'id' => (int)$exists->id,
                    'row' => $row,
                ];
            }
        }

        return [
            'missing' => $missing,
            'dirty' => $dirty,
        ];
    }

    /**
     * @param array{name:string,type:string,source:string,ref:string,status:int,meta:string} $row
     */
    private function isNodeRowDirty(PlatformNode $exists, array $row): bool
    {
        foreach (PlatformNodeRegistry::SYNC_FIELDS as $field) {
            if ((string)($exists->{$field} ?? '') !== (string)($row[$field] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * 解析本轮需要参与“停用比对”的来源集合。
     *
     * @return array<int, string>
     */
    private function resolveSyncSources(bool $syncAnnotation, bool $syncMenu): array
    {
        $sources = [];
        if ($syncAnnotation) {
            $sources[] = PlatformNodeRegistry::SOURCE_ANNOTATION;
        }
        if ($syncMenu) {
            $sources[] = PlatformNodeRegistry::SOURCE_MENU;
        }

        return $sources;
    }

    /**
     * 计算需要从启用态切换为停用态的节点。
     *
     * @param array<int, string> $sources
     * @param array<int, string> $desiredNodes
     * @return array<int, string>
     */
    private function resolveDisabledNodes(array $sources, array $desiredNodes): array
    {
        if ($sources === []) {
            return [];
        }

        return PlatformNode::query()
            ->whereIn('source', $sources)
            ->whereNotIn('node', $desiredNodes)
            ->where('status', Status::ENABLED)
            ->pluck('node')
            ->filter()
            ->unique()
            ->values()
            ->toArray();
    }

    /**
     * 构建新增节点写入载荷。
     *
     * @param array{name:string,type:string,source:string,ref:string,status:int,meta:string} $row
     * @return array<string, int|string>
     */
    private function makeCreatePayload(string $node, array $row, int $actorId, string $now): array
    {
        return PlatformNodeRegistry::record(
            $node,
            (string)$row['name'],
            (string)$row['type'],
            (string)$row['source'],
            (string)$row['ref'],
            $this->decodeMeta((string)$row['meta']),
            (int)$row['status'],
            $actorId,
            $now
        );
    }

    /**
     * 构建已有节点更新载荷。
     *
     * @param array{name:string,type:string,source:string,ref:string,status:int,meta:string} $row
     * @return array<string, int|string>
     */
    private function makeUpdatePayload(array $row, int $actorId, string $now): array
    {
        return $row + [
            'updated_by' => $actorId,
            'updated_at' => $now,
        ];
    }

    /**
     * 批量停用已失效节点。
     *
     * @param array<int, string> $disabledNodes
     */
    private function disableNodes(array $disabledNodes, int $actorId, string $now): int
    {
        if ($disabledNodes === []) {
            return 0;
        }

        return (int)PlatformNode::query()
            ->whereIn('node', $disabledNodes)
            ->update([
                'status' => Status::DISABLED,
                'updated_by' => $actorId,
                'updated_at' => $now,
            ]);
    }

    /**
     * 将注解扫描结果转换为标准节点载荷。
     *
     * @param array<string, mixed> $item
     * @return null|array{
     *   node:string,
     *   row:array{name:string,type:string,source:string,ref:string,status:int,meta:string}
     * }
     */
    private function buildAnnotationNode(array $item): ?array
    {
        $access = $item['access'] ?? [];
        $node = (string)($access['node'] ?? '');
        if ($node === '') {
            return null;
        }
        $userModel = (string)($access['userModel'] ?? PlatformUser::class);
        if (!is_subclass_of($userModel, RbacUserInterface::class)) {
            return null;
        }
        $domain = (new $userModel())->identityDomain();
        // 平台节点必须使用 platform.*，业务注解节点属于 system 域及其业务插件。
        // 业务角色授权仍由 SystemPermissionCatalog 按 plugin.json 过滤，注解节点在这里保留
        // 是为了保证运行期 #[Auth] 接口鉴权注册完整。
        if ($domain === 'platform' && !str_starts_with($node, 'platform.')) {
            return null;
        }
        if ($domain !== 'platform' && str_starts_with($node, 'platform.')) {
            return null;
        }

        return [
            'node' => $node,
            'row' => PlatformNodeRegistry::payload(
                (string)($access['name'] ?? ''),
                (string)($access['type'] ?? Auth::CHECK),
                PlatformNodeRegistry::SOURCE_ANNOTATION,
                (string)(($item['class'] ?? '') . '@' . ($item['method'] ?? '')),
                ['menu' => (bool)($access['menu'] ?? false), 'identity_domain' => $domain],
            ),
        ];
    }

    /**
     * @return null|array{
     *   node:string,
     *   row:array{name:string,type:string,source:string,ref:string,status:int,meta:string}
     * }
     */
    private function buildMenuNode(array $menu, string $identity): ?array
    {
        $node = (string)($menu['code'] ?? '');
        if ($node === '') {
            return null;
        }

        // 菜单 dry-run 不写库，节点预览仍须按新编码计算，避免把旧授权误报为停用或新增。
        if ($node === 'platform.data' || str_starts_with($node, 'platform.data.')) {
            $node = 'platform.overview' . substr($node, strlen('platform.data'));
        }

        return [
            'node' => $node,
            'row' => PlatformNodeRegistry::payload(
                (string)($menu['name'] ?? ''),
                '',
                PlatformNodeRegistry::SOURCE_MENU,
                'menu:' . (string)($menu['id'] ?? 0),
                PlatformNodeRegistry::menuMeta(
                    (int)($menu['id'] ?? 0),
                    (string)($menu['type'] ?? ''),
                    (int)($menu['status'] ?? Status::ENABLED),
                ) + ['identity_domain' => $identity],
            ),
        ];
    }

    /**
     * 解码节点元数据 JSON。
     *
     * @return array<string, bool|int|string>
     */
    private function decodeMeta(string $meta): array
    {
        $decoded = json_decode($meta, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * 合并节点元数据并保持统一编码规则。
     *
     * @param array<string, bool|int|string> $meta
     */
    private function mergeMeta(string $currentMeta, array $meta): string
    {
        return PlatformNodeRegistry::mergeMeta($currentMeta, $meta);
    }

    /**
     * 解析同步操作者 ID；无登录上下文时返回 0（系统任务）。
     */
    private function resolveActorId(): int
    {
        return user()?->getId() ?? 0;
    }

    /**
     * 获取当前同步统一时间戳，确保同一轮写入时间一致。
     */
    private function currentTimestamp(): string
    {
        return date('Y-m-d H:i:s');
    }

    /**
     * 构建鉴权同步结果报告。
     *
     * @param array<int, string> $addedNodes
     * @param array<int, string> $updatedNodes
     * @param array<int, string> $disabledNodes
     * @return array{
     *   added:int,
     *   updated:int,
     *   disabled:int,
     *   touched:int,
     *   added_nodes:array<int, string>,
     *   updated_nodes:array<int, string>,
     *   disabled_nodes:array<int, string>
     * }
     */
    private function buildReport(
        int $added,
        int $updated,
        int $disabled,
        int $touched,
        array $addedNodes,
        array $updatedNodes,
        array $disabledNodes
    ): array {
        return [
            'added' => $added,
            'updated' => $updated,
            'disabled' => $disabled,
            'touched' => $touched,
            'added_nodes' => $addedNodes,
            'updated_nodes' => $updatedNodes,
            'disabled_nodes' => $disabledNodes,
        ];
    }
}
