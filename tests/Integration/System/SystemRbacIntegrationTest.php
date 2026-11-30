<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Integration\System;

use GuzzleHttp\Psr7\ServerRequest;
use Hyperf\Context\Context;
use Hyperf\DbConnection\Db;
use Hyperf\HttpMessage\Server\Request;
use Library\Constants\System;
use Library\Events\Annotation\Logger;
use Library\Events\OperateLogRecorder;
use Library\Exception\ErrorResponseException;
use Library\Service\LoginService;
use Library\Support\BackgroundIdentity;
use Library\Support\TenantContext;
use PHPUnit\Framework\TestCase;
use Platform\Model\PlatformData;
use Platform\Model\PlatformFile;
use Platform\Model\PlatformNode;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformTenantDomain;
use Platform\Model\PlatformUser;
use Platform\Service\AuthRegistryService;
use Platform\Service\FileService;
use Platform\Service\SettingService;
use Platform\Service\TenantDomainService;
use Platform\Service\UserService;
use Platform\Support\PlatformAppMeta;
use Platform\Support\UiPreferences;
use Psr\Http\Message\ServerRequestInterface;
use System\Model\SystemUser;
use System\Service\SystemAccountService;
use System\Service\SystemAuditService;
use System\Service\SystemOrganizationService;
use System\Service\SystemPlatformService;
use System\Service\SystemRoleService;
use System\Service\SystemUiConfigService;

/**
 * 从公开 Service 与真实 ORM 验证授权和事务；每个用例回滚自己的夹具。
 * @internal
 * @coversNothing
 */
