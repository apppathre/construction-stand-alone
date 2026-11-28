<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Small generic list / get / save / delete helper for simple master tables.
 */
class MasterCrudService
{
    private BaseConnection $db;

    /** @var array<string,list<string>> */
    private static array $columns = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** @return list<string> */
    public function columns(string $table): array
    {
        return self::$columns[$table] ??= $this->db->getFieldNames($table);
    }

    public function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->columns($table), true);
    }

    /**
     * @param array{select?:string,joins?:list<array{0:string,1:string,2?:string}>,where?:array<string,mixed>,order?:string,limit?:int} $opts
     * @return list<array<string,mixed>>
     */
    public function list(string $table, array $opts = []): array
    {
        $b = $this->db->table($table . ' t')->select('t.*' . (isset($opts['select']) ? ', ' . $opts['select'] : ''));
        foreach ($opts['joins'] ?? [] as $join) {
            $b->join($join[0], $join[1], $join[2] ?? 'left');
        }
        foreach ($opts['where'] ?? [] as $col => $val) {
            if ($val === null) {
                continue;
            }
            $b->where($col, $val);
        }
        $b->orderBy($opts['order'] ?? 't.id DESC', '', false);

        return $b->limit((int) ($opts['limit'] ?? 1000))->get()->getResultArray();
    }

    /** @return array<string,mixed>|null */
    public function get(string $table, int $id): ?array
    {
        $row = $this->db->table($table)->where('id', $id)->get()->getRowArray();

        return $row ?: null;
    }

    /**
     * Insert or update. Adds created_at / updated_at when those columns exist.
     */
    public function save(string $table, array $data, ?int $id = null): int
    {
        $now = date('Y-m-d H:i:s');
        if ($id !== null && $id > 0) {
            if ($this->hasColumn($table, 'updated_at')) {
                $data['updated_at'] = $now;
            }
            $this->db->table($table)->where('id', $id)->update($data);

            return $id;
        }
        if ($this->hasColumn($table, 'created_at')) {
            $data['created_at'] = $now;
        }
        if ($this->hasColumn($table, 'updated_at')) {
            $data['updated_at'] = $now;
        }
        $this->db->table($table)->insert($data);

        return (int) $this->db->insertID();
    }

    /**
     * @param list<array{0:string,1:string}> $refs [table, column] pairs that point at this row
     */
    public function isReferenced(array $refs, int $id): bool
    {
        foreach ($refs as [$table, $column]) {
            if ($this->db->tableExists($table)
                && $this->db->table($table)->where($column, $id)->countAllResults() > 0) {
                return true;
            }
        }

        return false;
    }

    public function delete(string $table, int $id): bool
    {
        return (bool) $this->db->table($table)->where('id', $id)->delete();
    }

    public function isDuplicate(string $table, string $column, mixed $value, ?int $exceptId = null): bool
    {
        $b = $this->db->table($table)->where($column, $value);
        if ($exceptId) {
            $b->where('id !=', $exceptId);
        }

        return $b->countAllResults() > 0;
    }

    /**
     * id => label map for select boxes.
     *
     * @return array<int|string,string>
     */
    /**
     * @return array<int|string,string>
     */
    public function options(string $table, string $labelExpr = 'name', array $where = [], string $order = 'name ASC', string $valueCol = 'id'): array
    {
        $valueCol = preg_replace('/[^a-z0-9_]/i', '', $valueCol) ?: 'id';
        $b        = $this->db->table($table)->select("{$valueCol} AS opt_value, {$labelExpr} AS label", false);
        foreach ($where as $col => $val) {
            $b->where($col, $val);
        }
        $out = [];
        foreach ($b->orderBy($order, '', false)->get()->getResult() as $r) {
            $key       = $valueCol === 'id' ? (int) $r->opt_value : (string) $r->opt_value;
            $out[$key] = (string) $r->label;
        }

        return $out;
    }
}
