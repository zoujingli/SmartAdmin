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
use Hyperf\Di\Annotation\Inject;
use Platform\Service\WorkspaceService;

/** 使用已配置的 active 工作区密钥重加密所有客户独立库连接密文。 */
#[Command(name: 'smart:workspace:rotate-credentials', description: 'Re-encrypt workspace database credentials')]
final class WorkspaceCredentialRotate extends HyperfCommand
{
    #[Inject]
    protected WorkspaceService $workspaces;

    public function handle(): void
    {
        $result = $this->workspaces->rotateCredentialKeys();
        $this->line(sprintf('独立库连接密钥重加密完成，更新 %d 条记录，失败 %d 条。', $result['updated'], count($result['failed'])));
        if ($result['failed'] !== []) {
            $this->line('失败的数据源编号：' . implode(',', $result['failed']));
            $this->exitCode = 1;
        }
    }
}
