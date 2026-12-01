<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Services;

use Gupo\BetterLaravel\Exceptions\ServiceException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use BrightLiu\LowCode\Enums\Foundation\Logger;
use BrightLiu\LowCode\Traits\Context\WithContext;
use BrightLiu\LowCode\Traits\Context\WithAuthContext;

/**
 * @Class
 * @Description:
 * @created    : 2025-10-22 15:07:39
 * @modifier   : 2025-10-22 15:07:39
 */
final class BmpCheetahMedicalCrowdkitApiService extends LowCodeBaseService
{
    use WithContext, WithAuthContext;

    /**
     * 声明 base_uri
     */
    protected function baseUriVia(): string
    {
        return config('business.bmo-service.bmp_cheetah_medical_crowd_kit.uri', '');
    }

    /**
     * 获取专病的人员宽表
     */
    public function getPatientCrowdInfo(int $orgId = 0): ?array
    {
        $data = Http::asJson()
            ->retry(3)
            ->timeout(15)
            ->get($this->baseUriVia().'innerapi/get_patient_crowd_info',[
                'org_code' => $this->getOrgCode(),
                'sys_code' => $this->getSystemCode(),
                'disease_code' => $this->getDiseaseCode(),
                'scene_code' => $this->getSceneCode()
            ])

            ->json();
        return $data['data'] ?? [];
    }


    /**
     * 获取人群分类
     */
    public function getCrowds(int $selectType = 1, int $isEnabled = -1): array
    {
        $args = [
            // 仅传本机构，共享人群模型由中台按 org_share_manage 自行处理
            'org_codes' => [$this->getAffiliatedOrgCode()],
            'arc_code'=> $this->getArcCode(),
            'sys_code' => $this->getSystemCode(),
            'disease_code' => $this->getDiseaseCode(),
            'scene_code' => $this->getSceneCode(),
            'tenant_id' => $this->getTenantId(),
            'page_size' => 9999
        ];

        if ($isEnabled >= 0) {
            $args['status'] = $isEnabled;
        }

        if ($selectType != 0 && is_numeric($selectType)){
            $args['select_type'] = $selectType;
        }

        $data = Http::asJson()->post($this->baseUriVia() . 'innerapi/userGroup/page',$args)->json();

        Logger::BMP_GET_CROWD_TYPE->debug('获取人群分类', [
            'org_codes' => $args['org_codes'],
            'sys_code' => $this->getSystemCode(),
            'disease_code' => $this->getDiseaseCode(),
            'scene_code' => $this->getSceneCode(),
            'tenant_id' => $this->getTenantId(),
            'arc_code'=> $this->getArcCode(),
            'select_type' => $selectType,
            'uri'=>'innerapi/userGroup/page',
            'result'=>$data
        ]);

        if ($data['code'] != 200) {
            throw new ServiceException($data['message']);
        }
        return $data['data']['results'] ??[];
    }

    /**
     * 获取专病的人员宽表
     */
    public function getPatientCrowdColGroup(): ?array
    {
        $data =  Http::asJson()
                     ->retry(3)
                     ->timeout(15)
                     ->get($this->baseUriVia().'innerapi/get_patient_crowd_col_group',[
                         'org_code' => $this->getOrgCode(),
                         'sys_code' => $this->getSystemCode(),
                         'disease_code' => $this->getDiseaseCode(),
                         'scene_code' => $this->getSceneCode()
                     ])

                     ->json();
        return $data['data'] ?? [];
    }

    /**
     * 创建患者
     */
    public function createPatients(array $patients, int|string $source = 1, int|string $manageOrgCode = ''): void
    {
        if (empty($patients)) {
            return;
        }

        // 标识来源
        if (!empty($source)) {
            $patients = array_map(
                function ($item) use ($source, $manageOrgCode) {
                    if (!isset($item['patient_source'])) {
                        $item['patient_source'] = $source;

                        if (!isset($item['spcl_crt_rcd_tm'])) {
                            $item['spcl_crt_rcd_tm'] = now()->toDateTimeString();
                        }
                    }

                    if (!isset($item['ehr_health_rcd_rcd_mng_org_cd'])) {
                        $item['ehr_health_rcd_rcd_mng_org_cd'] = $manageOrgCode;
                    }

                    return $item;
                },
                $patients
            );
        }

        $data = [
            'personal_batch_list' => array_map(
                fn ($attributes) => [
                    'col_values' => array_values(Arr::map(
                        array_filter($attributes, fn ($value) => $value !== null),
                        fn ($value, $key) => ['col_name' => $key, 'col_value' => $value]
                    )),
                ],
                $patients
            ),
            'data_source' => 1,
            'org_code' => $this->getOrgCode(),
            'sys_code' => $this->getSystemCode(),
            'disease_code' => $this->getDiseaseCode(),
            'scene_code' => $this->getSceneCode()
        ];

        Logger::RESIDENT_SERVICE->debug('创建患者', [
            'uri' => 'innerapi/personal-crowd/create',
            'data' => $data,
        ]);

        Http::asJson()
            ->retry(3)
            ->timeout(15)
            ->post(
                $this->baseUriVia() . 'innerapi/personal-crowd/create',
                $data
            )
            ->json();
    }