final class SystemRbacIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        Db::beginTransaction();
        $tenantId = (int)Db::table('platform_tenant')->insertGetId(['code' => 'integration-' . bin2hex(random_bytes(6)), 'name' => '验收客户', 'status' => 1]);
        TenantContext::set($tenantId);
        $user = SystemUser::query()->create(['tenant_id' => $tenantId, 'username' => 'owner', 'password' => bin2hex(random_bytes(16)), 'status' => 1, 'super' => 1, 'extra' => SystemUser::ensureSessionExtra([])]);
        $token = make(LoginService::class)->login($user)->toString();
        Context::set(ServerRequestInterface::class, new ServerRequest('GET', 'http://localhost/system/test', ['Authorization' => 'Bearer ' . $token]));
    }

    protected function tearDown(): void
    {
        Db::rollBack();
        foreach (Context::getContainer() as $key => $_) {
            if (is_string($key) && ($key === ServerRequestInterface::class || str_starts_with($key, 'login_service_') || str_starts_with($key, 'system_user_') || str_starts_with($key, 'platform_user_') || str_starts_with($key, '__library.'))) {
                Context::destroy($key);
            }
        }
        TenantContext::clear();
    }

    public function testCreatingSecondDepartmentAndPostDoesNotOverwriteFirst(): void
    {
        $service = make(SystemOrganizationService::class);
        $first = $service->saveDept(0, ['code' => 'first', 'name' => '第一部门'], 1);
        $second = $service->saveDept(0, ['code' => 'second', 'name' => '第二部门'], 1);
        self::assertNotSame($first['id'], $second['id']);
        self::assertCount(2, $service->listDepts()['items']);
        $first = $service->savePost(0, ['code' => 'first', 'name' => '第一岗位'], 1);
        $second = $service->savePost(0, ['code' => 'second', 'name' => '第二岗位'], 1);
        self::assertNotSame($first['id'], $second['id']);
        self::assertCount(2, $service->listPosts()['items']);
    }

    public function testInvalidRoleRollsBackUserCreationAndOrganizationChanges(): void
    {
        $accounts = make(SystemAccountService::class);
        $before = $accounts->list()['pageInfo']['total'];
        try {
            $accounts->create(['username' => 'invalid-role', 'password' => 'test-password', 'role_ids' => [999999999]]);
            self::fail('不可用角色必须拒绝整个新增操作');
        } catch (ErrorResponseException) {
            self::assertSame($before, $accounts->list()['pageInfo']['total']);
        }
        $valid = $accounts->create(['username' => 'valid-user', 'password' => 'test-password']);
        try {
            $accounts->updateUser($valid->getId(), ['nickname' => '不应保存', 'dept_ids' => [999999999]]);
            self::fail('跨客户或不存在的部门必须拒绝整个更新操作');
        } catch (ErrorResponseException) {
            self::assertNotSame('不应保存', $accounts->getByLoginName($valid->tenantId(), 'valid-user')->nickname);
        }
    }

    public function testRoleCannotGrantPlatformPermissionEvenToBusinessSuperSystem(): void
    {
        $roles = make(SystemRoleService::class);
        $this->expectException(ErrorResponseException::class);
        $roles->create(['code' => 'invalid-role', 'name' => '不可用角色', 'nodes' => ['platform.user.index']]);
    }

    public function testOrdinarySessionUsesConfiguredLifetimeAndPasswordChangeRevokesIt(): void
    {
        $user = user(SystemUser::class);
        $login = make(LoginService::class);
        $token = $login->login($user);
        self::assertSame(86400, $token->claims()->get('exp')->getTimestamp() - $token->claims()->get('iat')->getTimestamp());
        $old = $token->toString();
        $user->update(['extra' => SystemUser::invalidateSessionExtra($user->extra)]);
        $login->forgetUserContext(SystemUser::class, $user->getId());
        self::assertNull($login->getUser($old, SystemUser::class));
    }

    /** 平台可增设客户超管，创建和撤销只影响指定客户的指定账号。 */
    public function testPlatformCreatesOrdinaryAndAdditionalSuperAccounts(): void
    {
        $owner = user(SystemUser::class);
        $tenantId = $owner->tenantId();
        $service = make(SystemPlatformService::class);
        $credentials = ['username' => 'support', 'password' => 'initial-password'];
        try {
            $service->createUser($tenantId, $credentials, $owner->getId());
            self::fail('业务身份不能调用平台账号创建');
        } catch (ErrorResponseException $error) {
            self::assertStringContainsString('平台操作者', $error->getMessage());
        }
        $operatorId = $this->loginPlatform()->getId();
        $ordinary = $service->createUser($tenantId, $credentials, $operatorId);
        self::assertSame(0, $ordinary['super']);
        self::assertArrayNotHasKey('password', $ordinary);
        self::assertTrue(SystemUser::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $tenantId)->findOrFail($ordinary['id'])->passVerify($credentials['password']));
        $admin = $service->createUser($tenantId, ['username' => 'second', 'super' => 1] + $credentials, $operatorId);
        self::assertSame(1, $admin['super']);
        self::assertSame(2, SystemUser::query()
            ->withoutGlobalScope('tenant_id')
            ->where('tenant_id', $tenantId)
            ->where('super', 1)
            ->count());
        $otherTenant = (int)Db::table('platform_tenant')->insertGetId(['code' => 'other-' . bin2hex(random_bytes(6)), 'name' => '另一客户', 'status' => 1]);
        self::assertSame($otherTenant, $service->createUser($otherTenant, $credentials, $operatorId)['tenant_id']);
        try {
            $service->createUser($tenantId, $credentials, $operatorId);
            self::fail('同一客户内重复用户名必须拒绝');
        } catch (ErrorResponseException $error) {
            self::assertStringContainsString('用户名已存在', $error->getMessage());
        }
        $service->revokeSuperAdmin($tenantId, $admin['id'], $operatorId);
        $this->expectExceptionMessage('至少需要保留一个有效业务超级管理员');
        $service->revokeSuperAdmin($tenantId, $owner->getId(), $operatorId);
    }

    public function testImpersonationCannotSurvivePlatformAccountInvalidation(): void
    {
        $target = user(SystemUser::class);
        $operator = $this->loginPlatform();
        $login = make(LoginService::class);
        $service = make(SystemPlatformService::class);
        $handoff = $service->issueHandoff($target->tenantId(), $target->getId(), $operator->getId());
        $session = $service->consumeHandoff($handoff['credential'], $target->tenantId());
        self::assertSame(1800, $session['ttl']);
        self::assertNotNull($login->getUser($session['token'], SystemUser::class));
        try {
            $service->consumeHandoff($handoff['credential'], $target->tenantId());
            self::fail('已消费凭据必须拒绝重放');
        } catch (ErrorResponseException $error) {
            self::assertStringContainsString('凭据无效', $error->getMessage());
        }
        $operator->update(['status' => 0]);
        $login->forgetUserContext(SystemUser::class, $target->getId());
        self::assertNull($login->getUser($session['token'], SystemUser::class));
    }

    public function testImpersonationAuditPersistsBothActorsAndRequestResponse(): void
    {
        $target = user(SystemUser::class);
        $operator = $this->loginPlatform();
        $service = make(SystemPlatformService::class);
        $handoff = $service->issueHandoff($target->tenantId(), $target->getId(), $operator->getId());
        $session = $service->consumeHandoff($handoff['credential'], $target->tenantId());
        $request = (new ServerRequest('POST', 'http://localhost/system/profile', [
            'Authorization' => 'Bearer ' . $session['token'],
        ]))->withParsedBody(['nickname' => '审计验收']);
        Context::set(ServerRequestInterface::class, $request);
        make(OperateLogRecorder::class)->dispatch(
            new Logger(name: '代登录审计'),
            $request,
            'audit',
            '200',
            '{"code":200}',
        );
        $row = Db::table('platform_logs_action')->where('name', '代登录审计')->orderByDesc('id')->first();
        self::assertNotNull($row);
        self::assertSame('system', $row->identity_type);
        self::assertSame($target->tenantId(), (int)$row->tenant_id);
        self::assertSame($target->getId(), (int)$row->created_by);
        self::assertSame('system', $row->operator_type);
        self::assertSame($operator->getId(), (int)$row->operator_id);
        self::assertSame(['nickname' => '审计验收'], json_decode($row->request_data, true));
        self::assertSame('{"code":200}', $row->response_data);
    }

    public function testHandoffLogoutRevokesQueuedIdentityAndCannotBeReplayed(): void
    {
        $target = user(SystemUser::class);
        $operator = $this->loginPlatform();
        $service = make(SystemPlatformService::class);
        $handoff = $service->issueHandoff($target->tenantId(), $target->getId(), $operator->getId());
        $session = $service->consumeHandoff($handoff['credential'], $target->tenantId());
        $request = new ServerRequest('POST', '/system/auth/logout', ['Authorization' => 'Bearer ' . $session['token']]);
        Context::set(ServerRequestInterface::class, $request);
        PlatformNode::query()->firstOrCreate(['node' => 'system.user.index'], ['name' => '业务用户', 'status' => 1]);
        $identity = BackgroundIdentity::capture($target);
        Context::destroy(ServerRequestInterface::class);
        $actor = BackgroundIdentity::run($identity, SystemUser::class, 'system.user.index', static fn (): int => (int)auth_claims()['platform_user_id']);
        self::assertSame($operator->getId(), $actor);
        Context::set(ServerRequestInterface::class, $request);
        $service->revokeHandoff($target, auth_claims());
        self::assertNull(make(LoginService::class)->getUser($session['token'], SystemUser::class));
        Context::destroy(ServerRequestInterface::class);
        $this->expectException(ErrorResponseException::class);
        BackgroundIdentity::run($identity, SystemUser::class, 'system.user.index', static fn (): bool => true);
    }

    public function testGovernanceKeepsAnEnabledSuperSystemAndInvalidatesGrantedSessions(): void
    {
        $target = user(SystemUser::class);
        $accounts = make(SystemAccountService::class);
        $other = $accounts->create(['username' => 'second-owner', 'password' => 'test-password']);
        $oldToken = make(LoginService::class)->login($other)->toString();
        $operator = $this->loginPlatform();
        $service = make(SystemPlatformService::class);
        $service->grantSuperSystem($target->tenantId(), $other->getId(), $operator->getId());
        self::assertNull(make(LoginService::class)->getUser($oldToken, SystemUser::class));
        $service->revokeSuperSystem($target->tenantId(), $target->getId(), $operator->getId());
        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('至少需要保留一个有效业务超级管理员');
        $service->revokeSuperSystem($target->tenantId(), $other->getId(), $operator->getId());
    }

    public function testBusinessUiDefaultsAndResetNeverInheritPlatformConfiguration(): void
    {
        $user = user(SystemUser::class);
        PlatformData::query()->updateOrCreate(['name' => 'config_app_meta'], ['value' => [
            'app_name' => '平台独有品牌', 'company_name' => '平台公司', 'ui_preferences' => ['theme' => ['mode' => 'light']],
        ]]);
        $ui = make(SystemUiConfigService::class);
        self::assertNotSame('平台独有品牌', $ui->getUiMeta(null)['app_name']);
        self::assertNotSame('平台公司', $ui->getInfo($user->tenantId())['company_name']);
        $defaults = $ui->getInfo($user->tenantId());
        $ui->updateInfo($user->tenantId(), ['app_name' => '客户独立品牌', 'ui_preferences' => ['theme' => ['mode' => 'light']]], $user->getId());
        self::assertSame('客户独立品牌', $ui->getInfo($user->tenantId())['app_name']);
        self::assertSame($defaults, $ui->resetInfo($user->tenantId(), $user->getId()));
        self::assertSame('平台独有品牌', PlatformData::query()->where('name', 'config_app_meta')->first()->value['app_name']);
    }

    public function testPlatformUiResetKeepsCustomerBranding(): void
    {
        $user = user(SystemUser::class);
        $ui = make(SystemUiConfigService::class);
        $ui->updateInfo($user->tenantId(), ['app_name' => '客户保留品牌'], $user->getId());
        $this->loginPlatform();
        $settings = make(SettingService::class);
        $settings->updateInfo(['app_name' => '平台临时品牌', 'login_title' => '平台临时标题']);
        $reset = $settings->resetInfo();
        self::assertSame(PlatformAppMeta::DEFAULT_APP_NAME, $reset['app_name']);
        self::assertSame(PlatformAppMeta::DEFAULT_LOGIN_TITLE, $reset['login_title']);
        self::assertSame('客户保留品牌', $ui->getInfo($user->tenantId())['app_name']);
    }

    public function testAdvancedUiSettingsReachPublicMetadataWithoutChangingOtherCustomers(): void
    {
        $user = user(SystemUser::class);
        $ui = make(SystemUiConfigService::class);
        $otherId = (int)Db::table('platform_tenant')->insertGetId(['code' => 'ui-' . bin2hex(random_bytes(6)), 'name' => '另一客户', 'status' => 1]);
        $otherBefore = $ui->getInfo($otherId);
        $input = [
            'theme' => ['mode' => 'light', 'builtinType' => 'green', 'colorPrimary' => 'hsl(161 90% 43%)', 'fontSize' => 18, 'radius' => '0.25'],
            'header' => ['mode' => 'auto-scroll', 'menuAlign' => 'center'],
            'sidebar' => ['width' => 280], 'footer' => ['enable' => false, 'fixed' => true],
            'breadcrumb' => ['showHome' => true], 'widget' => ['notification' => false],
        ];
        $saved = $ui->updateInfo($user->tenantId(), ['ui_preferences' => $input], $user->getId());
        self::assertSame(UiPreferences::normalize($input), $saved['ui_preferences']);
        self::assertSame($saved['ui_preferences'], $ui->getUiMeta($user->tenantId())['ui_preferences']);
        self::assertSame($otherBefore, $ui->getInfo($otherId));
        self::assertSame(UiPreferences::defaults(), $ui->resetInfo($user->tenantId(), $user->getId())['ui_preferences']);
    }

    public function testUnknownHostCannotSelectCustomerByForgedHeader(): void
    {
        $tenant = PlatformTenant::query()->find(user(SystemUser::class)->tenantId());
        $request = new ServerRequest('POST', 'https://unbound.invalid/system/auth/login', ['X-Tenant-Code' => $tenant->code]);
        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('域名未绑定');
        make(TenantDomainService::class)->resolveRequest($request);
    }

    public function testAuditListAndDetailApplyTheSamePersonalScope(): void
    {
        $owner = user(SystemUser::class);
        $reader = make(SystemAccountService::class)->create(['username' => 'auditor', 'password' => 'test-password']);
        $ownId = Db::table('platform_logs_action')->insertGetId(['identity_type' => 'system', 'tenant_id' => $owner->tenantId(),
            'created_by' => $reader->getId(), 'name' => '本人操作', 'router' => 'system/user/update']);
        $otherId = Db::table('platform_logs_action')->insertGetId(['identity_type' => 'system', 'tenant_id' => $owner->tenantId(),
            'created_by' => $owner->getId(), 'name' => '其他人操作', 'router' => 'system/user/update']);
        $ownChangeId = Db::table('platform_logs_change')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $owner->tenantId(), 'action_id' => $ownId,
            'created_by' => $reader->getId(), 'username' => 'auditor', 'model_name' => '系统用户',
            'record_label' => '本人记录', 'event' => 'updated', 'change_remark' => '本人变更',
        ]);
        $otherChangeId = Db::table('platform_logs_change')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $owner->tenantId(), 'action_id' => $otherId,
            'created_by' => $owner->getId(), 'username' => 'owner', 'model_name' => '系统用户',
            'record_label' => '其他记录', 'event' => 'updated', 'change_remark' => '其他人变更',
        ]);
        $foreignTenantId = (int)Db::table('platform_tenant')->insertGetId([
            'code' => 'audit-' . bin2hex(random_bytes(6)), 'name' => '其他客户审计', 'status' => 1,
        ]);
        $foreignTenantChangeId = Db::table('platform_logs_change')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $foreignTenantId, 'action_id' => $ownId,
            'created_by' => $reader->getId(), 'username' => 'auditor', 'model_name' => '系统用户',
            'record_label' => '其他客户记录', 'event' => 'updated', 'change_remark' => '其他客户变更',
        ]);
        $platformChangeId = Db::table('platform_logs_change')->insertGetId([
            'identity_type' => 'platform', 'tenant_id' => 0, 'action_id' => $ownId,
            'created_by' => $reader->getId(), 'username' => 'auditor', 'model_name' => '平台用户',
            'record_label' => '平台记录', 'event' => 'updated', 'change_remark' => '平台变更',
        ]);
        $token = make(LoginService::class)->login($reader)->toString();
        Context::set(ServerRequestInterface::class, new ServerRequest('GET', '/system/audit/index', ['Authorization' => 'Bearer ' . $token]));
        $service = make(SystemAuditService::class);
        self::assertSame([$ownId], array_map('intval', array_column($service->getPageList([])['items'], 'id')));
        self::assertSame($ownId, (int)$service->details($ownId)['log']['id']);

        $changes = $service->getChangePageList(['keyword' => '本人变更']);
        self::assertSame([$ownChangeId], array_map('intval', array_column($changes['items'], 'id')));
        self::assertArrayNotHasKey('tenant_id', $changes['items'][0]);
        self::assertArrayNotHasKey('created_by', $changes['items'][0]);
        $changeDetail = $service->getChangeDetails($ownChangeId);
        self::assertSame($ownChangeId, (int)$changeDetail['change']['id']);
        self::assertSame($ownId, (int)$changeDetail['action']['id']);
        self::assertArrayNotHasKey('request_data', $changeDetail['action']);
        self::assertArrayNotHasKey('response_data', $changeDetail['action']);

        foreach ([$otherChangeId, $foreignTenantChangeId, $platformChangeId] as $changeId) {
            try {
                $service->getChangeDetails($changeId);
                self::fail('变更日志详情不得越过客户、身份域或用户数据范围');
            } catch (ErrorResponseException $error) {
                self::assertSame('变更记录不存在', $error->getMessage());
            }
        }

        $this->expectException(ErrorResponseException::class);
        $service->details($otherId);
    }

    public function testSharedFilesSeparateSameNumericUserIdAcrossIdentityDomains(): void
    {
        $business = user(SystemUser::class);
        $businessFile = PlatformFile::query()->create(['identity_type' => 'system', 'tenant_id' => $business->tenantId(),
            'origin_name' => '客户文件', 'driver' => 'local', 'created_by' => $business->getId()]);
        $platform = PlatformUser::query()->create(['id' => $business->getId(), 'username' => 'same-id', 'password' => 'test-password', 'status' => 1]);
        $token = make(LoginService::class)->login($platform)->toString();
        Context::set(ServerRequestInterface::class, new ServerRequest('GET', 'http://localhost/platform/file/index', ['Authorization' => 'Bearer ' . $token]));
        $platformFile = PlatformFile::query()->create(['identity_type' => 'platform', 'tenant_id' => 0,
            'origin_name' => '平台文件', 'driver' => 'local', 'created_by' => $platform->getId()]);
        $files = make(FileService::class);
        self::assertSame('平台文件', $files->getFileDetail((int)$platformFile->id)['origin_name']);
        try {
            $files->getFileDetail((int)$businessFile->id);
            self::fail('相同数字用户 ID 不能跨身份域读取文件');
        } catch (ErrorResponseException) {
            self::assertSame(0, TenantContext::get());
        }
        $token = make(LoginService::class)->login($business)->toString();
        Context::set(ServerRequestInterface::class, new ServerRequest('GET', 'http://localhost/system/file/index', ['Authorization' => 'Bearer ' . $token]));
        self::assertSame('客户文件', $files->getFileDetail((int)$businessFile->id)['origin_name']);
        $this->expectException(ErrorResponseException::class);
        $files->getFileDetail((int)$platformFile->id);
    }

    public function testBusinessNodesAreRegisteredIndependentlyOfMenuCopies(): void
    {
        (new AuthRegistryService())->syncWithReport();
        $user = user(SystemUser::class);
        foreach (['system.user.create', 'system.setting.save'] as $code) {
            self::assertTrue(PlatformNode::query()->where('node', $code)->where('status', 1)->exists(), $code);
            self::assertTrue($user->hasPermission($code));
        }
        self::assertFalse($user->hasPermission('platform.tenant.update'));
        $operator = $this->loginPlatform();
        self::assertFalse($operator->hasPermission('system.user.create'));
    }

    public function testFileSignatureBindsIdentityDomainAndCustomer(): void
    {
        $business = user(SystemUser::class);
        $file = PlatformFile::query()->create(['identity_type' => 'system', 'tenant_id' => $business->tenantId(),
            'origin_name' => '签名验收.txt', 'driver' => 'local', 'created_by' => $business->getId()]);
        $files = make(FileService::class);
        $url = $files->getFileDetail((int)$file->id)['download_url'];
        self::assertStringContainsString('/file/download-signed/', $url);
        self::assertStringNotContainsString('/platform/', $url);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('system', $query['identity_type']);
        self::assertSame($business->tenantId(), (int)$query['tenant_id']);
        $query['tenant_id'] = $business->tenantId() + 1;
        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('下载链接无效');
        $files->getSignedDownloadTarget((int)$file->id, $query);
    }

    public function testPublicFileEntryChecksCustomerAvailabilityBeforeRouting(): void
    {
        $tenantId = user(SystemUser::class)->tenantId();
        $domains = make(TenantDomainService::class);
        $link = (new ServerRequest('GET', 'http://localhost/file/download-signed/1'))
            ->withQueryParams(['identity_type' => 'system', 'tenant_id' => $tenantId]);
        $upload = new ServerRequest('POST', 'http://localhost/file/upload/init');

        // 签名下载无需登录，上传则从已有客户登录态识别目标，两种入口都受客户有效期约束。
        foreach ([$link, $upload] as $request) {
            self::assertSame($tenantId, $domains->resolveRequest($request)?->id);
        }
        $customer = Db::table('platform_tenant')->where('id', $tenantId);
        foreach ([
            [['status' => 0], '客户已被禁用'],
            [['status' => 1, 'expired_at' => '2000-01-01 00:00:00'], '客户已过期'],
        ] as [$values, $reason]) {
            $customer->update($values);
            foreach ([$link, $upload] as $request) {
                try {
                    $domains->resolveRequest($request);
                    self::fail('失效客户不能进入文件工作区');
                } catch (ErrorResponseException $exception) {
                    self::assertSame($reason, $exception->getMessage());
                }
            }
        }
        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('客户不存在');
        $domains->resolveRequest($link->withQueryParams(['identity_type' => 'system', 'tenant_id' => PHP_INT_MAX]));
    }

    public function testDomainBindingKeepsOnePrimaryAndRejectsConflictingEntryHints(): void
    {
        $tenantId = user(SystemUser::class)->tenantId();
        $operator = $this->loginPlatform();
        $domains = make(TenantDomainService::class);
        $first = $domains->save($tenantId, ['domain' => 'First.Example.Test.', 'primary_domain' => 1], $operator->getId());
        $domains->save($tenantId, ['domain' => 'second.example.test', 'primary_domain' => 1], $operator->getId());
        self::assertSame('first.example.test', $first->domain);
        self::assertSame($operator->getId(), (int)$first->updated_by);
        self::assertSame(1, PlatformTenantDomain::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $tenantId)->where('primary_domain', 1)->count());
        $tenant = PlatformTenant::query()->find($tenantId);
        self::assertSame('https://first.example.test/t/' . $tenant->code . '/#/system/dashboard', $domains->businessEntryUrl($tenantId, 'https://first.example.test', '/system/dashboard'));
        // 客户独立域名本身就是完整入口；访问登录前元信息或登录接口时不需要路径编码和请求头。
        foreach (['GET', 'POST'] as $method) {
            $resolved = $domains->resolveRequest(new ServerRequest($method, 'https://first.example.test/system/auth/' . ($method === 'GET' ? 'ui-meta' : 'login')));
            self::assertSame($tenantId, (int)$resolved?->id);
            self::assertSame($tenantId, TenantContext::get());
        }
        $request = (new ServerRequest('POST', 'https://first.example.test/system/auth/login', ['X-Tenant-Code' => $tenant->code]))
            ->withParsedBody(['tenant_code' => 'another-client']);
        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('客户入口标识不一致');
        $domains->resolveRequest($request);
    }

    public function testPlatformAccountMaintenanceDoesNotRequireTenantOrLegacyWrapper(): void
    {
        $login = make(LoginService::class);
        $super = PlatformUser::query()->findOrFail(System::getSuperId());
        $token = $login->login($super)->toString();
        Context::set(ServerRequestInterface::class, new Request('POST', '/platform/user', ['Authorization' => 'Bearer ' . $token]));
        self::assertSame(0, TenantContext::get());
        $service = make(UserService::class);
        $account = $service->create(['username' => 'platform-maintenance', 'password' => 'test-password', 'nickname' => '平台人员']);
        $id = (int)$account->getKey();
        self::assertTrue($service->changeSort($id, 12));
        $service->changePassword($id, 'new-platform-password');
        self::assertTrue(PlatformUser::query()->findOrFail($id)->passVerify('new-platform-password'));
        self::assertSame([], $service->assignPosts($id, []));
        self::assertTrue($service->changeStatus($id, 0));
        self::assertTrue($service->changeStatus($id, 1));
        self::assertTrue($service->delete([$id]));
        self::assertTrue($service->recovery([$id]));
        self::assertSame(0, TenantContext::get());
    }

    /** 使用实际运营角色，验证治理无需平台超级管理员身份。 */
    private function loginPlatform(): PlatformUser
    {
        $operator = PlatformUser::query()->create(['username' => 'platform-' . bin2hex(random_bytes(5)), 'password' => 'test-password', 'status' => 1]);
        $roleId = Db::table('platform_role')->insertGetId(['name' => '客户运营', 'status' => 1]);
        $node = PlatformNode::query()->firstOrCreate(['node' => 'platform.tenant.update'], ['name' => '客户治理', 'status' => 1]);
        Db::table('platform_user_role')->insert(['user_id' => $operator->getId(), 'role_id' => $roleId]);
        Db::table('platform_role_node')->insert(['role_id' => $roleId, 'node_id' => $node->id]);
        $login = make(LoginService::class);
        $platformToken = $login->login($operator)->toString();
        Context::set(ServerRequestInterface::class, new ServerRequest('POST', '/platform/tenant', ['Authorization' => 'Bearer ' . $platformToken]));
        return $operator;
    }
}
