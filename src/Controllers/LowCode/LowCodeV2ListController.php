<?php

declare(strict_types = 1);

namespace BrightLiu\LowCode\Controllers\LowCode;

use Illuminate\Support\Arr;
use BrightLiu\LowCode\Tools\Uuid;
use BrightLiu\LowCode\Enums\Foundation\Logger;
use BrightLiu\LowCode\Enums\Model\AdminPreference\SceneEnum;
use BrightLiu\LowCode\Services\QueryEngineService;
use BrightLiu\LowCode\Services\BmpBaseLineService;
use BrightLiu\LowCode\Resources\LowCode\LowCodeList\QuerySource;
use BrightLiu\LowCode\Enums\Model\LowCode\LowCodeList\ListTypeEnum;
use BrightLiu\LowCode\Resources\LowCode\V2\LowCodeList\SimpleListSource;
use BrightLiu\LowCode\Models\AdminPreference;
use BrightLiu\LowCode\Models\LowCodePersonalizeModule;
use BrightLiu\LowCode\Models\LowCodeList;
use BrightLiu\LowCode\Models\LowCodePart;
use BrightLiu\LowCode\Models\LowCodeTemplateHasPart;
use Gupo\BetterLaravel\Http\BaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use BrightLiu\LowCode\Services\LowCode\LowCodeListService;
use BrightLiu\LowCode\Services\CrowdKitService;
use BrightLiu\LowCode\Services\LowCode\LowCodeCombiService;
use BrightLiu\LowCode\Services\LowCode\BuiltinMenu\BuiltinMenuRegistry;
use BrightLiu\LowCode\Services\LowCode\AdminPreferenceService;
use BrightLiu\LowCode\Services\LowCode\ColumnAppender\AppenderManager;
use BrightLiu\LowCode\Services\PatientColumnContext;
use BrightLiu\LowCode\Traits\Context\WithOrgContext;

/**
 * 低代码-列表
 */
final class LowCodeV2ListController extends BaseController
{
    use WithOrgContext;

    /**
     * @param  \BrightLiu\LowCode\Services\LowCode\LowCodeListService  $service
     */
    public function __construct(protected LowCodeListService $service)
    {
    }

    /**
     * 简单列表
     */
    public function simpleList(Request $request): JsonResponse
    {
        $list = LowCodeList::query()
            ->byContextDisease()
            ->byContextScene()
            ->where(
                'list_type',
                '<>',
                ListTypeEnum::GENERAL
            )->select([
                'id',
                'admin_name',
                'code',
                'parent_code',
                'crowd_type_code',
                'route_group',
                'query_scope',
            ])->customPaginate(true);

        try {
            // 获取个性化菜单
            $personalizeModules = LowCodePersonalizeModule::query()->byContextDisease()->byContextScene()->where(
                    'org_code',
                    $this->getAffiliatedOrgCode()
                )->where(
                    'module_type',
                    'crowd_patients'
                )->orderByDesc('weight')->get([
                    'id',
                    'title',
                    'module_id',
                    'module_ids',
                    'module_meta',
                    'sub_module_ids',
                    'module_type',
                    'metadata',
                    'created_at',
                ])->push( // 末尾追加已开启的内置菜单，使其 path 进入 route_group
                    ...BuiltinMenuRegistry::modules()
                )->map(function (
                    LowCodePersonalizeModule $item,
                ) {
                    $virtual = new LowCodeList([
                        'id'          => $item->id,
                        'admin_name'  => $item->title,
                        'code'        => implode(',', $item->resolveCrowdIds()),
                        'parent_code' => '',
                        'route_group' => [
                            $item->metadata['path'],
                        ],
                    ]);
                    $virtual->setAttribute('has_manage_path', $item->resolveManageProjectIds() !== []);
                    // 菜单 ID 可能是非数字的内置菜单 ID，不能用会被 cast 成 int 的 id
                    $virtual->setAttribute('personalize_module_id', (string) $item->getKey());

                    return $virtual;
                });


            $combiSrv = LowCodeCombiService::make();

            // 个性化菜单的code由 列表code + 特征人群code  组成
            $personalizeList = collect();
            $personalizeModules->each(
                function ($personalizeModule, $i) use (
                    $personalizeList,
                    $list,
                    $combiSrv
                ) {
                    // TODO: 目录所有个性化菜单共用tabs，待完善
                    $list->each(
                        function ($item) use (
                            $i,
                            $personalizeModule,
                            $personalizeList,
                            $combiSrv
                        ) {
                            if (!$item->exposeAsStatusTab((bool) ($personalizeModule->has_manage_path ?? false))) {
                                return;
                            }

                            $listItem = clone $item;

                            // 虚拟ID，避免主键冲突
                            $listItem['id']   = ($i + 1) * 10000000000 +
                                $listItem['id'];
                            $listItem['route_group']
                                              = $personalizeModule['route_group'];
                            $listItem['code'] = $combiSrv->combiListCode(
                                (string) $listItem['code'],
                                (string) $personalizeModule->code,
                                (string) $personalizeModule->personalize_module_id
                            );

                            $personalizeList->push($listItem);
                        }
                    );
                }
            );

            $list->setCollection($personalizeList);
        } catch (\Throwable $e) {
        }

        return $this->responseData($list, SimpleListSource::class);
    }