    /**
     * @param string $empi
     * @param array  $attributes
     * @param string $updatedAt
     *
     * @return void
     * @throws \Illuminate\Http\Client\RequestException
     */
    public function updatePatientInfo(string $empi, array $attributes, string $updatedAt = '', ?int $dataSource = null): void
    {
        if (empty($attributes)) {
            return;
        }

        $updatedAt = $updatedAt ?: now()->toDateTimeString();

        $data = [
            'empi' => $empi,
            'col_values' => array_values(Arr::map(
                array_filter($attributes, fn ($value) => $value !== null),
                fn ($value, $key) => ['col_name' => $key, 'col_value' => $value, 'fill_date' => $updatedAt]
            )),
            'data_source' => $dataSource ?? 1,
            'org_code' => $this->getOrgCode(),
            'sys_code' => $this->getSystemCode(),
            'disease_code' => $this->getDiseaseCode(),
            'scene_code' => $this->getSceneCode()
        ];

        Logger::RESIDENT_SERVICE->info('更新患者', [
            'uri' => 'innerapi/personal-crowd/update',
            'data' => $data,
        ]);

        Http::asJson()
            ->retry(3)
            ->timeout(15)
            ->post($this->baseUriVia().'innerapi/personal-archive/create', $data)

            ->json();
    }

    /**
     * 获取居民可选指标项
     */
    public function getMetricOptional(): array
    {
        $data = Http::asJson()
                   ->retry(3)
                   ->timeout(15)
                   ->get($this->baseUriVia().'innerapi/personal-archive/field',[
                       'org_code' => $this->getOrgCode(),
                       'sys_code' => $this->getSystemCode(),
                       'disease_code' => $this->getDiseaseCode(),
                       'scene_code' => $this->getSceneCode()
                   ])

                   ->json();
        return $data['data'] ?? [];
    }

    /**
     * 机构体征指标列表，返回顺序即展示顺序
     */
    public function getVitalSignsList(): array
    {
        try {
            $data = Http::asJson()
                ->retry(3)
                ->timeout(15)
                ->get($this->baseUriVia().'innerapi/org-col/vital-signs/list', [
                    'org_code' => $this->getOrgCode(),
                    'sys_code' => $this->getSystemCode(),
                    'disease_code' => $this->getDiseaseCode(),
                    'scene_code' => $this->getSceneCode(),
                ])
                ->json();

            if (!is_array($data) || ($data['code'] ?? null) != 200) {
                Logger::BMP_CHEETAH_MEDICAL_CROWDKIT_ERROR->error('获取机构体征指标列表失败', [
                    'uri' => 'innerapi/org-col/vital-signs/list',
                    'org_code' => $this->getOrgCode(),
                    'sys_code' => $this->getSystemCode(),
                    'disease_code' => $this->getDiseaseCode(),
                    'scene_code' => $this->getSceneCode(),
                    'response' => $data,
                ]);

                return [];
            }

            return is_array($data['data'] ?? null) ? $data['data'] : [];
        } catch (\Throwable $e) {
            Logger::BMP_CHEETAH_MEDICAL_CROWDKIT_ERROR->error('获取机构体征指标列表失败', [
                'uri' => 'innerapi/org-col/vital-signs/list',
                'org_code' => $this->getOrgCode(),
                'sys_code' => $this->getSystemCode(),
                'disease_code' => $this->getDiseaseCode(),
                'scene_code' => $this->getSceneCode(),
                'message' => $e->getMessage(),
            ]);

            return [];
        }
    }


