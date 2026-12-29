<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Services\LowCode\BuiltinMenu;

use BrightLiu\LowCode\Models\LowCodePersonalizeModule;

/**
 * 内置个性化菜单（系统提供，固定追加在个性化菜单末尾，不入库，不参与自定义菜单的保存/删改）。
 *
 * 新增一个内置菜单只需在 Menus/ 目录下新建一个继承本类的类，由 BuiltinMenuRegistry 自动发现：
 *  - routes 接口：追加到路由列表末尾
 *  - simple-list 接口：生成各状态 tab，其 route_group 包含本菜单的 path
 *  - list/query 等查询：组合 code 第三段为 id() 时，自动补上 filters()
 */
abstract class BuiltinMenu
{
    /**
     * 内置菜单 ID（组合 code 的第三段）。
     * 必须是非数字（避免和入库菜单的自增 ID 冲突），且不能包含 # 和 , 字符。
     */
    abstract public function id(): string;

    /**
     * 菜单标题
     */
    abstract public function title(): string;

    /**
     * 前端路由 path，同时也是列表配置 route_group 的匹配值
     */
    abstract public function path(): string;

    /**
     * 查询该菜单下的列表时，固定追加的 filters
     */
    abstract public function filters(): array;

    /**
     * 该菜单下需要从列表筛选项（pre 接口 pre_config.filter）中去掉的字段，按筛选项的 field 匹配。
     * 需要子类手动声明，默认不隐藏任何筛选项。
     *
     * @return array<int, string>
     */
    public function hiddenFilterFields(): array
    {
        return [];
    }

    /**
     * 配置名，对应 config('low-code.builtin-menus.{configName}.enabled') 开关（默认关闭），
     * 同时是 env 命名中的菜单名：BLC_BUILTIN_MENU_{菜单名}_ENABLED
     */
    abstract public function configName(): string;

    public function enabled(): bool
    {
        return (bool) config(sprintf('low-code.builtin-menus.%s.enabled', $this->configName()), false);
    }

    /**
     * 权重，仅用于内置菜单之间排序：越大越靠前（与入库菜单的 weight 排序方向一致）。
     * 权重相同时按类名排序。内置菜单整体始终追加在入库菜单之后。
     */
    public function weight(): int
    {
        return 0;
    }

    public function icon(): string
    {
        return 'sidebar-team';
    }

    public function component(): string
    {
        return '/Patient/ManagedPatient';
    }

    /**
     * 构造内存中的菜单模型，使其能走与入库菜单相同的 Resource / 组合 code 逻辑
     */
    public function makeModule(): LowCodePersonalizeModule
    {
        // 主键改为字符串类型，否则 id 会被模型自动 cast 成 int（非数字变 0）
        return (new LowCodePersonalizeModule())->setKeyType('string')->setIncrementing(false)->forceFill([
            'id' => $this->id(),
            'title' => $this->title(),
            'module_id' => null,
            'module_ids' => [],
            // 0 = 管理路径「全部」，避免开启管理路径时菜单被隐藏
            'sub_module_ids' => ['0'],
            'module_type' => 'crowd_patients',
            'metadata' => [
                'meta' => [
                    'icon' => $this->icon(),
                    'title' => $this->title(),
                    'component' => $this->component(),
                    'customize' => false,
                    'keepAlive' => true,
                    'showCrowd' => false,
                    'showStatus' => true,
                ],
                'path' => $this->path(),
            ],
        ]);
    }
}
