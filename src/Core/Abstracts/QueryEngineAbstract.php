<?php

namespace BrightLiu\LowCode\Core\Abstracts;

use Illuminate\Support\Arr;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use BrightLiu\LowCode\Core\Grammars\StraightJoinMySqlGrammar;
use BrightLiu\LowCode\Enums\HeaderEnum;
use BrightLiu\LowCode\Enums\Foundation\Logger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Query\Builder;
use BrightLiu\LowCode\Core\DbConnectionManager;
use Illuminate\Support\Facades\DB;
use Gupo\BetterLaravel\Exceptions\ServiceException;
use BrightLiu\LowCode\Core\Traits\DynamicWhereTrait;
use BrightLiu\LowCode\Exceptions\QueryEngineException;
use BrightLiu\LowCode\Traits\Context\WithDiseaseContext;
use Illuminate\Contracts\Pagination\Paginator;
use BrightLiu\LowCode\Core\Contracts\QueryEngineContract;
use BrightLiu\LowCode\Core\Traits\DynamicMultiOrderTrait;
use BrightLiu\LowCode\Core\Traits\InstancePropertiesTrait;
use BrightLiu\LowCode\Services\LowCode\DatabaseSourceService;

/**
 * 查询引擎抽象类
 *
 * 该类提供了查询引擎的基本功能，包括缓存设置、数据库连接管理、查询构建和执行等。
 */
abstract class QueryEngineAbstract implements QueryEngineContract
{
    use
        DynamicWhereTrait,
        WithDiseaseContext,
        DynamicMultiOrderTrait,
        InstancePropertiesTrait;

    // 查询构建器
    protected ?Builder $queryBuilder = null;
    //设置缓存时间
    protected int $cacheTtl = 0;
    //缓存key
    protected ?string $cacheKey = null;
    //唯一编码
    protected ?string $code = '';
    //是否打印SQL
    protected ?bool $printSql = false;

    // 连接和表配置
    public string $database = '';
    public string $table = '';
    public string $databaseTable = '';

    public array $joins  = [];

    // JOIN 类型常量
    const JOIN_INNER = 'inner';
    const JOIN_LEFT = 'left';
    const JOIN_RIGHT = 'right';
    const JOIN_CROSS = 'cross';
    const JOIN_STRAIGHT = StraightJoinMySqlGrammar::JOIN_TYPE;

    /**
     * 自动连接数据库（双模式支持）
     *
     * @param string|null $diseaseCode
     *
     * @return $this
     * @throws ServiceException
     */
    public function autoClient(?string $diseaseCode = null, ?string $sceneCode = null): self
    {

        try {
            // 模式1：显式传参优先（定时任务）
            if ($diseaseCode !== null) {
                $this->initWithDiseaseCode($diseaseCode, $sceneCode);
                return $this;
            }

            $configField = config('low-code.low-code-set-use-table-field', 'scene_code');
            $isSceneCode = $configField === 'scene_code';

            $contextCode = $isSceneCode
                ? ($this->getSceneCode() ?: request()?->header(HeaderEnum::SCENE_CODE))
                : ($this->getDiseaseCode() ?: request()?->header(HeaderEnum::DISEASE_CODE));

            // 模式2：自动上下文（常规请求）
            if (!empty($contextCode)) {
                // 尝试从上下文获取疾病编码
                $this->initWithDiseaseCode($contextCode, $sceneCode);
            }

        } catch (ServiceException $e) {

        }
        return $this;
    }

    /**
     * 使用疾病编码初始化
     */
    private function initWithDiseaseCode(string $diseaseCode, ?string $sceneCode = null): void
    {
        try {
            $sourceCode = DatabaseSourceService::instance()
                ->getDataByDiseaseCode($diseaseCode, $sceneCode);
            $this->clientConnByCode($sourceCode);
            $this->useTable();
            $this->fillableFields();
        } catch (\Exception $e) {
            throw new ServiceException("初始化失败: ".$e->getMessage());
        }
    }

    /**
     * 根据客户端编码设置数据库连接
     *
     * @param string|null $code 客户端编码
     *
     * @return self
     * @throws ServiceException 如果编码为空
     */
    public function clientConnByCode(?string $code = null): self
    {
        if (empty($code)) {
            throw new ServiceException('客户端入参 “编码” 不能为空');
        }
        // 设置客户端编码
        $this->code = $code;

        //  获取数据库连接
        $this->connection = DbConnectionManager::getInstance()->getConnection(
            $code
        );
        //  获取数据库表
        $config         = $this->connection->getConfig();
        $this->database = data_get($config, 'database', '');
        $this->table    = data_get($config, 'table', '');
        return $this;
    }

