<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support\Scheduler;

use Swoole\Coroutine;
use Swoole\Table;

/** 主进程分配共享内存。计划行由调度进程写入，Worker 通过独立请求行取得写入回执。 */
final class SchedulerTable
{
    private const PAYLOAD_BYTES = 8192;

    public private(set) string $instance = '';

    private ?Table $plans = null;

    private ?Table $commands = null;

    private ?Table $changes = null;

    private int $writer = 0;

    public function initialize(int $capacity): void
    {
        if ($this->plans !== null) {
            return;
        }
        $this->instance = (gethostname() ?: 'localhost') . '/' . getmypid() . '/' . bin2hex(random_bytes(3));
        $this->plans = new Table($capacity);
        $this->plans->column('due', Table::TYPE_INT);
        $this->plans->column('version', Table::TYPE_STRING, 32);
        $this->plans->column('status', Table::TYPE_STRING, 16);
        $this->plans->column('payload', Table::TYPE_STRING, self::PAYLOAD_BYTES);
        $this->commands = new Table(128);
        $this->commands->column('expires', Table::TYPE_INT);
        $this->commands->column('ack', Table::TYPE_INT);
        $this->commands->column('payload', Table::TYPE_STRING, self::PAYLOAD_BYTES + 512);
        $this->commands->column('error', Table::TYPE_STRING, 512);
        $this->changes = new Table($capacity);
        $this->changes->column('tenant', Table::TYPE_INT);
        $this->changes->column('id', Table::TYPE_INT);
        if (!$this->plans->create() || !$this->commands->create() || !$this->changes->create()) {
            throw new \RuntimeException('定时任务共享表初始化失败');
        }
    }

    public function startWriter(): void
    {
        $this->writer = getmypid();
        // 子进程意外退出后仍在运行的本地处理器结果未知，跳到下一周期。
        foreach ($this->plans as $id => $row) {
            if ($id[0] === 'l' && $row['status'] === 'running') {
                $this->plans->set($id, ['status' => 'unknown']);
            }
        }
    }

