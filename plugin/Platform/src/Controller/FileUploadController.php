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
use Library\Interfaces\UserModelInterface;
use Platform\Service\FileUploadService;
use Platform\Service\UploadConfigService;

/** 两端共用的上传协议；每个上传会话绑定身份域、客户和用户。 */
#[Controller(prefix: 'file/upload')]
final class FileUploadController extends CoreController
{
    public function __construct(private FileUploadService $uploads, private UploadConfigService $uploadConfig) {}

    /**
     * 获取上传运行时配置。
     *
     * 上传链路服务于文件管理、个人头像和业务富文本等多个入口；
     * 这里只校验合法登录用户模型，具体页面是否展示上传入口仍由各自权限码控制。
     */
    #[GetMapping(path: 'runtime')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    public function uploadRuntime(): array
    {
        $this->success('获取成功', $this->uploadConfig->getRuntimeConfig());
    }

    /**
     * 准备上传会话。
     */
    #[PostMapping(path: 'prepare')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    #[Logger(name: '准备上传文件')]
    public function uploadPrepare(RequestInterface $request): array
    {
        $this->success('获取成功', $this->uploads->prepare($request->all()));
    }

    /**
     * 中转上传（单文件）。
     */
    #[PostMapping(path: 'relay')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    #[Logger(name: '中转上传文件')]
    public function uploadRelay(RequestInterface $request): array
    {
        $file = $request->file('file');
        if (!$file) {
            $this->error('缺少上传文件');
        }

        $sessionId = (string)$request->input('upload_session_id', '');
        $this->success('上传成功', $this->uploads->handleRelayUpload($sessionId, $file));
    }

    /**
     * 中转上传分块。
     */
    #[PostMapping(path: 'relay-chunk')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    #[Logger(name: '中转分块上传文件')]
    public function uploadRelayChunk(RequestInterface $request): array
    {
        $file = $request->file('file');
        if (!$file) {
            $this->error('缺少上传分块');
        }

        $this->success('上传成功', $this->uploads->handleRelayChunkUpload($request->all(), $file));
    }

    /**
     * 获取分片上传签名。
     */
    #[PostMapping(path: 'part-sign')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    public function uploadPartSign(RequestInterface $request): array
    {
        $sessionId = (string)$request->input('upload_session_id', '');
        $partNumber = (int)$request->input('part_number', 0);
        $this->success('获取成功', $this->uploads->signPart($sessionId, $partNumber));
    }

    /**
     * 完成上传会话。
     */
    #[PostMapping(path: 'complete')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    #[Logger(name: '完成上传文件')]
    public function uploadComplete(RequestInterface $request): array
    {
        $this->success('上传成功', $this->uploads->complete($request->all()));
    }

    /**
     * 中止上传会话。
     */
    #[PostMapping(path: 'abort')]
    #[Auth(name: '上传文件', type: Auth::LOGIN, menu: false, userModel: UserModelInterface::class)]
    #[Logger(name: '终止上传文件')]
    public function uploadAbort(RequestInterface $request): array
    {
        $sessionId = (string)$request->input('upload_session_id', '');
        $this->success('操作成功', $this->uploads->abort($sessionId));
    }
}
