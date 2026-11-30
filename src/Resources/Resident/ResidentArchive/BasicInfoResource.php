<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Resources\Resident\ResidentArchive;

use BrightLiu\LowCode\Services\DtCapybaraServiceRcApiService;
use BrightLiu\LowCode\Tools\BetterArr;
use BrightLiu\LowCode\Tools\Human;
use BrightLiu\LowCode\Tools\Mask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class BasicInfoResource extends JsonResource
{
    /**
     * @param Request $request
     */
    public function toArray($request)
    {
        $info = (array) ($this['info'] ?? []);

        [$manageStatus, $manageStatusDefinition] = $this->resolveBusinessStatus($info);

        $outGroupStatus = intval($this['out_group_info']['status'] ?? 0);

        // 已出组或已死亡则归档
        $isArchived = 1 == $outGroupStatus || ($info['dth_flg'] ?? 0) == 1;

        return [
            // TODO：敏感信息，后期需要国密处理
            // 原始身份证号
            'real_id_crd_no' => $info['id_crd_no'] ?? '',

            // 基本信息
            'id_crd_no' => Mask::idcard($info['id_crd_no'] ?? ''),
            'rsdnt_nm' => $info['rsdnt_nm'] ?? '',
            'empi' => $info['empi'] ?? '',
            'gdr_cd' => $info['gdr_cd'] ?? 0,
            'gdr_cd_nm' => match (intval($info['gdr_cd'] ?? 0)) {
                1 => '男',
                2 => '女',
                default => ''
            },
            'bth_dt' => transform($info['bth_dt'] ?? '', fn ($value) => Carbon::make($value)->format('Y-m-d')),
            'age' => max(!empty($info['age']) ? $info['age'] : Human::getIdcardAge($info['id_crd_no'] ?? ''), 1),
            'slf_tel_no' => Mask::phone($info['slf_tel_no'] ?? ''),
            'original_slf_tel_no' => $info['slf_tel_no'] ?? '',

            // 基本体征信息
            'height' => BetterArr::get($info, ['height_arr_height', 'height']),
            'weight' => BetterArr::get($info, ['weight_arr_weight', 'weight']),
            'bmi' => BetterArr::get($info, ['bmi_arr_bmi', 'bmi']),

            // 管理状态
            'is_testing' => $info['is_testing'] ?? 0,
            'biz_mng_flg' => $manageStatus,
            'biz_mng_flg_nm' => $manageStatusDefinition,
            'is_following' => !empty($this['following']) ? 1 : 0,

            // 保留原始的业务管理状态
            '_biz_mng_flg' => $info['biz_mng_flg'] ?? 0,
            '_manage_status' => $info['manage_status'] ?? 0,

            // 纳管机构
            'manage_org_code' => $info['manage_org_code'] ?? '',
            'manage_org_name' => $this->resolveManageOrgName($info),

            // 人群分类
            'crowds' => collect($this['crowd_info'] ?? [])
                ->map(fn ($crowd) => ['id' => $crowd->group_id ?? '', 'name' => $crowd->group_name ?? ''])
                ->filter(fn ($crowd) => !empty($crowd['name']))
                ->values()
                ->toArray(),

            // 出组状态
            'out_group_status' => $outGroupStatus,

            // 知情同意书签署状态
            'infmd_agr_rcd_stts' => $info['infmd_agr_rcd_stts'] ?? 0,

            // 是否归档
            'is_archived' => $isArchived ? 1 : 0,
        ];
    }

    /**
     * 解析纳管机构名称
     *
     * 机构编码取自场景表，名称以资源中心为准；资源中心取不到时回退场景表中的名称
     */
    protected function resolveManageOrgName(array $info): string
    {
        $orgCode = (string) ($info['manage_org_code'] ?? '');

        if ($orgCode !== '') {
            try {
                $orgName = (string) (DtCapybaraServiceRcApiService::make()->getOrgByCode($orgCode)['org_name'] ?? '');

                if ($orgName !== '') {
                    return $orgName;
                }
            } catch (\Throwable $e) {
                // 资源中心异常时使用场景表中的机构名称
            }
        }

        return (string) ($info['manage_org_name'] ?? '');
    }

    /**
     * 业务状态映射
     */
    protected function businessStatusMapping(): array
    {
        return [
            0 => [0, '待纳管'],
            1 => [1, '已纳管'],
            2 => [2, '评估中'],
            3 => [3, '目标制定中'],
            4 => [4, '方案制定中'],
            5 => [5, '管理中'],
            6 => [6, '疗程结束'],
            9 => [9, '方案终止'],
        ];
    }

    /**
     * 解析业务状态
     */
    protected function resolveBusinessStatus(array $attributes): array
    {
        $status = $attributes['manage_status'] ?? 0;

        return $this->businessStatusMapping()[$status] ?? [0, ''];
    }
}
