<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Services\LowCode\BuiltinMenu\Menus;

use BrightLiu\LowCode\Services\LowCode\BuiltinMenu\BuiltinMenu;

/**
 * 指派给我的患者
 */
final class AssignedPatientsMenu extends BuiltinMenu
{
    public function id(): string
    {
        return 'assigned_patients';
    }

    public function title(): string
    {
        return '指派给我的患者';
    }

    public function path(): string
    {
        return '/Patient/assigned-patients';
    }

    public function filters(): array
    {
        return [['_c.search', '=', 'assigned_patients']];
    }

    public function hiddenFilterFields(): array
    {
        // 模板里的「状态筛选」，已被本菜单的固定条件取代
        return ['_c.search'];
    }

    public function configName(): string
    {
        return 'assigned-patients';
    }
}