    /**
     * @param bool $printSql
     *
     * @return $this
     */
    public function printSql(bool $printSql = true): self
    {
        $this->printSql = $printSql;
        return $this;
    }
    public function innerJoinSub(
        $query,
        string $as,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->joinSub($query, $as, $first, $operator, $second, self::JOIN_INNER);
    }

    /**
     * @return void
     * @throws QueryEngineException
     */
    protected function confirmQueryBuilderInit(): void
    {
        if (!$this->queryBuilder) {
            if (!$this->table || !$this->database) {
                throw new QueryEngineException('请先指定数据库和表名');
            }
            $this->databaseTable = $this->database.'.'.$this->table;
            $this->queryBuilder  = $this->connection->table(
                $this->databaseTable
            );
            $this->reapplyJoins();
        }
    }

    /**
     * 设置查询使用的数据库表
     *
     * @param string $table    表名
     * @param string $database 数据库名
     *
     * @return self
     */
    public function useTable(string $table = '', string $database = ''): self
    {
        $this->table         = $table ?: $this->table;
        $this->database      = $database ?: $this->database;
        $this->databaseTable = $this->database.'.'.$this->table;
        $this->queryBuilder  = $this->connection->table($this->databaseTable);
        $this->reapplyJoins();
        return $this;
    }


    /**
     *
     *  生成缓存键
     *
     *  根据当前查询的SQL语句和绑定参数生成唯一的缓存键。
     *
     * @param string $randomKey
     *
     * @return string
     * @return string
     */
    protected function generateCacheKey(string $randomKey = ''): string
    {
        $sql      = $this->queryBuilder->toSql();
        $bindings = json_encode($this->queryBuilder->getBindings());
        return md5($sql.$bindings.$randomKey);
    }

    /**
     * 执行查询并处理缓存
     *
     * @param callable $callback 查询回调函数
     * @param array    $columns  查询的列
     * @param bool     $useCache 是否使用缓存
     *
     * @return mixed 查询结果
     */
    protected function executeQuery(
        callable $callback, array $columns = ['*'],
        bool $useCache = true, string $randomKey = '',
    ) {
        try {
            if ($this->printSql || request()?->input('print_sql')) {
                //打印SQL语句
                $this->queryBuilder->dd();
            }
            //二次验证是否 初始化
            $this->confirmQueryBuilderInit();
            if ($useCache && $this->cacheTtl > 0) {
                $key = $this->cacheKey ?? $this->generateCacheKey($randomKey);
                return Cache::remember(
                    $key, $this->cacheTtl, fn () => $callback($columns)
                );
            }
            return $callback($columns);
        } catch (QueryEngineException $e) {
        }
    }


    /**
     * 获取所有查询结果
     *
     * @param array $columns  查询的列
     * @param bool  $useCache 是否使用缓存
     *
     * @return mixed 查询结果
     */
    public function getAllResult(array $columns = ['*'], bool $useCache = true)
    {
        return $this->executeQuery(
            fn ($columns) => $this->queryBuilder->get($columns), $columns,
            $useCache, $this->randomKey(column: $columns, method: __FUNCTION__)
        );
    }

    public function dumpSql()
    {
        return $this->queryBuilder->dd();
    }

    /**
     * 获取单条查询结果
     *
     * @param array $columns  查询的列
     * @param bool  $useCache 是否使用缓存
     *
     * @return mixed 查询结果
     */
    public function getOnceResult(array $columns = ['*'], bool $useCache = true,
    ): mixed {
        return $this->executeQuery(
            fn ($columns) => $this->queryBuilder->first($columns), $columns,
            $useCache, $this->randomKey(column: $columns, method: __FUNCTION__)
        );
    }

    /**
     * 获取查询结果的数量
     *
     * @param bool $useCache 是否使用缓存
     *
     * @return int|string 查询结果的数量
     */
    public function getCountResult(bool $useCache = true): int|string
    {
        return (int)$this->executeQuery(fn () => $this->queryBuilder->count(),
            [], $useCache, $this->randomKey(method: __FUNCTION__));
    }

