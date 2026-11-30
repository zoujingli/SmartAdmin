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

$keyPath = trim((string)env('PASSWORD_CRYPTO_KEY_PATH', ''));

return [
    // 多实例必须通过 PASSWORD_CRYPTO_KEY_PATH 指向同一份受保护密钥，避免负载均衡后 kid 不一致。
    'key_path' => $keyPath !== '' ? $keyPath : runpath('runtime/keys/password_crypto.pem'),
    'key_bits' => 3072,
];
