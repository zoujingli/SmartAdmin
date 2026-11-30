<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Command;

use Hyperf\Command\Annotation\Command;
use Hyperf\Command\Command as HyperfCommand;
use Library\Command\Concerns\CommandOutput;
use Library\Constants\Status;
use Platform\Model\PlatformUser;
use Platform\Support\PlatformBootstrapSeed;
use Symfony\Component\Console\Input\InputOption;

/**
 * 重置系统超级管理员密码。
 *
 * 该命令只处理明确指定的平台超级管理员，用于本地开发或生产应急恢复。
 * 密码写入仍走 PlatformUser 模型访问器，由 password_hash() 生成数据库哈希。
 */
#[Command(name: 'smart:password:reset', description: 'Reset platform administrator password')]
final class ResetAdminPassword extends HyperfCommand
{
    use CommandOutput;

    /**
     * 定义命令参数。
     */
    public function configure(): void
    {
        $this->setDescription('Reset platform administrator password')
            ->addOption('password', null, InputOption::VALUE_OPTIONAL, 'New platform administrator password. Omit it to input a hidden password interactively')
            ->addOption('default', null, InputOption::VALUE_NONE, 'Reset to the initialized default password admin')
            ->addOption('username', null, InputOption::VALUE_REQUIRED, 'Platform administrator username', PlatformBootstrapSeed::SUPER_USERNAME)
            ->addOption('enable', null, InputOption::VALUE_NONE, 'Enable the platform administrator account while resetting password')
            ->addOption('restore', null, InputOption::VALUE_NONE, 'Restore the platform administrator account if it is soft deleted')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Emit report as JSON');
    }

    /**
     * 执行密码重置。
     *
     * 明文密码只来自命令行参数或隐藏输入，不输出到终端；保存时由模型访问器统一哈希。
     */
    public function handle(): int
    {
        $json = (bool)$this->input->getOption('json');
        $enable = (bool)$this->input->getOption('enable');
        $restore = (bool)$this->input->getOption('restore');
        $username = trim((string)$this->input->getOption('username'));

        $password = $this->resolvePassword();
        if ($password === null) {
            return $this->fail('Password is required or confirmation does not match. Use --password or run interactively.', $json);
        }
        if (strlen($password) < 5) {
            return $this->fail('Password length must be at least 5 characters.', $json);
        }

        /** @var null|PlatformUser $user */
        $user = PlatformUser::query()
            ->withTrashed()
            ->where('username', $username)
            ->first();
        if (!$user instanceof PlatformUser) {
            return $this->fail('Platform administrator not found.', $json, ['username' => $username]);
        }

        $wasDeleted = $user->trashed();
        if ($wasDeleted && !$restore) {
            return $this->fail('Platform administrator is soft deleted. Re-run with --restore to recover it.', $json, [
                'username' => $username,
                'user_id' => (int)$user->id,
            ]);
        }

        if ($wasDeleted) {
            $user->restore();
        }
        if ($enable) {
            $user->status = Status::ENABLED;
        }

        $user->fill(['password' => $password]);
        if (!$user->save()) {
            return $this->fail('Failed to reset platform administrator password.', $json, [
                'username' => $username,
                'user_id' => (int)$user->id,
            ]);
        }

        $report = [
            'success' => true,
            'username' => $username,
            'user_id' => (int)$user->id,
            'restored' => $wasDeleted,
            'enabled' => $enable,
            'password' => '***',
        ];

        if ($json) {
            $this->outputJsonPayload($report);
        } else {
            $this->line(sprintf('Platform administrator password reset successfully. user_id=%d username=%s', (int)$user->id, $username));
            if ($wasDeleted) {
                $this->warn('Platform administrator was restored from recycle state.');
            }
            if ($enable) {
                $this->line('Platform administrator was enabled.');
            }
            $this->line('Existing login tokens are invalidated by the password change.');
        }

        return self::SUCCESS;
    }

    /**
     * 解析新密码。
     */
    private function resolvePassword(): ?string
    {
        if ((bool)$this->input->getOption('default')) {
            return PlatformBootstrapSeed::DEFAULT_PASSWORD;
        }

        $passwordOption = $this->input->getOption('password');
        $hasPasswordOption = is_string($passwordOption) && $passwordOption !== '';

        if ($hasPasswordOption) {
            return $passwordOption;
        }
        if (!$this->input->isInteractive()) {
            return null;
        }

        $password = (string)$this->secret('New platform administrator password');
        $confirm = (string)$this->secret('Confirm platform administrator password');
        if ($password === '' || $password !== $confirm) {
            return null;
        }

        return $password;
    }

    /**
     * 输出失败响应并返回标准失败退出码。
     *
     * @param array<string, mixed> $context
     */
    private function fail(string $message, bool $json, array $context = []): int
    {
        if ($json) {
            $this->outputJsonPayload(array_merge([
                'success' => false,
                'message' => $message,
            ], $context));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
