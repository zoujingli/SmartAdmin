<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Model;

use Hyperf\Context\ApplicationContext;
use Hyperf\Contract\TranslatorInterface;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\Validation\ValidatorFactory;
use Library\Helper\ValidateHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Model\PlatformRole;
use Platform\Service\RoleService;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * @internal
 */
#[CoversClass(PlatformRole::class)]
#[CoversClass(RoleService::class)]
final class PlatformRoleCodeRemovalTest extends TestCase
{
    private ?ContainerInterface $originContainer = null;

    protected function setUp(): void
    {
        $this->originContainer = ApplicationContext::getContainer();
    }

    protected function tearDown(): void
    {
        if ($this->originContainer) {
            ApplicationContext::setContainer($this->originContainer);
        }
    }

    public function testRoleModelAndFreshMigrationDoNotExposeCodeField(): void
    {
        $role = new PlatformRole();
        $root = dirname(__DIR__, 4);
        self::assertFileExists($root . '/plugin/Platform/stc/migrations/2026_10_29_000001_platform_baseline.php');
        $migration = (string)file_get_contents($root . '/plugin/Platform/stc/migrations/2026_10_29_000001_platform_baseline.php');

        preg_match("/Schema::create\\('platform_role',.*?(?=Schema::create)/s", $migration, $section);
        self::assertNotEmpty($section);
        $migration = $section[0];

        // 系统角色身份只依赖主键 ID；权限编码属于菜单/节点，不再给角色表保留独立 code。
        self::assertNotContains('code', $role->getFillable());
        self::assertStringNotContainsString("'code'", $migration);
        self::assertStringNotContainsString('角色内部编码', $migration);
    }

    public function testRoleFilterDropsLegacyCodePayload(): void
    {
        $this->installValidateHelperContainer();

        $service = (new \ReflectionClass(RoleService::class))->newInstanceWithoutConstructor();
        $method = (new \ReflectionClass(RoleService::class))->getMethod('filterData');
        $method->setAccessible(true);

        $data = ['name' => ' 运营管理员 ', 'code' => 'legacy-role', 'scope' => 4];
        $filtered = $method->invokeArgs($service, [&$data, ['id' => 1, 'name' => '运营管理员']]);

        // 历史客户端若仍提交角色 code，Service 仅保留当前角色模型允许写入的基础字段，避免写回已删除字段。
        self::assertSame('运营管理员', $filtered['name']);
        self::assertArrayNotHasKey('code', $filtered);
        self::assertArrayNotHasKey('scope', $filtered);
        self::assertArrayNotHasKey('code', $data);
    }

    public function testPlatformPermissionTreeUsesManifestHierarchy(): void
    {
        $service = (new \ReflectionClass(RoleService::class))->newInstanceWithoutConstructor();
        $method = (new \ReflectionClass(RoleService::class))->getMethod('buildManifestPermissionTree');
        $method->setAccessible(true);

        $tree = $method->invoke($service);
        $find = static function (array $nodes, string $code) use (&$find): ?array {
            foreach ($nodes as $node) {
                if ((string)($node['code'] ?? '') === $code) {
                    return $node;
                }
                $children = is_array($node['children'] ?? null) ? $node['children'] : [];
                $match = $find($children, $code);
                if ($match !== null) {
                    return $match;
                }
            }

            return null;
        };

        $page = $find($tree, 'platform.role.index');
        self::assertNotNull($page);
        self::assertSame('角色管理', $page['name']);
        self::assertContains('账号权限', array_column($tree, 'name'));
        self::assertNotNull($find($tree, 'platform.role.assign'));
        self::assertNull($find($tree, 'platform.database.optimize'));
    }

    public function testRolePermissionNormalizationAppendsAncestorNodes(): void
    {
        $service = (new \ReflectionClass(RoleService::class))->newInstanceWithoutConstructor();
        $method = (new \ReflectionClass(RoleService::class))->getMethod('appendAncestorPermissionNodes');
        $method->setAccessible(true);

        $nodes = $method->invoke($service, ['platform.user.create'], [
            [
                'id' => 1,
                'name' => '系统管理',
                'code' => 'platform.index',
                'children' => [
                    [
                        'id' => 2,
                        'name' => '用户管理',
                        'code' => 'platform.user.index',
                        'children' => [
                            [
                                'id' => 3,
                                'name' => '新增用户',
                                'code' => 'platform.user.create',
                                'children' => [],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        // 直接调用授权接口只传子节点时，服务层仍需补齐父级菜单 code，保证左侧菜单路径可见。
        self::assertSame([
            'platform.index' => true,
            'platform.user.index' => true,
            'platform.user.create' => true,
        ], $nodes);
    }

    private function installValidateHelperContainer(): void
    {
        $origin = $this->originContainer;
        $request = $this->createStub(RequestInterface::class);
        $translator = $origin?->get(TranslatorInterface::class);
        $helper = new ValidateHelper($request, new ValidatorFactory($translator));

        ApplicationContext::setContainer(new class($origin, $helper) implements ContainerInterface {
            public function __construct(private ?ContainerInterface $origin, private ValidateHelper $helper) {}

            public function make(string $id, array $parameters = []): mixed
            {
                if ($id === ValidateHelper::class) {
                    return $this->helper;
                }
                if ($this->origin && method_exists($this->origin, 'make')) {
                    return $this->origin->make($id, $parameters);
                }

                return $this->get($id);
            }

            public function get(string $id): mixed
            {
                if ($id === ValidateHelper::class) {
                    return $this->helper;
                }
                if ($this->origin && $this->origin->has($id)) {
                    return $this->origin->get($id);
                }

                throw new class(sprintf('Service "%s" not found.', $id)) extends \RuntimeException implements NotFoundExceptionInterface {};
            }

            public function has(string $id): bool
            {
                return $id === ValidateHelper::class || ($this->origin?->has($id) ?? false);
            }
        });
    }
}