    /**
     * 获取分页查询结果
     *
     * @param bool $isSimplePaginate 是否使用简单分页
     * @param array $columns 查询列
     * @param bool $forceAppender 是否强制使用完整的Appender
     * @param array $customAppenders 自定义追加器列表
     *
     * @return Paginator 分页结果
     * @throws QueryEngineException 如果分页查询异常
     */
    public function getPaginateResult(bool $isSimplePaginate = false, array $columns = [], bool $forceAppender = false, array $customAppenders = []): Paginator
    {
        try {
            if ($this->printSql || request()?->input('print_sql')) {
                //打印SQL语句
                $this->queryBuilder->dd();
            }

            if (!empty($columns)) {
                $this->queryBuilder->select($columns);
            }

            if ($isSimplePaginate) {
                return $this->queryBuilder->customSimplePaginate(true);
            }
            return $this->queryBuilder->customPaginate(true);
        } catch (\Throwable $e) {
            Log::error('分页查询异常：'.$e->getMessage(), ['exception' => $e]);
            throw new QueryEngineException('分页查询异常');
        }
    }

    /**
     * 获取单个字段的值
     *
     * @param string $column   字段名
     * @param bool   $useCache 是否使用缓存
     *
     * @return mixed 字段值
     * @throws QueryEngineException 如果查询单个字段异常
     */
    public function getValueResult(string $column = 'id', bool $useCache = true,
    ): mixed {
        try {
            return $this->executeQuery(
                fn () => $this->queryBuilder->value($column), [], $useCache,
                $this->randomKey(column: $column, method: __FUNCTION__)
            );
        } catch (\Throwable $e) {
            Logger::LOW_CODE_LIST->error('查询单个字段异常：'.$e->getMessage(), ['exception' => $e]);
            throw new QueryEngineException('查询单个字段异常');
        }
    }

    /**
     * 随机键
     *
     * @param        $column
     * @param string $method
     *
     * @return string
     */
    protected function randomKey($column = '', string $method = ''): string
    {
        if (!empty($column) && is_array($column)) {
            $column = json_encode($column);
        }

        return md5($column.$method);
    }

    /**
     * 获取单个字段的集合
     *
     * @param string $column   字段名
     * @param bool   $useCache 是否使用缓存
     *
     * @return mixed 字段集合
     * @throws QueryEngineException 如果查询单个集合异常
     */
    public function getPluckResult(string $column = 'id', bool $useCache = true,
    ): mixed {
        try {
            return $this->executeQuery(
                fn () => $this->queryBuilder->pluck($column), [], $useCache,
                $this->randomKey(column: $column, method: __FUNCTION__)
            );
        } catch (\Throwable $e) {
            Logger::LOW_CODE_LIST->error('查询单个集合异常：'.$e->getMessage(), ['exception' => $e]
            );
            throw new QueryEngineException('查询单个集合异常');
        }
    }

    public function fromSub($query, $as): self
    {
        $this->confirmQueryBuilderInit();
        $this->queryBuilder = $this->queryBuilder->fromSub($query->getQueryBuilder(), $as);
        return $this;
    }
    /**
     * 添加原生SQL条件
     *
     * @param string $sql      SQL语句
     * @param array  $bindings 绑定参数
     * @param string $boolean  逻辑运算符（and/or）
     *
     * @return self
     */
    public function whereRaw(
        string $sql, array $bindings = [],
        string $boolean = 'and',
    ): self {
        $this->queryBuilder = $this->queryBuilder->whereRaw(
            $sql, $bindings, $boolean
        );
        return $this;
    }

    /**
     * 添加子查询条件
     *
     * @param \Closure $callback 子查询回调
     * @param string   $boolean  逻辑运算符（and/or）
     * @param bool     $not      是否取反
     *
     * @return self
     */
    public function whereSub(
        \Closure $callback, string $boolean = 'and',
        bool $not = false,
    ): self {
        $this->queryBuilder = $not ? $this->queryBuilder->whereNotExists(
            $callback, $boolean
        ) : $this->queryBuilder->whereExists($callback, $boolean);
        return $this;
    }

    /**
     * 设置查询的列
     *
     * @param array $columns 查询的列
     *
     * @return self
     */
    public function select(array $columns = ['*']): self
    {
        $this->queryBuilder = $this->queryBuilder->select($columns);
        return $this;
    }

    /**
     * @param array $values
     *
     * @return $this
     */
    public function groupBy(array $values = []): self
    {
        $this->queryBuilder = $this->queryBuilder->groupBy($values);
        return $this;
    }