    /**
     * 查询数量
     */
    public function queryCount(Request $request): JsonResponse
    {
        $data  = [];
        $codes = $request->input('codes', null);

        $filters = (array) $request->input('filters', []);

        $listSrv = LowCodeListService::make();

        // TODO: 按人群患者查询时，需要携带条件
        foreach ($codes as $key => $code) {
            $data[$key]['crowd_type_total_count'] = $listSrv->queryCount(
                [['code' => $code, 'filters' => $filters ]]
            );
            $data[$key]['crowd_type_code']        = $code;
        }
        return $this->responseData($data);
    }

    /**
     * 预请求
     */
    public function pre(Request $request, LowCodeListService $srv): JsonResponse
    {
        $code = (string)$request->input('code', null);

        $data = $srv->pre(
            LowCodeCombiService::instance()->resolveListCode($code)
        );

        try {
            // 内置菜单下去掉已被菜单固定的筛选项
            $data = BuiltinMenuRegistry::handlePreConfig($code, $data);
        } catch (\Throwable $e) {
        }

        try {
            $data['pre_config']['column'] = AdminPreferenceService::make()
                ->handleColumnConfig(
                    listCode: $code,
                    columnConfig: $data['pre_config']['column'] ?? [],
                    enrich: true
                );
        } catch (\Throwable $e) {
        }

        return $this->responseData($data);
    }

    /**
     * 查询数据
     */
    public function query(Request $request)
    {
        $inputArgs = $request->input('input_args');
        $export    = $request->input('export', false);
        $isSimplePaginate = (bool) $request->input('is_simple_paginate', false);

        $data      = LowCodeListService::instance()->query(
            inputArgs: $inputArgs,
            export: $export,
            isSimplePaginate: $isSimplePaginate
        );
        try {
            // 获取人群分类信息：在新版中已通过更优的方式获取，这里做兜底兼容处理
            /** @see \BrightLiu\LowCode\Services\CustomQueryEngineService::attachCrowdGroup */
            if (!empty($data) && $data->isNotEmpty() && !in_array('_crowds', array_keys((array) $data->first()))) {
                // 追加人群分类信息
                $empis = $data->pluck('empi')->toArray();

                //查询人群分类表里人群
                $crowds  = BmpBaseLineService::instance()->getPatientCrowds(empis:$empis,selectType: 0);
                Logger::LOW_CODE_LIST->debug('获取人群分类',[$crowds]);
                $grouped = [];
                foreach ($crowds as $item) {
                    $empi = $item->empi;
                    if (!isset($grouped[$empi])) {
                        $grouped[$empi] = [];
                    }
                    $grouped[$empi][] = [
                        'group_id'   => $item->group_id,
                        'group_name' => $item->group_name,
                    ];
                }

                //$grouped 将患者的人群分类收集到一起
                $data->each(function ($item) use ($grouped) {
                    if (isset($grouped[$item->empi])) {
                        $res           = (array)$grouped[$item->empi ?? ''];
                        $item->_crowds = implode(
                            ',',
                            array_filter(array_column($res ?? [], 'group_name'))
                        );
                    }
                });
            }

            if ($export) {
                $code = data_get($inputArgs, '0.code', '');
                if (!empty($code)) {
                    $code = explode('#', $code);
                }
                $headers        = $this->service->pre(
                    (Arr::first($code, null, ''))
                );
                $headersColumns = data_get($headers, 'pre_config.column', []);
                $code           = addslashes(Arr::first($code, null, '')); // 防止SQL注入
                $adminName      = LowCodeList::query()->where('code', $code)
                    ->value('admin_name');
                $filename       = ($adminName ?? 'export').'-'.
                    date('Y-m-d-H-i-s');
                return $this->service->exportWithMaatExcel(
                    data: $data,
                    filename: $filename,
                    headers: $headersColumns
                );
            }
        } catch (\Throwable $exception) {
            Logger::LOW_CODE_LIST->error('list-query-error', [
                'inputs'      => $inputArgs ?? [],
                'error'       => $exception->getMessage(),
                'trace'       => $exception->getTraceAsString(),
                'line'        => $exception->getLine(),
                'file'        => $exception->getFile(),
                'export_data' => $export ?? false,
            ]);
        }

        // 预取展示列枚举映射，供 QueryResource 使用
        try {
            $listCode = data_get($inputArgs, '0.code', '');
            if (!empty($listCode)) {
                $displayedColumnKeys = LowCodeListService::instance()->getFinalColumnKeys($listCode) ?? [];

                if ($displayedColumnKeys) {
                    PatientColumnContext::preload($displayedColumnKeys);
                }
            }
        } catch (\Throwable $e) {
            // 降级：不预取枚举，QueryResource 走降级路径
        }

        return $this->responseData($data, class_map(QuerySource::class));
    }

