<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use function Hyperf\Support\env;

/*
 * 客户独立工作区运行配置。
 *
 * WORKSPACE_CREDENTIAL_KEY 用于独立库连接密文，部署密钥轮换时保留上一版本只读密钥，
 * 新写入始终使用 active_key。未配置 active_key 时仅为本地开发回退到旧派生密钥。
 */
return [
    'credential' => [
        'active_id' => trim((string)env('WORKSPACE_CREDENTIAL_KEY_ID', 'v1')) ?: 'v1',
        'active_key' => trim((string)env('WORKSPACE_CREDENTIAL_KEY', '')),
        'previous_id' => trim((string)env('WORKSPACE_CREDENTIAL_PREVIOUS_KEY_ID', '')),
        'previous_key' => trim((string)env('WORKSPACE_CREDENTIAL_PREVIOUS_KEY', '')),
    ],
    'scheduler' => [
        'sync_interval' => max(5, (int)env('SCHEDULER_SYNC_INTERVAL', 30)),
        'redis_lock' => (bool)env('SCHEDULER_REDIS_LOCK', false),
        'table_capacity' => max(64, (int)env('SCHEDULER_TABLE_CAPACITY', 2048)),
        // 调度器每轮最多选择有限客户，并通过 next_check_at 避免离线库高频重试。
        'max_candidates' => max(1, (int)env('WORKSPACE_SCHEDULER_MAX_CANDIDATES', 128)),
        'per_tenant_limit' => max(1, (int)env('WORKSPACE_SCHEDULER_PER_TENANT_LIMIT', 4)),
        'max_backoff_seconds' => max(10, (int)env('WORKSPACE_SCHEDULER_MAX_BACKOFF', 300)),
    ],
];