    /**
     * 原生查询
     *
     * @param string $rawSql
     * @param array  $bindings
     *
     * @return array
     * @throws QueryEngineException
     */
    public function rawQuery(string $rawSql, array $bindings = []): array
    {
        try {
            // 使用当前动态连接执行 SQL 查询
            return $this->connection->select(
                query: $rawSql, bindings: $bindings
            );
        } catch (\Throwable $e) {
            throw new QueryEngineException('执行原生SQL查询异常');
        }
    }


    /**
     * @param string $rawSql
     * @param array  $bindings
     * @param bool   $useCache
     * @param string $randomKey
     *
     * @return mixed
     */
    public function getRawResult(
        string $rawSql, array $bindings = [],
        bool $useCache = true, string $randomKey = '',
    ): mixed {
        return $this->executeQuery(
            fn () => $this->connection->select($rawSql, $bindings), [],
            // 原生查询不需要传列
            $useCache, $randomKey ?: md5($rawSql.json_encode($bindings))
        );
    }

    /*
     *
     */
    public function fillableFields(): static
    {
        if (empty($this->database) || empty($this->table)) {
            throw new \InvalidArgumentException("缺少 database 或 table 属性");
        }
        try {
            $cacheKey       = "fillable_fields:{$this->database}:{$this->table}";
            $this->fillable = Cache::remember($cacheKey, 86400, function() {
                return $this->connection->table('INFORMATION_SCHEMA.COLUMNS')
                    ->where(
                        [
                            'TABLE_SCHEMA' => $this->database,
                            'TABLE_NAME'   => $this->table,
                        ]
                    )->pluck('COLUMN_NAME')->toArray();
            });
        } catch (\Throwable $e) {
            Logger::WIDTH_TABLE_DATA_RESIDENT->error(
                '获取 fillable 字段失败',
                [
                    'database' => $this->database, 'table' => $this->table,
                    'error'    => $e->getMessage(),
                ]
            );
            $this->fillable = []; // 防止后续使用时报错
        }

        return $this;
    }

    /**
     * @param array|null  $args
     * @param string|null $uniqueKey
     *
     * @return int
     */
    public function upsert(?array $args = null, ?string $uniqueKey = null)
    {
        try {
            $fillabes    = $this->filterFillableFields($args, $this->fillable);
            $columnsKeys = count($args) !== count($args, COUNT_RECURSIVE)
                ? array_keys(Arr::first($fillabes)) : array_keys($fillabes);
            return $this->queryBuilder->upsert(
                [$fillabes], $uniqueKey, $columnsKeys
            );
        } catch (\Exception $e) {
            Logger::WIDTH_TABLE_DATA_RESIDENT->error(
                '宽表写入失败'.$e->getMessage(),
            );
        }
    }

    /**
     * 追加字段
     *
     * @param            $array
     * @param array|null $fillableFields
     *
     * @return array
     */
    protected function appendDefaultData(
        $array = [],
        ?array $fillableFields = [],
    ): array {
        $nowTime = now()->format('Y-m-d H:i:s');
        $array   = Arr::only($array, $fillableFields);
        $array   = array_filter($array, function($value) {
            return $value !== '';
        }, ARRAY_FILTER_USE_BOTH);

        if (isset($array['id_crd_no'])) {
            $array['user_id'] = md5($array['id_crd_no']);
            $array['crt_tm']  = $nowTime;
        }
        return $array;
    }

    /**
     * @param array|null $attributes
     * @param array|null $fillable
     *
     * @return array
     */
    protected function filterFillableFields(
        ?array $attributes = [],
        ?array $fillable = [],
    ): array {
        // 检查属性数组是否为二维数组
        $isTwoDimensional = count($attributes) !== count(
                $attributes, COUNT_RECURSIVE
            );

        if ($isTwoDimensional) {
            //如果每个子数组是二维数组，则对其进行处理
            foreach ($attributes as $key => $array) {
                $attributes[$key] = $this->appendDefaultData($array, $fillable);
            }
        } else {
            //如果是一维数组，则正常处理
            $attributes = $this->appendDefaultData($attributes, $fillable);
        }
        return $attributes;
    }

