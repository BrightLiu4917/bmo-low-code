<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Services\LowCode\BuiltinMenu;

use BrightLiu\LowCode\Models\LowCodePersonalizeModule;
use BrightLiu\LowCode\Services\LowCode\LowCodeCombiService;

/**
 * 内置菜单注册表：自动发现 Menus/ 目录下继承 BuiltinMenu 的类，新增菜单不需要在这里登记。
 */
final class BuiltinMenuRegistry
{
    /**
     * @var array<int, BuiltinMenu>|null
     */
    private static ?array $menus = null;

    /**
     * 已开启的内置菜单（按 weight 倒序，相同时按类名排序，保证追加顺序稳定）
     *
     * @return array<int, BuiltinMenu>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::all(), static fn (BuiltinMenu $menu) => $menu->enabled()));
    }

    /**
     * 已开启的内置菜单对应的内存菜单模型，用于追加到个性化菜单数据末尾
     *
     * @return array<int, LowCodePersonalizeModule>
     */
    public static function modules(): array
    {
        return array_map(static fn (BuiltinMenu $menu) => $menu->makeModule(), self::enabled());
    }

    /**
     * 按内置菜单 ID 查找已开启的内置菜单
     */
    public static function find(string $id): ?BuiltinMenu
    {
        if ('' === $id) {
            return null;
        }

        foreach (self::enabled() as $menu) {
            if ($menu->id() === $id) {
                return $menu;
            }
        }

        return null;
    }

    /**
     * 处理 pre 接口返回的列表配置：组合 code 属于内置菜单时，去掉该菜单声明隐藏的筛选项。
     * 在缓存之后处理，不影响其它菜单对同一列表配置的使用。
     */
    public static function handlePreConfig(string $combiCode, array $preData): array
    {
        if (!str_contains($combiCode, '#')) {
            return $preData;
        }

        $moduleId = LowCodeCombiService::make()->resolveCombiCodeMapping($combiCode)[0]['personalize_module_id'] ?? '';
        $menu = self::find((string) $moduleId);
        if (null === $menu || [] === ($hiddenFields = $menu->hiddenFilterFields())) {
            return $preData;
        }

        $preConfig = $preData['pre_config'] ?? null;
        if ((!is_array($preConfig) && !$preConfig instanceof \ArrayAccess) || !is_array($preConfig['filter'] ?? null)) {
            return $preData;
        }

        $preConfig['filter'] = array_values(array_filter(
            $preConfig['filter'],
            static fn ($item) => !in_array((string) data_get($item, 'field', ''), $hiddenFields, true)
        ));
        $preData['pre_config'] = $preConfig;

        return $preData;
    }

    /**
     * @return array<int, BuiltinMenu>
     */
    private static function all(): array
    {
        if (null !== self::$menus) {
            return self::$menus;
        }

        $files = glob(__DIR__ . '/Menus/*.php') ?: [];
        sort($files);

        $menus = [];
        foreach ($files as $file) {
            $class = __NAMESPACE__ . '\\Menus\\' . basename($file, '.php');

            if (is_subclass_of($class, BuiltinMenu::class) && !(new \ReflectionClass($class))->isAbstract()) {
                $menus[] = new $class();
            }
        }

        // PHP 8 的 usort 是稳定排序，权重相同时保持上面的类名顺序
        usort($menus, static fn (BuiltinMenu $a, BuiltinMenu $b) => $b->weight() <=> $a->weight());

        return self::$menus = $menus;
    }
}
