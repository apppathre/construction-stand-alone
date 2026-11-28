<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\TransactionMaster as TmConfig;

class TransactionMasterService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ready(): bool
    {
        return $this->db->tableExists('transaction_master') && $this->db->tableExists('financial_years');
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listForFy(?int $fyId = null): array
    {
        if (! $this->ready()) {
            return [];
        }
        $fyId = $fyId ?: (new FinancialYearService($this->db))->activeId();
        if ($fyId <= 0) {
            return [];
        }
        $rows = $this->db->table('transaction_master')->where('fy_id', $fyId)->orderBy('type_code')->get()->getResultArray();
        $types = TmConfig::types();
        foreach ($rows as &$r) {
            $r['type_label'] = $types[$r['type_code']] ?? $r['type_code'];
        }
        unset($r);

        return $rows;
    }

    public function get(int $id): ?array
    {
        if ($id <= 0 || ! $this->ready()) {
            return null;
        }
        $row = $this->db->table('transaction_master')->where('id', $id)->get()->getRowArray();

        return $row ?: null;
    }

    /**
     * Seed all catalog types for FY. Returns count of rows inserted.
     */
    public function seedMissing(?int $fyId = null): int
    {
        if (! $this->ready()) {
            return 0;
        }
        $fyId = $fyId ?: (new FinancialYearService($this->db))->activeId();
        if ($fyId <= 0) {
            return 0;
        }
        $prefixes = TmConfig::defaultPrefixes();
        $tpl      = TmConfig::defaultTemplate();
        $now      = date('Y-m-d H:i:s');
        $added    = 0;
        foreach (TmConfig::types() as $code => $label) {
            $exists = $this->db->table('transaction_master')
                ->where(['fy_id' => $fyId, 'type_code' => $code])
                ->countAllResults();
            if ($exists > 0) {
                continue;
            }
            // Migrate starting number from legacy transaction_formats when present.
            $starter = 1;
            if ($this->db->tableExists('transaction_formats')) {
                $legacy = $this->db->table('transaction_formats')->where('type_code', $code)->get()->getRow();
                if ($legacy) {
                    $starter = max(1, (int) $legacy->next_number);
                }
            }
            $this->db->table('transaction_master')->insert([
                'fy_id'       => $fyId,
                'type_code'   => $code,
                'title'       => $label,
                'prefix'      => $prefixes[$code] ?? ($code . '-'),
                'suffix'      => '',
                'pad_width'   => 4,
                'num_starter' => $starter,
                'renewal'     => TmConfig::RENEWAL_YEARLY,
                'format_tpl'  => $tpl,
                'is_active'   => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $added++;
        }

        return $added;
    }

    /**
     * @param array<string,mixed> $data
     * @return array{ok:bool,message:string,id?:int}
     */
    public function save(array $data, ?int $id = null): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Transaction Master is not installed.'];
        }
        $prefix = trim((string) ($data['prefix'] ?? ''));
        $pad    = max(1, min(8, (int) ($data['pad_width'] ?? 4)));
        $starter = max(1, (int) ($data['num_starter'] ?? 1));
        $tpl    = trim((string) ($data['format_tpl'] ?? TmConfig::defaultTemplate()));
        $active = ! isset($data['is_active']) || (string) $data['is_active'] !== '0';
        $now    = date('Y-m-d H:i:s');

        if ($id) {
            $existing = $this->get($id);
            if (! $existing) {
                return ['ok' => false, 'message' => 'Series not found.'];
            }
            $this->db->table('transaction_master')->where('id', $id)->update([
                'prefix'      => $prefix !== '' ? $prefix : $existing['prefix'],
                'suffix'      => trim((string) ($data['suffix'] ?? $existing['suffix'] ?? '')),
                'pad_width'   => $pad,
                'num_starter' => $starter,
                'format_tpl'  => $tpl !== '' ? $tpl : TmConfig::defaultTemplate(),
                'title'       => trim((string) ($data['title'] ?? $existing['title'] ?? '')),
                'is_active'   => $active ? 1 : 0,
                'updated_at'  => $now,
            ]);

            return ['ok' => true, 'message' => 'Series saved.', 'id' => $id];
        }

        $fyId = (int) ($data['fy_id'] ?? 0) ?: (new FinancialYearService($this->db))->activeId();
        $code = strtoupper(trim((string) ($data['type_code'] ?? '')));
        if ($fyId <= 0 || $code === '' || ! isset(TmConfig::types()[$code])) {
            return ['ok' => false, 'message' => 'FY and valid type code are required.'];
        }
        if ($this->db->table('transaction_master')->where(['fy_id' => $fyId, 'type_code' => $code])->countAllResults() > 0) {
            return ['ok' => false, 'message' => 'Series already exists for this type in the FY.'];
        }
        $this->db->table('transaction_master')->insert([
            'fy_id'       => $fyId,
            'type_code'   => $code,
            'title'       => TmConfig::types()[$code],
            'prefix'      => $prefix !== '' ? $prefix : (TmConfig::defaultPrefixes()[$code] ?? ($code . '-')),
            'suffix'      => trim((string) ($data['suffix'] ?? '')),
            'pad_width'   => $pad,
            'num_starter' => $starter,
            'renewal'     => TmConfig::RENEWAL_YEARLY,
            'format_tpl'  => $tpl !== '' ? $tpl : TmConfig::defaultTemplate(),
            'is_active'   => 1,
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        return ['ok' => true, 'message' => 'Series created.', 'id' => (int) $this->db->insertID()];
    }

    /** @return array{ok:bool,missing:list<string>,count:int} */
    public function readiness(?int $fyId = null): array
    {
        $fyId = $fyId ?: (new FinancialYearService($this->db))->activeId();
        $have = [];
        foreach ($this->listForFy($fyId) as $r) {
            if (! empty($r['is_active'])) {
                $have[$r['type_code']] = true;
            }
        }
        $missing = [];
        foreach (array_keys(TmConfig::types()) as $code) {
            if (empty($have[$code])) {
                $missing[] = $code;
            }
        }

        return ['ok' => $missing === [], 'missing' => $missing, 'count' => count($have)];
    }
}
