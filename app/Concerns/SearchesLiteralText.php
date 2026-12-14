<?php

namespace App\Concerns;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Http\Request;
use Pdo\Sqlite;

trait SearchesLiteralText
{
    private function searchText(Request $request): string
    {
        $search = $request->query('search');

        return is_string($search) ? mb_substr(trim($search), 0, 255) : '';
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     */
    private function filterLiteralText(Builder $query, string $column, string $search): void
    {
        if ($search === '') {
            return;
        }

        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $fold = $this->caseFoldFunction($query->getQuery()->getConnection());

        $query->whereRaw("$fold($column) like $fold(?) escape '!'", [$pattern]);
    }

    /** @return 'lower'|'homestead_casefold' */
    private function caseFoldFunction(ConnectionInterface $connection): string
    {
        if (! $connection instanceof SQLiteConnection) {
            return 'lower';
        }

        $pdo = $connection->getReadPdo();
        $fold = 'homestead_casefold';
        $casefold = static fn (?string $value): ?string => $value === null ? null : mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');

        if ($pdo instanceof Sqlite) {
            $pdo->createFunction($fold, $casefold, 1);
        } else {
            $pdo->sqliteCreateFunction($fold, $casefold, 1);
        }

        return $fold;
    }
}