    public function insertData(?array $args = [])
    {
        try {
            $fillabes = $this->filterFillableFields($args, $this->fillable);
            return $this->queryBuilder->insert($fillabes);
        } catch (\Exception $e) {
            Logger::WIDTH_TABLE_DATA_RESIDENT->error(
                '宽表写入失败'.$e->getMessage(),
            );
        }
    }


    /**
     * @param array|null $args
     *
     * @return int
     */
    public function update(?array $args = [])
    {
        try {
            $fillabes = $this->filterFillableFields($args, $this->fillable);
            //销毁唯一主键不做更新条件 宽表会报错
            unset($fillabes['user_id'], $fillabes['id_crd_no']);
            unset($args['user_id'], $args['id_crd_no']);
            return $this->queryBuilder->update($fillabes);
        } catch (\Exception $e) {
            Logger::WIDTH_TABLE_DATA_RESIDENT->error(
                '宽表更新失败'.$e->getMessage(),
            );
        }
    }

    /**
     * @param int         $ttl
     * @param string|null $cacheKey
     *
     * @return $this
     */
    public function setCache(int $ttl, ?string $cacheKey = null): self
    {
        $this->cacheTtl = max(0, $ttl);
        $this->cacheKey = $cacheKey;
        return $this;
    }

    public function rawTable(string $table)
    {
        $query = clone $this;

        $query->setQueryBuilder(
            $query->getConnection()->table(DB::raw($table))
        );

        return $query;
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    public function setQueryBuilder(Builder $queryBuilder)
    {
        $this->queryBuilder = $queryBuilder;
    }

    public function getQueryBuilder(): Builder
    {
        return $this->queryBuilder;
    }


    /**
     * 添加 JOIN 关系
     *
     * @param string $table     要连接的表
     * @param string $first     第一个连接条件字段
     * @param string $operator  操作符
     * @param string $second    第二个连接条件字段
     * @param string $type      JOIN 类型 (inner, left, right, cross)
     *
     * @return self
     */
    public function join(
        $table,
        string $first,
        string $operator = '=',
        string $second = null,
        string $type = self::JOIN_INNER
    ): self {
        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'first' => $first,
            'operator' => $operator,
            'second' => $second ?: $first
        ];

        // 如果查询构建器已初始化，立即应用 JOIN
        if ($this->queryBuilder) {

            if ($type == self::JOIN_STRAIGHT) {
                $this->applyStraightJoin($this->queryBuilder, $table, $first, $operator, $second);

                return $this;
            }

            if ($type == 'inner'){
                $method = 'Join';
            }else{
                $method = $type . 'Join';
            }


            if (method_exists($this->queryBuilder, $method)) {
                $this->queryBuilder->{$method}($table, $first, $operator, $second);
            }
        }

        return $this;
    }

    /**
     * 添加 LEFT JOIN 关系
     *
     * @param string $table     要连接的表
     * @param string $first     第一个连接条件字段
     * @param string $operator  操作符
     * @param string $second    第二个连接条件字段
     *
     * @return self
     */
    public function leftJoin(
        string $table,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->join($table, $first, $operator, $second, self::JOIN_LEFT);
    }

    /**
     * 添加 RIGHT JOIN 关系
     *
     * @param string $table     要连接的表
     * @param string $first     第一个连接条件字段
     * @param string $operator  操作符
     * @param string $second    第二个连接条件字段
     *
     * @return self
     */
    public function rightJoin(
        string $table,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->join($table, $first, $operator, $second, self::JOIN_RIGHT);
    }

    /**
     * 添加 CROSS JOIN 关系
     *
     * @param string $table     要连接的表
     *
     * @return self
     */
    public function crossJoin(string $table): self
    {
        return $this->join($table, '', '', '', self::JOIN_CROSS);
    }

    /**
     * 添加 JOIN 关系（使用闭包）
     *
     * @param string $table     要连接的表
     * @param \Closure $closure JOIN 条件闭包
     * @param string $type      JOIN 类型 (inner, left, right)
     *
     * @return self
     */
    public function joinWhere(
        string $table,
        \Closure $closure,
        string $type = self::JOIN_INNER
    ): self {
        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'closure' => $closure
        ];

        // 如果查询构建器已初始化，立即应用 JOIN
        if ($this->queryBuilder) {
            $method = $type . 'Join';

            if (method_exists($this->queryBuilder, $method)) {
                $this->queryBuilder->{$method}($table, $closure);
            }
        }

