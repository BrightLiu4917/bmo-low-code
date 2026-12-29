<?php

declare(strict_types=1);

namespace BrightLiu\LowCode\Core\Grammars;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MySqlGrammar;

/**
 * 支持 STRAIGHT_JOIN 的 MySQL 语法
 *
 * JoinClause 类型为 straight 时，编译为 `STRAIGHT_JOIN`，其余 JOIN 与原行为一致。
 * Laravel 默认会拼成 "{type} join"，无法得到 `straight_join` 关键字，故需覆盖。
 */
class StraightJoinMySqlGrammar extends MySqlGrammar
{
    public const JOIN_TYPE = 'straight';

    protected function compileJoins(Builder $query, $joins)
    {
        return collect($joins)->map(function ($join) use ($query) {
            $table = $this->wrapTable($join->table);

            $nestedJoins = is_null($join->joins) ? '' : ' ' . $this->compileJoins($query, $join->joins);

            $tableAndNestedJoins = is_null($join->joins) ? $table : '(' . $table . $nestedJoins . ')';

            $keyword = self::JOIN_TYPE === $join->type ? 'straight_join' : "{$join->type} join";

            return trim("{$keyword} {$tableAndNestedJoins} {$this->compileWheres($join)}");
        })->implode(' ');
    }
}
