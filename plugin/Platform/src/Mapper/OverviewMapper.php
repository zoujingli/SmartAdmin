<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Mapper;

use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Model;
use Library\CoreMapper;
use Library\Support\PluginManifestCatalog;
use Platform\Model\PlatformData;
use Platform\Model\PlatformFile;
use Platform\Model\PlatformNode;
use Platform\Model\PlatformRole;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformUser;

/**
 * 平台概览数据访问层，复用平台通用配置存储与数据范围保护。
 */
final class OverviewMapper extends CoreMapper
{
    /**
     * @param LogsActionMapper $logs 操作日志数据访问层
     * @param string $model 系统数据模型类
     */
    public function __construct(
        private LogsActionMapper $logs,
        protected string $model = PlatformData::class,
    ) {}

    /**
     * 获取用户数量.
     */
    public function getUserCount(): int
    {
        return (int)$this->scopedQuery(PlatformUser::class)->count();
    }

    /**
     * 获取角色数量.
     */
    public function getRoleCount(): int
    {
        return (int)$this->scopedQuery(PlatformRole::class)->count();
    }

    /**
     * 获取平台清单声明的菜单数量。
     */
    public function getMenuCount(): int
    {
        return count(PluginManifestCatalog::rows('platform'));
    }

    /**
     * 获取权限节点数量.
     */
    public function getNodeCount(): int
    {
        return (int)$this->scopedQuery(PlatformNode::class)->count();
    }

    /**
     * 获取操作日志数量.
     */
    public function getLogCount(): int
    {
        return (int)$this->logs->makeLogQuery()->count();
    }

    /**
     * 获取今日操作日志数量.
     */
    public function getTodayLogs(): int
    {
        return (int)$this->logs->makeLogQuery()
            ->whereDate('created_at', date('Y-m-d'))
            ->count();
    }

    /**
     * 获取今日服务端错误操作日志数量（5xx）。
     */
    public function getTodayServerErrorLogs(): int
    {
        return (int)$this->logs->makeLogQuery()
            ->whereDate('created_at', date('Y-m-d'))
            ->where('response_code', 'like', '5%')
            ->count();
    }

    /**
     * 获取今日登录失败操作日志数量。
     */
    public function getTodayFailedLoginLogs(): int
    {
        return (int)$this->logs->makeLogQuery()
            ->whereDate('created_at', date('Y-m-d'))
            ->where('name', '用户登录')
            ->where('response_code', '!=', '200')
            ->count();
    }

    /**
     * 获取已禁用租户数量。
     */
    public function getDisabledTenantCount(): int
    {
        return (int)$this->scopedQuery(PlatformTenant::class)
            ->where('status', 0)
            ->count();
    }

    /**
     * 获取即将到期租户数量。
     *
     * @param int $days 到期窗口天数，最小按 1 天处理
     */
    public function getExpiringTenantCount(int $days = 7): int
    {
        return (int)$this->scopedQuery(PlatformTenant::class)
            ->whereNotNull('expired_at')
            ->where('expired_at', '>=', date('Y-m-d H:i:s'))
            ->where('expired_at', '<=', date('Y-m-d H:i:s', strtotime(sprintf('+%d days', max(1, $days)))))
            ->count();
    }

    /**
     * 获取重复文件分组数量（按 driver + hash）。
     */
    public function getDuplicateFileGroupCount(): int
    {
        return (int)$this->scopedQuery(PlatformFile::class)
            ->whereNotNull('hash')
            ->groupBy('driver', 'hash')
            ->havingRaw('COUNT(*) > 1')
            ->get(['driver', 'hash'])
            ->count();
    }

    /**
     * 获取最近注册用户.
     */
    public function getRecentUsers(): array
    {
        return $this->scopedQuery(PlatformUser::class)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get(['id', 'username', 'nickname', 'created_at'])
            ->toArray();
    }

    /**
     * 获取系统配置.
     */
    public function getConfig(): array
    {
        $configs = $this->model::where('name', 'like', 'config_%')
            ->where('name', '!=', 'config_upload')
            ->get()
            ->pluck('value', 'name')
            ->toArray();

        $result = [];
        foreach ($configs as $name => $value) {
            $key = str_replace('config_', '', (string)$name);
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * 读取指定配置模型，供 Service 在 JSON 配置写入后追加可读变更日志。
     */
    public function findConfigRecord(string $key): ?PlatformData
    {
        $name = str_starts_with($key, 'config_') ? $key : 'config_' . $key;
        $record = $this->model::query()->where('name', $name)->first();

        return $record instanceof PlatformData ? $record : null;
    }

    /**
     * 更新系统配置.
     */
    public function updateConfig(array $configs): bool
    {
        foreach ($configs as $key => $value) {
            $name = 'config_' . $key;
            $this->model::updateOrCreate(
                ['name' => $name],
                ['value' => $value, 'remark' => '系统配置']
            );
        }
        return true;
    }

    /**
     * 过滤查询条件.
     */
    protected function handleSearch(Builder $query, array $params): Builder
    {
        return _query($query, $params)
            ->like('name,remark')
            ->dateBetween('created_at')
            ->getQuery();
    }

    /**
     * 创建带数据范围限制的模型查询。
     *
     * @param class-string<Model> $modelClass
     */
    private function scopedQuery(string $modelClass, string $userField = 'created_by'): Builder
    {
        return $this->applyDataScope($modelClass::query(), $userField);
    }
}
