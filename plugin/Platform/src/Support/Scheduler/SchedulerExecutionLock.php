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

use Hyperf\Redis\RedisFactory;
use Swoole\Coroutine;

use function Hyperf\Config\config;

/** Redis 仅减少并发竞争；断连时由同一个数据库窗口事务裁决。 */
final class SchedulerExecutionLock
{
    public function __construct(private RedisFactory $redis) {}

    public function run(string $scope, callable $claim): void
    {
        if (!config('workspace.scheduler.redis_lock', false)) {
            $claim();
            return;
        }
        $key = 'scheduler-lock:' . config('cache.stores.redis.prefix', 'smartadmin:') . hash('sha256', $scope);
        $token = bin2hex(random_bytes(16));
        try {
            $client = $this->redis->get((string)config('cache.stores.redis.options.pool', 'default'));
            if (!$client->set($key, $token, ['nx', 'ex' => 60])) {
                return;
            }
        } catch (\Throwable) {
            $claim();
            return;
        }
        $heartbeat = Coroutine::create(static function () use ($client, $key, $token): void {
            try {
                while (Coroutine::sleep(20) && $client->eval("if redis.call('get',KEYS[1]) == ARGV[1] then return redis.call('expire',KEYS[1],60) end return 0", [$key, $token], 1)) {
                    // 所有权变化或 Redis 不可用后由数据库租约继续保护执行。
                }
            } catch (\Throwable) {
                return;
            }
        });
        try {
            $claim();
        } finally {
            if ($heartbeat && Coroutine::exists($heartbeat)) {
                Coroutine::cancel($heartbeat);
            }
            try {
                $client->eval("if redis.call('get',KEYS[1]) == ARGV[1] then return redis.call('del',KEYS[1]) end return 0", [$key, $token], 1);
            } catch (\Throwable) {
                // 离线租约会自行到期，不能覆盖已完成的业务结果。
            }
        }
    }
}