        return $this;
    }

    /**
     * 添加 LEFT JOIN 关系（使用闭包）
     *
     * @param string $table     要连接的表
     * @param \Closure $closure JOIN 条件闭包
     *
     * @return self
     */
    public function leftJoinWhere(string $table, \Closure $closure): self
    {
        return $this->joinWhere($table, $closure, self::JOIN_LEFT);
    }

    /**
     * 添加 RIGHT JOIN 关系（使用闭包）
     *
     * @param string $table     要连接的表
     * @param \Closure $closure JOIN 条件闭包
     *
     * @return self
     */
    public function rightJoinWhere(string $table, \Closure $closure): self
    {
        return $this->joinWhere($table, $closure, self::JOIN_RIGHT);
    }

    /**
     * 添加 JOIN 关系（使用原始表达式）
     *
     * @param string $table     要连接的表
     * @param string $raw       RAW SQL 表达式
     * @param array $bindings   绑定参数
     * @param string $type      JOIN 类型 (inner, left, right)
     *
     * @return self
     */
    public function joinRaw(
        string $table,
        string $raw,
        array $bindings = [],
        string $type = self::JOIN_INNER
    ): self {
        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'raw' => $raw,
            'bindings' => $bindings
        ];

        // 如果查询构建器已初始化，立即应用 JOIN
        if ($this->queryBuilder) {
            $method = $type . 'Join';

            if (method_exists($this->queryBuilder, $method)) {
                $this->queryBuilder->{$method}($table, function($join) use ($raw, $bindings) {
                    $join->whereRaw($raw, $bindings);
                });
            }
        }

        return $this;
    }

    /**
     * 添加 LEFT JOIN 关系（使用原始表达式）
     *
     * @param string $table     要连接的表
     * @param string $raw       RAW SQL 表达式
     * @param array $bindings   绑定参数
     *
     * @return self
     */
    public function leftJoinRaw(string $table, string $raw, array $bindings = []): self
    {
        return $this->joinRaw($table, $raw, $bindings, self::JOIN_LEFT);
    }

    /**
     * 添加 RIGHT JOIN 关系（使用原始表达式）
     *
     * @param string $table     要连接的表
     * @param string $raw       RAW SQL 表达式
     * @param array $bindings   绑定参数
     *
     * @return self
     */
    public function rightJoinRaw(string $table, string $raw, array $bindings = []): self
    {
        return $this->joinRaw($table, $raw, $bindings, self::JOIN_RIGHT);
    }

    /**
     * 添加 JOIN 关系（使用子查询）
     *
     * @param \Closure|\Illuminate\Database\Query\Builder|string $query 子查询
     * @param string $as 别名
     * @param string $first 第一个连接条件字段
     * @param string $operator 操作符
     * @param string $second 第二个连接条件字段
     * @param string $type JOIN 类型 (inner, left, right)
     *
     * @return self
     */
    public function joinSub(
        $query,
        string $as,
        string $first,
        string $operator = '=',
        string $second = null,
        string $type = self::JOIN_INNER
    ): self {
        $this->joins[] = [
            'type' => $type,
            'subquery' => $query,
            'as' => $as,
            'first' => $first,
            'operator' => $operator,
            'second' => $second ?: $first
        ];

        // 如果查询构建器已初始化，立即应用 JOIN
        if ($this->queryBuilder) {
            $method = $type . 'JoinSub';

            if (method_exists($this->queryBuilder, $method)) {
                $this->queryBuilder->{$method}($query, $as, $first, $operator, $second);
            }
        }

        return $this;
    }

    /**
     * 添加 LEFT JOIN 关系（使用子查询）
     *
     * @param \Closure|\Illuminate\Database\Query\Builder|string $query 子查询
     * @param string $as 别名
     * @param string $first 第一个连接条件字段
     * @param string $operator 操作符
     * @param string $second 第二个连接条件字段
     *
     * @return self
     */
    public function leftJoinSub(
        $query,
        string $as,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->joinSub($query, $as, $first, $operator, $second, self::JOIN_LEFT);
    }

    /**
     * 添加 RIGHT JOIN 关系（使用子查询）
     *
     * @param \Closure|\Illuminate\Database\Query\Builder|string $query 子查询
     * @param string $as 别名
     * @param string $first 第一个连接条件字段
     * @param string $operator 操作符
     * @param string $second 第二个连接条件字段
     *
     * @return self
     */
    public function rightJoinSub(
        $query,
        string $as,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->joinSub($query, $as, $first, $operator, $second, self::JOIN_RIGHT);
    }

    /**
     * 清除所有 JOIN 关系
     *
     * @return self
     */
    public function clearJoins(): self
    {
        $this->joins = [];

        // 如果查询构建器已初始化，需要重新初始化
        if ($this->queryBuilder) {
            $this->queryBuilder = $this->connection->table($this->databaseTable);
            $this->applyJoins();
        }

        return $this;
    }

    public function debugJoins(): array
    {
        return [
            'joins' => $this->joins,
            'query_builder_initialized' => !is_null($this->queryBuilder),
            'current_table' => $this->table,
            'current_database' => $this->database
        ];
    }

    protected function applyJoins(): void
    {
        foreach ($this->joins as $join) {
            $method = $join['type'] . 'Join';

            if (method_exists($this->queryBuilder, $method)) {
                $this->queryBuilder->{$method}(
                    $join['table'],
                    $join['first'],
                    $join['operator'] ?? null,
                    $join['second'] ?? null
                );
            }
        }
    }

    /**
     * 重新应用所有 JOIN 关系
     */
    protected function reapplyJoins(): void
    {
        if (!$this->queryBuilder || empty($this->joins)) {
            return;
        }

        foreach ($this->joins as $join) {
            $this->applyJoinToBuilder($this->queryBuilder, $join);
        }
    }

    /**
     * 将 JOIN 应用到查询构建器
     */
    protected function applyJoinToBuilder(Builder $builder, array $join): void
    {
        if (self::JOIN_STRAIGHT === $join['type']) {
            $this->applyStraightJoin($builder, $join['table'], $join['first'], $join['operator'], $join['second']);
            return;
        }

        $method = $join['type'] . 'Join';

        if (!method_exists($builder, $method)) {
            Log::warning("JOIN 方法不存在: {$method}");
            return;
        }

        try {
            // 处理不同类型的 JOIN
            if (isset($join['closure'])) {
                // 闭包类型的 JOIN
                $builder->{$method}($join['table'], $join['closure']);
            } elseif (isset($join['raw'])) {
                // 原始表达式类型的 JOIN
                $builder->{$method}($join['table'], function($joinBuilder) use ($join) {
                    $joinBuilder->whereRaw($join['raw'], $join['bindings'] ?? []);
                });
            } elseif (isset($join['subquery'])) {
                // 子查询类型的 JOIN
                $builder->{$method}($join['subquery'], $join['as'], $join['first'], $join['operator'], $join['second']);
            } else {
                // 标准 JOIN
                $builder->{$method}(
                    $join['table'],
                    $join['first'],
                    $join['operator'],
                    $join['second']
                );
            }
        } catch (\Exception $e) {
            Log::error("应用 JOIN 失败: " . $e->getMessage(), [
                'join' => $join,
                'exception' => $e
            ]);
        }
    }
    /**
     * 添加 INNER JOIN 关系
     */
    public function innerJoin(
        $table,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->join($table, $first, $operator, $second, self::JOIN_INNER);
    }

    /**
     * 添加 STRAIGHT_JOIN 关系（强制按书写顺序连接，仅 MySQL 语法生效）
     */
    public function straightJoin(
        $table,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return $this->join($table, $first, $operator, $second, self::JOIN_STRAIGHT);
    }

    /**
     * 添加 INNER JOIN 关系；config low-code.custom-query.options.straight_join 开启时切换为 STRAIGHT_JOIN
     */
    public function optimizedJoin(
        $table,
        string $first,
        string $operator = '=',
        string $second = null
    ): self {
        return config('low-code.custom-query.options.straight_join', false)
            ? $this->straightJoin($table, $first, $operator, $second)
            : $this->innerJoin($table, $first, $operator, $second);
    }

    /**
     * 将 STRAIGHT_JOIN 应用到查询构建器；非 MySQL 语法时退化为 INNER JOIN
     */
    protected function applyStraightJoin(Builder $builder, $table, $first, $operator, $second): void
    {
        if (!$builder->grammar instanceof MySqlGrammar) {
            $builder->join($table, $first, $operator, $second);
            return;
        }

        if (!$builder->grammar instanceof StraightJoinMySqlGrammar) {
            $builder->grammar = (new StraightJoinMySqlGrammar)->setTablePrefix($builder->grammar->getTablePrefix());
        }

        $builder->join($table, $first, $operator, $second, self::JOIN_STRAIGHT);
    }

}
