<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Controllers\LowCode;

use BrightLiu\LowCode\Services\LowCode\LowCodePersonalizeModuleService;
use Gupo\BetterLaravel\Http\BaseController;
use Illuminate\Http\JsonResponse;

/**
 * 初始化预设自定义菜单模块
 */
final class InitPersonalizeModuleController extends BaseController
{
    public function __invoke(LowCodePersonalizeModuleService $srv): JsonResponse
    {
        return $this->responseData([
            'created' => $srv->initPreset(),
        ]);
    }
}
