<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Service;

use Hyperf\Context\ApplicationContext;
use Hyperf\Database\ConnectionResolver;
use Hyperf\Database\ConnectionResolverInterface;
use Hyperf\Database\Model\Register;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\SQLite\SQLiteConnection;
use Hyperf\DbConnection\Db;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Platform\Service\AuthCacheService;
use Platform\Service\AuthRegistryService;
use Psr\Container\ContainerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * 平台概览权限改名必须通过真实隔离 SQLite 保住节点 ID 和角色绑定，不能仅检查字符串替换。
 * @internal
 */
#[CoversNothing]
final class AuthRegistryOverviewTest extends TestCase
{
    private ContainerInterface $originalContainer;

    private ?ConnectionResolverInterface $originalResolver;

    private SQLiteConnection $database;

    private array $cacheWrites = [];

    protected function setUp(): void
    {
        $this->originalContainer = ApplicationContext::getContainer();
        $this->originalResolver = Register::getConnectionResolver();
        $this->database = new SQLiteConnection(new \PDO('sqlite::memory:'), ':memory:', '', ['driver' => 'sqlite']);
        $resolver = new ConnectionResolver(['default' => $this->database]);
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
            $this->cacheWrites[$key] = $value;
            return true;
        });
        $authCache = new AuthCacheService($cache);
        $container = new class($this->originalContainer, $resolver, $authCache) implements ContainerInterface {
            public function __construct(
                private readonly ContainerInterface $original,
                private readonly ConnectionResolverInterface $resolver,
                private readonly AuthCacheService $authCache,
            ) {}

            public function get(string $id): mixed
            {
                return match ($id) {
                    ConnectionResolverInterface::class => $this->resolver,
                    Db::class => new Db($this),
                    AuthCacheService::class => $this->authCache,
                    default => $this->original->get($id),
                };
            }

            public function has(string $id): bool
            {
                return in_array($id, [ConnectionResolverInterface::class, Db::class, AuthCacheService::class], true)
                    || $this->original->has($id);
            }

            public function make(string $name, array $parameters = []): mixed
            {
                return $this->get($name);
            }
        };
        ApplicationContext::setContainer($container);
        Register::setConnectionResolver($resolver);
        $schema = $this->database->getSchemaBuilder();
        $schema->create('platform_node', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('node')->unique();
            foreach (['name', 'type', 'source', 'ref', 'meta'] as $field) {
                $table->text($field)->default('');
            }
            $table->integer('status')->default(1);
            $table->integer('created_by')->default(0);
            $table->integer('updated_by')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        $schema->create('platform_role_node', static function (Blueprint $table): void {
            $table->integer('role_id');
            $table->integer('node_id');
            $table->unique(['role_id', 'node_id']);
        });
    }

    protected function tearDown(): void
    {
        ApplicationContext::setContainer($this->originalContainer);
        $this->originalResolver ? Register::setConnectionResolver($this->originalResolver) : Register::unsetConnectionResolver();
        $this->database->disconnect();
    }

    public function testRenamePreservesGrantsAndIsIdempotent(): void
    {
        $this->seedRename();
        $service = new AuthRegistryService();
        $report = $service->syncWithReport(false, true);

        self::assertContains('platform.overview.index', $report['updated_nodes']);
        self::assertNotContains('platform.overview.index', $report['added_nodes']);
        self::assertNotContains('platform.data.index', $report['disabled_nodes']);
        self::assertSame('platform.overview.index', $this->database->table('platform_node')->where('id', 91)->value('node'));
        self::assertSame(91, $this->database->table('platform_role_node')->where('role_id', 7)->value('node_id'));
        self::assertSame('platform.overview.index', $this->database->table('platform_role_node')
            ->join('platform_node', 'platform_node.id', '=', 'platform_role_node.node_id')
            ->where('role_id', 7)->value('platform_node.node'));
        self::assertArrayHasKey('platform:perm:ver:global', $this->cacheWrites);
        $version = $this->cacheWrites['platform:perm:ver:global'];

        $repeat = $service->syncWithReport(false, true);
        self::assertSame(0, $repeat['added']);
        self::assertSame(0, $repeat['updated']);
        self::assertSame(0, $repeat['disabled']);
        self::assertSame($version, $this->cacheWrites['platform:perm:ver:global']);
    }

    public function testDryRunProjectsManifestRenameWithoutWritingOrInvalidatingCache(): void
    {
        $this->seedRename();
        $before = $this->database->table('platform_node')->orderBy('id')->get()->toArray();

        $report = (new AuthRegistryService())->syncWithReport(false, true, true);

        self::assertContains('platform.overview.index', $report['updated_nodes']);
        self::assertNotContains('platform.data.index', $report['disabled_nodes']);
        self::assertEquals($before, $this->database->table('platform_node')->orderBy('id')->get()->toArray());
        self::assertSame([], $this->cacheWrites);
    }

    public function testEmptyMenuNameDoesNotEraseExistingNodeName(): void
    {
        $this->seedRename();
        $this->database->table('platform_node')->where('id', 91)->update(['name' => '平台概览']);

        (new AuthRegistryService())->syncWithReport(false, true);

        self::assertSame('平台概览', $this->database->table('platform_node')->where('id', 91)->value('name'));
    }

    public function testConflictFailsBeforeNodeWrites(): void
    {
        $this->seedRename();
        $this->database->table('platform_node')->insert(['id' => 92, 'node' => 'platform.overview.index']);
        try {
            (new AuthRegistryService())->syncWithReport(false, true);
            self::fail('新旧节点并存必须阻止隐式合并授权');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('platform.data.index', $exception->getMessage());
            self::assertStringContainsString('platform.overview.index', $exception->getMessage());
        }
        self::assertSame('platform.data.index', $this->database->table('platform_node')->where('id', 91)->value('node'));
        self::assertSame(91, $this->database->table('platform_role_node')->where('role_id', 7)->value('node_id'));
        self::assertSame([], $this->cacheWrites);
    }

    public function testWriteFailureRollsBackRenameAndPreservesGrants(): void
    {
        $this->seedRename();
        $this->database->table('platform_node')->insert(['id' => 96, 'node' => 'platform.data.save', 'source' => 'menu']);
        // 仅隔离 SQLite 的故障注入：第二个节点失败时，第一个已改名节点也必须回滚。
        $this->database->unprepared("CREATE TRIGGER reject_node_update BEFORE UPDATE ON platform_node WHEN OLD.id = 96 BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
        try {
            (new AuthRegistryService())->syncWithReport(false, true);
            self::fail('故障注入应阻止提交');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('injected failure', $exception->getMessage());
        }
        self::assertSame('platform.data.index', $this->database->table('platform_node')->where('id', 91)->value('node'));
        self::assertSame(91, $this->database->table('platform_role_node')->where('role_id', 7)->value('node_id'));
        self::assertSame([], $this->cacheWrites);
    }

    public function testDatabasePermissionPrefixIsNotRenamed(): void
    {
        $this->database->table('platform_node')->insert(['id' => 99, 'node' => 'platform.database.optimize', 'source' => 'menu']);
        (new AuthRegistryService())->syncWithReport(false, true);
        self::assertSame('platform.database.optimize', $this->database->table('platform_node')->where('id', 99)->value('node'));
        self::assertSame([], $this->cacheWrites);
    }

    public function testSystemManifestNodesAreRegisteredAlongsidePlatformNodes(): void
    {
        (new AuthRegistryService())->syncWithReport(false, true);

        $row = $this->database->table('platform_node')->where('node', 'system.role.permission')->first();
        self::assertNotNull($row);
        self::assertSame('menu', $row->source);
        self::assertSame('system', json_decode((string)$row->meta, true)['identity_domain'] ?? null);
        self::assertNotNull($this->database->table('platform_node')->where('node', 'platform.role.assign')->first());
    }

    private function seedRename(): void
    {
        $this->database->table('platform_node')->insert(['id' => 91, 'node' => 'platform.data.index', 'source' => 'menu']);
        $this->database->table('platform_role_node')->insert(['role_id' => 7, 'node_id' => 91]);
    }
}
