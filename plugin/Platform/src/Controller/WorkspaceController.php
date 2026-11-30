<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Controller;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\PostMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Library\Exception\NotAllowResponseException;
use Platform\Model\PlatformUser;
use Platform\Service\PasswordCryptoService;
use Platform\Service\TenantService;
use Platform\Service\WorkspaceService;
use Platform\Service\WorkspaceTaskService;

/** 平台客户独立数据库管理；操作以路径数据源为唯一目标。 */
#[Auth(name: '客户数据管理')]
#[Controller(prefix: 'platform/workspace')]
final class WorkspaceController extends CoreController
{
    public function __construct(
        private WorkspaceService $sources,
        private WorkspaceTaskService $tasks,
        private TenantService $tenants,
        private PasswordCryptoService $passwordCrypto,
    ) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '数据管理', type: Auth::CHECK, menu: true, code: 'platform.workspace.index')]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->sources->listing((int)$request->input('page', 1), (int)$request->input('pageSize', 20)));
    }

    #[GetMapping(path: 'tenant-options')]
    #[Auth(name: '可维护客户选项', type: Auth::CHECK, code: 'platform.workspace.bind')]
    public function tenantOptions(RequestInterface $request): array
    {
        $this->success('获取成功', $this->sources->tenantOptions($request->all()));
    }

    #[PostMapping(path: 'bind/{tenantId}')]
    #[Auth(name: '登记独立库', type: Auth::CHECK, code: 'platform.workspace.bind')]
    #[Logger(name: '登记独立库', excludeFields: ['workspace_connection'])]
    public function bind(int $tenantId, RequestInterface $request): array
    {
        if (!$this->tenants->read($tenantId)) {
            $this->error('客户不可访问');
        }
        $data = $this->decryptWorkspaceConnection($request->all());
        $connection = $data['workspace_connection'] ?? null;
        if (!is_array($connection)) {
            $this->error('请填写独立数据库连接信息');
        }
        $this->success('已登记', ['source_id' => $this->sources->configure($tenantId, $connection, (int)($data['revision'] ?? 0))]);
    }

    #[GetMapping(path: 'settings/{tenantId}')]
    #[Auth(name: '读取数据库配置', type: Auth::CHECK, code: 'platform.workspace.bind')]
    public function settings(int $tenantId): array
    {
        if (!$this->tenants->read($tenantId)) {
            $this->error('客户不可访问');
        }
        $this->success('获取成功', $this->sources->settings($tenantId));
    }

    #[PostMapping(path: 'test-connection')]
    #[Auth(name: '测试数据库连接', type: Auth::CHECK, code: 'platform.workspace.bind')]
    #[Logger(name: '测试独立数据库连接', excludeFields: ['workspace_connection'])]
    public function testConnection(RequestInterface $request): array
    {
        $data = $this->decryptWorkspaceConnection($request->all());
        $tenantId = (int)($data['tenant_id'] ?? 0);
        if ($tenantId > 0 && !$this->tenants->read($tenantId)) {
            $this->error('客户不可访问');
        }
        $connection = $data['workspace_connection'] ?? null;
        if (!is_array($connection)) {
            $this->error('请填写独立数据库连接信息');
        }
        $result = $this->sources->testConnection($connection, $tenantId);
        $this->success('连接测试成功', $result + ['message' => '连接测试成功']);
    }

    #[PostMapping(path: '{id}/switch')]
    #[Auth(name: '切换工作区', type: Auth::CHECK, code: 'platform.workspace.bind')]
    #[Logger(name: '切换客户工作区')]
    public function switchSource(int $id, RequestInterface $request): array
    {
        $active = $request->input('active');
        if (!is_bool($active)) {
            $this->error('请选择目标工作区');
        }
        $this->sources->switchSource($id, (int)$request->input('revision'), $active);
        $this->success('已切换');
    }

    #[GetMapping(path: '{id}/tasks/{taskId}')]
    #[Auth(name: '维护任务详情', type: Auth::CHECK, code: 'platform.workspace.index')]
    public function detail(int $id, int $taskId): array
    {
        $this->success('获取成功', $this->tasks->detail($id, $taskId));
    }

    #[PostMapping(path: '{id}/check')]
    #[Auth(name: '检查数据库', type: Auth::CHECK, code: 'platform.workspace.check')]
    #[Logger(name: '检查数据库', excludeFields: ['password', 'admin_password'])]
    public function check(int $id, RequestInterface $request): array
    {
        $this->success('任务已提交', ['task_id' => $this->submit($id, 'check', $request)]);
    }

    #[PostMapping(path: '{id}/initialize')]
    #[Auth(name: '首次初始化', type: Auth::CHECK, code: 'platform.workspace.initialize')]
    #[Logger(name: '首次初始化', excludeFields: ['password', 'admin_password'])]
    public function initialize(int $id, RequestInterface $request): array
    {
        $this->success('任务已提交', ['task_id' => $this->submit($id, 'initialize', $request)]);
    }

    #[PostMapping(path: '{id}/upgrade')]
    #[Auth(name: '升级结构', type: Auth::CHECK, code: 'platform.workspace.upgrade')]
    #[Logger(name: '升级结构', excludeFields: ['password', 'admin_password'])]
    public function upgrade(int $id, RequestInterface $request): array
    {
        $this->success('任务已提交', ['task_id' => $this->submit($id, 'upgrade', $request)]);
    }

    #[PostMapping(path: '{id}/reset')]
    #[Auth(name: '重新初始化客户数据', type: Auth::CHECK, code: 'platform.workspace.reset')]
    #[Logger(name: '重新初始化客户数据', excludeFields: ['password', 'admin_password'])]
    public function reset(int $id, RequestInterface $request): array
    {
        $this->success('任务已提交', ['task_id' => $this->submit($id, 'reset', $request)]);
    }

    #[PostMapping(path: '{id}/resume')]
    #[Auth(name: '继续重新初始化', type: Auth::CHECK, code: 'platform.workspace.reset')]
    #[Logger(name: '继续重新初始化', excludeFields: ['password', 'admin_password'])]
    public function resume(int $id, RequestInterface $request): array
    {
        $this->success('任务已提交', ['task_id' => $this->submit($id, 'resume', $request)]);
    }

    #[PostMapping(path: '{id}/restore')]
    #[Auth(name: '恢复原备份', type: Auth::CHECK, code: 'platform.workspace.reset')]
    #[Logger(name: '恢复原备份', excludeFields: ['password', 'admin_password'])]
    public function restore(int $id, RequestInterface $request): array
    {
        $this->success('任务已提交', ['task_id' => $this->submit($id, 'restore', $request)]);
    }

    private function submit(int $id, string $operation, RequestInterface $request): int
    {
        $actor = user(PlatformUser::class);
        if (!$actor instanceof PlatformUser) {
            throw new NotAllowResponseException('需要平台管理员身份');
        }
        return $this->tasks->submit($id, $operation, $request->all(), $actor);
    }

    /**
     * 解密独立数据库密码，明文只在当前请求调用栈内传递。
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function decryptWorkspaceConnection(array $data): array
    {
        $connection = $data['workspace_connection'] ?? null;
        if (!is_array($connection) || !array_key_exists('password', $connection)) {
            return $data;
        }
        $connection['password'] = $this->passwordCrypto->decryptPassword(
            $connection['password'],
            PasswordCryptoService::PURPOSE_WORKSPACE_CONNECTION_PASSWORD,
            'workspace_connection.password',
        );
        $data['workspace_connection'] = $connection;
        return $data;
    }
}
