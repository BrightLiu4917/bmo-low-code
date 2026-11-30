<?php

declare(strict_types = 1);

namespace BrightLiu\LowCode\Enums\Foundation;

use BrightLiu\LowCode\Enums\Traits\CacheProxy;

enum Cacheable: string
{
    use CacheProxy;

    /* --------------------------------------------------------------- */

    // 用户中心-token
    case USER_CENTER_TOKEN = 'uc:token';

    // 用户中心-org_code
    case USER_CENTER_ORG_CODE = 'uc:org_code';

    // 用户中心-数据权限
    case USER_CENTER_PERMISSIONS = 'uc:permissions';


    /* --------------------------------------------------------------- */

    /* --------------------------------------------------------------- */

    // API服务
    case API_SERVICE = 'as:common';

    /* --------------------------------------------------------------- */

    /* --------------------------------------------------------------- */

    // API服务
    case NORMAL_RECORD = 'n:record';

    /* --------------------------------------------------------------- */

    // 居民初始化
    case RESIDENTINIT = 'resident:init';

    /* --------------------------------------------------------------- */

    /* --------------------------------------------------------------- */

    // 资源:文件URL
    case RESOURCE_FILE_URL = 'r:file_url';

    /* --------------------------------------------------------------- */

    // 行政区域编码与层级映射
    case REGION_CODE_LEVEL_MAPPING = 'lc:region_code_level_mapping';

    /* --------------------------------------------------------------- */

    // 资源中心-机构信息（按机构编码）
    case ORG_INFO_BY_CODE = 'rc:org_info_by_code';

    /* --------------------------------------------------------------- */

    // 全科绑定慢病场景列表
    case CHRONIC_BIND_SCENE_LIST = 'lc:chronic_bind_scene_list';

    /* --------------------------------------------------------------- */

    // 低代码列表查询来源
    case LOW_CODE_LIST_QUERY_SCOPE = 'lc:list_query_scope';
}
