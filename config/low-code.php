<?php

use BrightLiu\LowCode\Enums\Foundation\Middleware;
use BrightLiu\LowCode\Resources\LowCode\LowCodeList\QuerySource;
use BrightLiu\LowCode\Services\LowCode\QueryBuilder\DefaultQueryBuilder;

return [
    // 开发环境是否
    'dev-enable' => env('DEV_ENABLE', false),

    // 初始化脚本
    'init' => [
        // 默认模板
        'default_template' => env('BLC_INIT_DEFAULT_TEMPLATE', 'template.json'),
    ],

    // 个性化菜单的管理路径。关闭时不使用 query_scope、sub_module_ids 改变查询和状态展示
    'personalize-manage-path' => [
        'enabled' => env('BLC_PERSONALIZE_MANAGE_PATH_ENABLED', false),
    ],

    // 内置个性化菜单（系统提供，不入库，固定追加在个性化菜单 routes 末尾）。
    // 每个菜单一个子项，对应 Services/LowCode/BuiltinMenu/Menus/ 下的类（类的 configName() 即子项名）。
    // 所有开关默认关闭；env 命名规则：BLC_BUILTIN_MENU_{菜单名}_ENABLED
    'builtin-menus' => [
        // 指派给我的患者
        'assigned-patients' => [
            'enabled' => env('BLC_BUILTIN_MENU_ASSIGNED_PATIENTS_ENABLED', false),
        ],
    ],

    // 自定义查询构建器
    'custom-query' => [
        'enabled' => env('BLC_CUSTOM_QUERY_ENABLED', false),

        'builder' => env('BLC_CUSTOM_QUERY_BUILDER', DefaultQueryBuilder::class),

        'options' => [
            'force_index' => env('BLC_CUSTOM_QUERY_FORCE_INDEX', false),

            // 场景表连宽表时，INNER JOIN 是否切换为 STRAIGHT_JOIN（优化查询速度，强制按书写顺序连接，仅 MySQL）
            'straight_join' => env('BLC_CUSTOM_QUERY_STRAIGHT_JOIN', false),
        ]
    ],

    "cache-model" => [
        // 是否开启 id/code 缓存
        'enable-id-code-cache' => env('ENABLE_ID_CODE_CACHE',false),

        // 是否开启 SQL 查询缓存（含 with）
        'enable-query-cache' => env('ENABLE_QUERY_CACHE',false),

        // 模型保存/删除时是否清理该模型 tag 下所有缓存
        'flush-tag-on-update' => env('CACHE_MODEL_FLUSH_TAG_ON_UPDATE',false),

        // 缓存有效时间（秒）
        'ttl' => env('CACHE_MODEL_TTL',600),
    ],

    //业务中台相关
    'bmo-baseline' => [
            // 基线数据库
            'database'=>[
                // 是否严格模式，开启后会对字段进行严格校验，关闭后会自动过滤掉不存在的字段，默认为true
                // 用于控制DbConnectionManager
                'strict-mode' => env('BLC_BASELINE_DATABASE_STRICT_MODE', true),

                // 人群类型表 一般都是 feature_user_detail
                'crowd-type-table'=> env('DB_BUSINESS_CENTER_CROWD_TYPE_TABLE','feature_user_detail'),

                //人员宽表 主表
                'crowd-psn-wdth-table'=>env('DB_MEDICAL_CROWD_PSN_WDTH_TABLE','crowd_psn_wdth'),

                // 人群分类表 一般都是 user_group
                'crowd-group-table'=>env('DB_MEDICAL_CROWD_GROUP_TABLE','user_group'),

                // 患者关注表
                'crowd-follow-table' => env('DB_MEDICAL_CROWD_FOLLOW_TABLE', 'org_patient_follow'),

                // 患者标签表
                'crowd-patient-tag-table' => env('DB_MEDICAL_CROWD_PATIENT_TAG_TABLE', 'org_patient_tag'),

                'default' => [
                    'driver' => 'mysql',
                    'host' => env('DB_MEDICAL_PLATFORM_HOST', '127.0.0.1'),
                    'port' => env('DB_MEDICAL_PLATFORM_PORT', '3306'),
                    'database' => env('DB_MEDICAL_PLATFORM_DATABASE', 'forge'),
                    'username' => env('DB_MEDICAL_PLATFORM_USERNAME', 'forge'),
                    'password' => env('DB_MEDICAL_PLATFORM_PASSWORD', ''),
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci',
                    'prefix' => '',
                    'prefix_indexes' => true,
                    'strict' => true,
                    'engine' => null,
                    'options' => extension_loaded('pdo_mysql') ? array_filter([
                        PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
                        PDO::ATTR_TIMEOUT => env('DB_MEDICAL_PLATFORM_CONNECTION_TIMEOUT', 10),
                        PDO::ATTR_EMULATE_PREPARES => env('DB_MEDICAL_PLATFORM_PREPARES', false),
                    ]) : [],
                ],
            ]
    ],

    /**
     * Http模块
     */
    'http' => [
        'modules' => [
            'api' => [
                'prefix' => 'api',
                'middleware' => ['api', Middleware::AUTH_DISEASE],
            ],
            'low-code' => [
                'prefix' => 'api',
                'middleware' => ['api', Middleware::AUTH_DISEASE],
            ],
            'innerapi' => [
                'prefix' => 'innerapi',
//                'middleware' => [Middleware::AUTH_DISEASE],
            ]


        ],
    ],

    'dependencies' => [
        //患者列表的出参
         QuerySource::class=>'你的resource文件路径'
    ],

    // 是否启用数据权限(影响LowCodeQuery查询时的数据权限条件)
    'data-permission-enabled' => env('DATA_PERMISSION_ENABLED', true),

    // 是否排除死亡患者(宽表 t1.dth_flg = 0 条件)
    'died-patient-exclude-enabled' => env('LOW_CODE_DIED_PATIENT_EXCLUDE_ENABLED', false),

    //使用什么字段作为查询条件 默认 disease_code
    'low-code-set-use-table-field' => env('LOW_CODE_SET_USE_TABLE_FIELD','disease_code'),

    //区域权限条件符号默认or
    'region-permission-symbolic-condition'=>env('REGION_PERMISSION_SYMBOLIC_CONDITION','or'),

    //使用奢么数据权限 默认区域
    'use-data-permission'=>env('USE_DATA_PERMISSION','region'),

    //使用什么字段作为区域权限条件 默认 region_code
    'use-region-code'=> env('USE_REGION_CODE','4602'),

    // 是否从共享配置表(org_share_manage)获取共享的人群分类。关闭时仅查本机构的人群
    'crowd-group-from-share-org-enabled' => env('CROWD_GROUP_FROM_SHARE_ORG_ENABLED', false),

    // 指定可排序字段的数据类型，逗号分隔
    'sortable-columns-types' => env('BLC_SORTABLE_COLUMNS_TYPES', 'date,time,datetime'),

    //设置区域缓存时间
    'region-cache-ttl'=>env('REGION_CACHE_TTL',60),

    // 数据权限预设(对应 data_permission表)
    'preset-permission-data' => [
        'enabled' => env('BLC_PRESET_PERMISSION_DATA_ENABLED', false),

        'items' => [
            [
                'title' => '纳管机构',
                'code' => 'org',
                'symbol' => 'in',
                'permission_key' => 'manage_org_code',
            ],
            [
                'title' => '纳管机构#仅纳管字段',
                'code' => 'manage_org',
                'symbol' => 'multiple_field',
                'permission_key' => 'multiple_field',
            ],
            [
                'title' => '地区编码',
                'code' => 'region',
                'symbol' => 'multiple_field',
                'permission_key' => 'multiple_field',
            ],
            [
                'title' => '纳管机构#包含转入',
                'code' => 'org_transferred',
                'symbol' => 'multiple_field',
                'permission_key' => 'manage_org_code',
            ],
            [
                'title' => '地区编码#包含转入',
                'code' => 'region_transferred',
                'symbol' => 'multiple_field',
                'permission_key' => 'multiple_field',
            ],
        ]
    ],

    // API请求日志
    'api_access_log' => [
        // 日志记录驱动，database(api_access_logs)、file
        'driver' => env('API_ACCESS_LOG_DRIVER', 'file'),

        // 开启记录
        'enabled' => (bool) env('API_ACCESS_LOG_ENABLED', false),

        // 保留天数
        'days' => (int) env('API_ACCESS_LOG_DAYS', 30),
    ],

    // 优化相关
    'optimization' => [
        // 优化empi查询效率(控制EmpiFullFilterTools开启状态)
        'empi_full_search_enabled' => env('BLC_OPT_EMPI_FULL_SEARCH_ENABLED', false),

        // 启用资源中心解析行政区域层级，失败时使用本地解析
        'region_code_resolve_enabled' => env('BLC_OPT_REGION_CODE_RESOLVE_ENABLED', false),
    ],

    // 居民档案相关配置
    'resident-archive' => [
        // 监测指标是否可以从上游获取
        'metric-from-upstream-enabled' => env('BLC_RESIDENT_ARCHIVE_METRIC_FROM_UPSTREAM_ENABLED', true),
    ],

    // 居民监测指标配置
    'resident-metric' => [
        // 预警规则缓存
        'warning-rule-cache' => [
            // 是否启用缓存
            'enabled' => env('BLC_RESIDENT_METRIC_WARNING_RULE_CACHE_ENABLED', false),
            // 缓存有效期（秒），默认 30 分钟
            'ttl' => env('BLC_RESIDENT_METRIC_WARNING_RULE_CACHE_TTL', 1800),
        ],

        // 是否从资源中心 CDR 补充检验历史
        'cdr-source-enabled' => env('BLC_RESIDENT_METRIC_CDR_SOURCE_ENABLED', false),

        // 是否从资源中心 CDR 补充生命体征历史
        'cdr-vital-sign-source-enabled' => env('BLC_RESIDENT_METRIC_CDR_VITAL_SIGN_SOURCE_ENABLED', false),
    ],

    // 患者字段枚举&元信息配置
    'patient-column' => [
        'cache-enabled' => env('BLC_PATIENT_COLUMN_CACHE_ENABLED', false),
        'cache-ttl' => env('BLC_PATIENT_COLUMN_CACHE_TTL', 600),
    ],
];