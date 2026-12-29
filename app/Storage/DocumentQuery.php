<?php

namespace App\Storage;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Arr;

final class DocumentQuery extends Builder
{
    private string $family;

    public function convertKey(string $id): string
    {
        return $id;
    }

    private function store(): SqlStore
    {
        assert($this->connection instanceof Connection);

        return new SqlStore($this->connection);
    }

    public function from($table, $as = null)
    {
        if (!is_string($table)) {
            throw new \InvalidArgumentException;
        }
        $this->family = $table;
        parent::from('jikan_documents');
        parent::where('family', '=', $table);

        return $this;
    }

    public function forNestedWhere()
    {
        $q = new self($this->connection);
        $q->family = $this->family;
        $q->from = 'jikan_documents';

        return $q;
    }

    /** @return literal-string */
    private function field(string $name): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*(?:\.[a-zA-Z_0-9]+)*$/D', $name)) {
            throw new \InvalidArgumentException('Invalid field');
        }
        if ($name === 'id') {
            $name = '_id';
        }
        // Only identifier segments passing the grammar above enter SQL.

        if (!$this->store()->pg()) {
            if ($name === 'score') {
                return "CAST(json_extract(payload,'$.score') AS REAL)";
            }
            $safe = $name;
            /** @var non-falsy-string&literal-string $safe */

            return "json_extract(payload,'$.$safe')";
        }
        $path = str_replace('.', ',', $name);
        /** @var literal-string $path */
        $sql = "(payload::jsonb #>> '{".$path."}')";
        if (in_array($name, ['mal_id', 'rank', 'episodes', 'volumes', 'chapters', 'score', 'scored_by', 'popularity', 'members', 'favorites', 'member_favorites', 'timestamp', 'count', 'year', 'number', 'comments', 'views', 'feed_order'], true)) {
            return "CAST(NULLIF($sql,'') AS NUMERIC)";
        }

        return $sql;
    }

    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (!is_string($column)) {
            return parent::where(...func_get_args());
        }
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }
        if (str_ends_with($column, '.mal_id')) {
            $root = explode('.', $column)[0];
            $this->field($root);
            /** @var literal-string $root */
            $sql = !$this->store()->pg() ? "EXISTS (SELECT 1 FROM json_each(payload,'$.$root') j WHERE CAST(json_extract(j.value,'$.mal_id') AS TEXT)=?)" : "EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(NULLIF(payload::jsonb->'$root','null'::jsonb),'[]'::jsonb)) j WHERE j->>'mal_id'=?)";

            return $this->whereRaw((in_array($operator, ['!=', '<>'], true) ? 'NOT ' : '').$sql, [(string) $value], $boolean);
        }
        $expr = $this->field($column);
        if (is_bool($value) && $this->store()->pg()) {
            $value = $value ? 'true' : 'false';
        }
        if (in_array($operator, ['!=', '<>'], true) && $value !== null) {
            return $this->whereRaw("($expr IS NULL OR $expr <> ?)", [$value], $boolean);
        }
        if (strtolower((string) $operator) === 'like') {
            $operator = $this->store()->pg() ? 'ilike' : 'like';
        }

        return parent::where(new Expression($expr), $operator, $value, $boolean);
    }

    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        if (is_string($column) && str_ends_with($column, '.mal_id')) {
            $values = Arr::wrap($values instanceof Arrayable ? $values->toArray() : $values);
            if (!$values) {
                return $this->whereRaw($not ? '1=1' : '1=0', [], $boolean);
            }

            return $this->whereNested(function ($q) use ($column, $values, $not) {
                foreach ($values as $v) {
                    $q->where($column, $not ? '!=' : '=', $v, $not ? 'and' : 'or');
                }
            }, $boolean);
        }

        return parent::whereIn(is_string($column) ? new Expression($this->field($column)) : $column, $values, $boolean, $not);
    }

    public function whereNull($columns, $boolean = 'and', $not = false)
    {
        return parent::whereNull(is_string($columns) ? new Expression($this->field($columns)) : $columns, $boolean, $not);
    }

    public function orderBy($column, $direction = 'asc')
    {
        if ($column === 'rank') {
            $this->orderByRaw('('.$this->field('rank').' IS NULL) ASC');
        }

        return parent::orderBy(is_string($column) ? new Expression($this->field($column)) : $column, $direction);
    }

    public function textSearch(string $terms): static
    {
        if (!$this->store()->pg()) {
            $phrase = '"'.str_replace('"', '""', $terms).'"';

            return $this->whereRaw('rowid IN (SELECT rowid FROM jikan_fts WHERE jikan_fts MATCH ?)', [$phrase]);
        }
        $ts = "to_tsvector('simple',terms)";
        $q = "websearch_to_tsquery('simple',?)";

        return $this->whereRaw("$ts @@ $q", [$terms])->orderByRaw("ts_rank($ts,$q) DESC", [$terms]);
    }

    public function get($columns = ['*'])
    {
        $copy = clone $this;
        $copy->columns = null;
        $copy->select('payload');

        return collect($copy->runSelect())->map(function ($row) {
            $document = SqlStore::decode($row->payload);
            if (isset($document['_id']) && !isset($document['id'])) {
                $document['id'] = $document['_id'];
                unset($document['_id']);
            }

            return (object) $document;
        })->values();
    }

    public function count($columns = '*')
    {
        return $this->plain()->count();
    }

    private function plain(): Builder
    {
        $q = $this->connection->table('jikan_documents');
        $q->wheres = $this->wheres;
        $q->setBindings($this->getRawBindings()['where']);

        return $q;
    }

    public function getCountForPagination($columns = ['*'])
    {
        return $this->count();
    }

    public function value($column)
    {
        return data_get($this->first(), $column);
    }

    public function pluck($column, $key = null)
    {
        if (!is_string($column)) {
            throw new \InvalidArgumentException;
        }

        return $this->get()->pluck($column, $key);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        // @phpstan-ignore return.type (Document keys are strings, unlike Laravel SQL sequence IDs.)
        return $this->store()->write($this->family, SqlStore::identity($this->family, $values), $values);
    }

    /** @param array<mixed> $values */
    public function insert(array $values)
    {
        foreach (array_is_list($values) ? $values : [$values] as $row) {
            $this->insertGetId($row);
        }

        return true;
    }

    public function update(array $values)
    {
        return $this->connection->transaction(function () use ($values) {
            $rows = $this->plain()->lockForUpdate()->get();
            foreach ($rows as $row) {
                $this->store()->write($this->family, $row->identity, array_replace(SqlStore::decode($row->payload), $values));
            }

            return $rows->count();
        });
    }

    public function truncate()
    {
        $this->plain()->delete();
    }
}