    /**
     * @param  string  $idCrdNo
     *
     * @return array
     */
    /**
     * 档案数据
     * @param  string  $idCardNo
     *
     * @return array
     */
    public function getResidentArchiveData(
        string $idCardNo = ''): array
    {
        try {
            $args = [
                'id_crd_no' => $idCardNo,
                'disease_code' => $this->getDiseaseCode(),
                'sys_code' => $this->getSystemCode(),
                'org_code' => $this->getOrgCode(),
                'scene_code'=>$this->getSceneCode()
            ];

            $data = Http::asJson()
                ->baseUrl($this->baseUriVia())
                ->retry(3)
                ->timeout(30)
                ->post('/innerapi/get_document_byidcrdno',$args)
                ->json();

            Logger::BMP_GET_RESIDENT_ARCHIVE_DETAIL->debug('获取患者档案信息', [
                'id_crd_no' => $idCardNo,
                'response'  => $data,
                'uri'       => $this->baseUriVia().
                    '/innerapi/get_document_byidcrdno',
            ]);

            if (!empty($data['data'])){
                return [$data['data']['colvalue'] ?? [],'',''];
            }
            return [null,null,$data['message']];
        }catch (\Exception $exception){
            Logger::BMP_GET_RESIDENT_ARCHIVE_DETAIL->error('获取患者档案信息异常', [
                'id_crd_no' => $idCardNo  ?? '',
                'response'  => $data ?? [],
                'uri'       => $this->baseUriVia().
                    '/innerapi/get_document_byidcrdno',
                'message' => $exception->getMessage(),
                'trace'   => $exception->getTraceAsString(),
                'file'    => $exception->getFile(),
                'line'    => $exception->getLine(),
            ]);
            return [null,null,$exception->getMessage()];
        }
    }




    public function createPatient(string $idCardNo = '',array $args):array
    {
        try {
            //验证患者是否存在
            if (empty($args)) {
                return [null,null,'参数错误'];
            }
            //            if (!empty(ResidentService::instance()->getInfoByCardNo(idCardNo:$idCardNo,columns: ['empi']))){
            //                return [null,null,'患者存在: '.$idCardNo];
            //            }

            $args['user_id'] = md5($idCardNo);
            $args['id_crd_no'] = $idCardNo;
            $filteredArgs = array_filter($args, fn ($value) => $value !== null);
            $data =  Http::asJson()->timeout(3)
                ->post($this->baseUriVia() .'innerapi/personal-crowd/create',[
                    'personal_batch_list' => [
                        ['col_values' => BmpBaseLineService::instance()->formatColumnValues($filteredArgs)],
                    ],
                    'data_source'  => 1,
                    'org_code'     => $this->getOrgCode(),
                    'sys_code'     => $this->getSystemCode(),
                    'disease_code' => $this->getDiseaseCode(),
                    'scene_code'   => $this->getSceneCode()
                ])->json();

            Logger::BMP_CHEETAH_MEDICAL_DEBUG->debug(
                '创建患者-debug',
                [
                    'uri' => $this->baseUriVia().
                        'innerapi/personal-crowd/create',
                    'respose'=>$data,
                    'personal_batch_list' => [
                        [
                            'col_values' => BmpBaseLineService::instance()
                                ->formatColumnValues($args),
                        ],
                    ],
                    'data_source' => 1,
                    'org_code' => $this->getOrgCode(),
                    'sys_code' => $this->getSystemCode(),
                    'disease_code' => $this->getDiseaseCode(),
                    'scene_code' => $this->getSceneCode(),
                ]
            );

            if ($data['code'] != 200){
                return [null,null,$data['message']];
            }
            $result = $data['data'] ?? [];
        }catch (\Throwable $throwable){
            return [null,null,$throwable->getMessage()];
        }
        return [$result,'',''];
    }

    /**
     * 获取健康档案字段映射配置
     */
    public function getPersonalArchiveConfig()
    {
        return Http::asJson()
            ->baseUrl($this->baseUriVia())
            ->timeout(5)
            ->post('/innerapi/personal-archive-config/list')
            ->json();
    }

    /**
     * 批量获取字段枚举映射
     *
     * @param array $fieldKeys 字段 key 列表
     * @return array ['gdr_cd' => ['1'=>'男','2'=>'女'], ...]
     */
    public function getPatientFieldEnumList(array $fieldKeys): array
    {
        if (empty($fieldKeys)) {
            return [];
        }

        try {
            $data = Http::asJson()
                ->baseUrl($this->baseUriVia())
                ->retry(3)
                ->timeout(15)
                ->post('/innerapi/patient-field-enum/list-by-field-keys', $fieldKeys)
                ->json();

            return $data['data'] ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 批量获取字段元信息
     *
     * @param array $fieldKeys 字段 key 列表
     * @return array ['gdr_cd' => ['data_type'=>'INT',...], ...]
     */
    public function getPatientFieldMetaList(array $fieldKeys): array
    {
        if (empty($fieldKeys)) {
            return [];
        }

        try {
            $data = Http::asJson()
                ->baseUrl($this->baseUriVia())
                ->retry(3)
                ->timeout(15)
                ->post('/innerapi/patient-field-meta/list-by-field-keys', $fieldKeys)
                ->json();

            return $data['data'] ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