    public function command(string $id, ?array $definition): void
    {
        if (!$this->commands) {
            throw new \RuntimeException('本实例调度进程尚未启动');
        }
        if ($this->writer === getmypid()) {
            $this->apply($id, $definition);
            return;
        }
        $payload = json_encode([$id, $definition], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $request = bin2hex(random_bytes(16));
        $expires = time() + 5;
        if (strlen($payload) > self::PAYLOAD_BYTES + 512) {
            throw new \LengthException('单个定时任务配置超过 8192 字节');
        }
        if (!@$this->commands->set($request, compact('payload', 'expires'))) {
            throw new \OverflowException('本实例调度请求表已满，请稍后重试');
        }
        do {
            Coroutine::getCid() >= 0 ? Coroutine::sleep(0.01) : usleep(10000);
            $row = $this->commands->get($request);
            if ($row && $row['ack']) {
                $this->commands->del($request);
                if ($row['error'] !== '') {
                    throw new \RuntimeException($row['error']);
                }
                return;
            }
        } while (time() <= $expires);
        throw new \RuntimeException('等待本实例调度回执超时，可使用相同业务键重试');
    }

    /** 单写者同步处理请求。过期或 Worker 遗留的回执由同一进程清理。 */
    public function drain(): void
    {
        foreach ($this->commands as $request => $row) {
            if ($row['expires'] < time()) {
                $this->commands->del($request);
                continue;
            }
            if ($row['ack']) {
                continue;
            }
            $error = '';
            try {
                [$id, $definition] = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
                $this->apply($id, $definition);
            } catch (\Throwable $exception) {
                $error = mb_strcut($exception->getMessage(), 0, 500);
            }
            $this->commands->set($request, ['ack' => 1, 'error' => $error]);
        }
    }

    /** ORM 配置写入只发送主键提示，调度进程从当前工作区重读已提交的配置。 */
    public function changed(int $tenant, int $id): void
    {
        if ($this->changes && !@$this->changes->set("p{$tenant}:{$id}", ['tenant' => $tenant, 'id' => $id])) {
            _trace(new \OverflowException('定时任务变更提示表已满，等待配置核对'));
        }
    }

    public function changes(): iterable
    {
        foreach ($this->changes as $key => $change) {
            $this->changes->del($key);
            yield $change;
        }
    }

    /** 持久行仅缓存定位信息及截止时间。写回后旧的内存候选自动失效。 */
    public function persistent(int $tenant, int $id, string $generation, ?string $next, ?string $busyUntil = null): void
    {
        $key = "p{$tenant}:{$id}";
        if (!$next) {
            $this->plans->del($key);
            return;
        }
        $payload = json_encode(compact('tenant', 'id', 'generation', 'next'), JSON_THROW_ON_ERROR);
        $this->put($key, $payload, max((int)strtotime($next), $busyUntil ? (int)strtotime($busyUntil) + 1 : 0), substr(hash('sha256', $payload), 0, 32));
    }

    public function rows(): iterable
    {
        return $this->plans ?? [];
    }

    /** 只有成功取得控制库候选清单后才回收持久索引，程序注册的任务由所属插件管理。 */
    public function retainPersistentTenants(array $tenants): void
    {
        $eligible = array_fill_keys($tenants, true);
        foreach ($this->plans as $key => $_) {
            if ($key[0] === 'p' && !isset($eligible[(int)substr($key, 1, strpos($key, ':') - 1)])) {
                $this->plans->del($key);
            }
        }
    }

    /** 统计当前身份域可见的已装载计划，便于升级时与启用配置核对。 */
    public function persistentCount(int $tenant): int
    {
        $count = 0;
        foreach ($this->rows() as $key => $_) {
            if (str_starts_with($key, "p{$tenant}:")) {
                ++$count;
            }
        }
        return $count;
    }

    public function localView(int $tenant): array
    {
        $items = [];
        foreach ($this->rows() as $id => $row) {
            if ($id[0] !== 'l') {
                continue;
            }
            $definition = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
            if ($definition['tenant'] === $tenant) {
                unset($definition['params'], $definition['generation']);
                $items[] = $definition + ['next_run_at' => date('Y-m-d H:i:s', $row['due']), 'last_status' => $row['status']];
            }
        }
        return $items;
    }

    /** 单写者领取时同时核对版本和原定时间，收尾时仍按版本隔离已经重注册的任务。 */
    public function updateRun(string $id, string $version, int $due, string $status, ?int $expectedDue = null): bool
    {
        if ($this->plans->get($id, 'version') !== $version
            || ($expectedDue !== null && $this->plans->get($id, 'due') !== $expectedDue)) {
            return false;
        }
        return $this->plans->set($id, compact('due', 'status'));
    }

    private function apply(string $id, ?array $definition): void
    {
        if ($definition === null) {
            $this->plans->del($id);
            return;
        }
        $payload = json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($payload) > self::PAYLOAD_BYTES) {
            throw new \LengthException('单个定时任务配置超过 8192 字节');
        }
        $previous = $this->plans->get($id, 'payload');
        if ($previous === $payload || (is_string($previous) && self::sameJson(json_decode($previous), json_decode($payload)))) {
            return;
        }
        $due = strtotime(ScheduleCalculator::nextRunAt($definition['schedule_type'], $definition['schedule_config']));
        $this->put($id, $payload, $due, bin2hex(random_bytes(12)));
    }

    /** JSON 对象按字段比较，数组保留位置，标量保留类型。原始参数仍按注册时的顺序交给处理器。 */
    private static function sameJson(mixed $left, mixed $right): bool
    {
        if ($left instanceof \stdClass && $right instanceof \stdClass) {
            $left = get_object_vars($left);
            $right = get_object_vars($right);
        }
        if (!is_array($left) || !is_array($right)) {
            return $left === $right;
        }
        if (count($left) !== count($right)) {
            return false;
        }
        foreach ($left as $key => $value) {
            if (!array_key_exists($key, $right) || !self::sameJson($value, $right[$key])) {
                return false;
            }
        }
        return true;
    }

    private function put(string $id, string $payload, int $due, string $version): void
    {
        if (strlen($payload) > self::PAYLOAD_BYTES) {
            throw new \LengthException('单个定时任务配置超过 8192 字节');
        }
        if (!@$this->plans->set($id, compact('due', 'payload', 'version') + ['status' => 'pending'])) {
            throw new \OverflowException('本实例定时任务表已满，请增加容量后重启');
        }
    }
}