    /**
     * 可选列
     */
    public function optionalColumns(
        Request $request,
        CrowdKitService $srv,
    ): JsonResponse {
        $data = $srv->getOptionalColumns()->toArray();

        // 获取追加列的元数据
        try {
            $appenderColumns = AppenderManager::collectMetadata();
            $existingGroupNames = array_column($data, 'name');
            foreach ($appenderColumns as $appenderColumn) {
                $name = $appenderColumn['name'] ?? null;
                $key = array_search($name, $existingGroupNames, true);

                if ($key !== false && isset($appenderColumn['columns'])) {
                    $data[$key]['columns'] = array_merge(
                        $data[$key]['columns'] ?? [],
                        $appenderColumn['columns']
                    );
                } else {
                    $data[] = $appenderColumn;
                    $existingGroupNames[] = $name;
                }
            }

            /**
             * 标识字段的可排序属性
             * 目前仅日期、时间、日期时间类型的字段被标识为可排序，后续可根据需要扩展更多类型
             */

            $sortableTypes = explode_str_array(config('low-code.sortable-columns-types', 'date,time,datetime'));
            $data = collect($data)->map(
                fn ($item) => [
                    ...$item,
                    'columns' => collect($item['columns'] ?? [])->map(
                        fn ($column) => [
                            ...$column,
                            'sortable' => in_array($column['type'] ?? '', $sortableTypes),
                        ]
                    )->toArray(),
                ]
            )->toArray();
        } catch (\Throwable $e) {
            Logger::LOW_CODE_LIST->error('fetch-appender-metadata-error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);
        }

        return $this->responseData(['items' => $data]);
    }

    /**
     * 获取列偏好设置
     */
    public function getColumnPreference(Request $request): JsonResponse
    {
        $listCode = (string)$request->input('list_code', '');

        if (empty($listCode)) {
            return $this->responseError('参数错误');
        }

        $originalColumns = AdminPreference::query()->where(
                'scene',
                SceneEnum::LIST_COLUMNS
            )->where('pkey', $listCode)->value('pvalue');

        // 缺省时，从low_code_part中解析获取
        if (empty($originalColumns)) {
            $listCode    = LowCodeCombiService::instance()->resolveListCode(
                $listCode
            );
            $lowCodeList = LowCodeList::query()->where('code', $listCode)
                ->first(['template_code_column']);
            if (empty($lowCodeList)) {
                return $this->responseData(['items' => []]);
            }

            $partCodes = LowCodeTemplateHasPart::query()->where(
                    'template_code',
                    $lowCodeList['template_code_column']
                )->pluck('part_code');

            if ($partCodes->isEmpty()) {
                return $this->responseData(['items' => []]);
            }

            $columns = LowCodePart::query()->whereIn(
                    'code',
                    $partCodes->toArray()
                )->where('content_type', 1)->pluck('content');

            $originalColumns = $columns->map(fn ($item) => [
                'name' => $item['title'] ?? '',
                'column' => $item['key'] ?? '',
                'sortable' => $item['sortable'] ?? false,
                'is_default_sort' => $item['is_default_sort'] ?? false,
                'default_sort_order' => $item['default_sort_order'] ?? 'desc',
            ])->toArray();
        } else {
            $originalColumns = array_map(fn ($item) => [
                'name' => $item['name'] ?? '',
                'column' => $item['column'] ?? '',
                'sortable' => $item['sortable'] ?? false,
                'is_default_sort' => $item['is_default_sort'] ?? false,
                'default_sort_order' => $item['default_sort_order'] ?? 'desc',
            ], $originalColumns);
        }

        $columns = array_column($originalColumns, 'column');

        return $this->responseData(['items' => $columns, 'original' => $originalColumns]);
    }

    /**
     * 更新列偏好设置
     */
    public function updateColumnPreference(Request $request): JsonResponse
    {
        $listCode = (string)$request->input('list_code', '');

        $columns = (array)$request->input('columns', []);

        if (empty($listCode)) {
            return $this->responseError('参数错误');
        }

        $preference = AdminPreference::query()->where(
                'scene',
                SceneEnum::LIST_COLUMNS
            )->where('pkey', $listCode)->first();

        if (empty($preference)) {
            AdminPreference::query()->create([
                'scene'  => SceneEnum::LIST_COLUMNS,
                'pkey'   => $listCode,
                'pvalue' => $columns,
                //                'admin_id' => AdminContext::instance()->getAdminId(),
            ]);
        } else {
            $preference->update(['pvalue' => $columns]);
        }

        return $this->responseSuccess();
    }

    /**
     * 根据 code_prefix 解析完整 list_code。
     */
    public function resolveListCode(Request $request): JsonResponse
    {
        $codePrefix = (string) $request->input('code_prefix', '');

        if (empty($codePrefix)) {
            return $this->responseError('参数错误');
        }

        $listCode = LowCodeList::query()
            ->byContextDisease()
            ->byContextScene()
            ->where('code', 'like', $codePrefix.'%')
            ->value('code');

        return $this->responseData(['list_code' => (string) $listCode]);
    }
}
