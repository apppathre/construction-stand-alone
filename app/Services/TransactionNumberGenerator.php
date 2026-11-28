<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\TransactionMaster as TmConfig;

/**
 * FY-scoped document numbers from transaction_master + period counters.
 */
class TransactionNumberGenerator
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ready(): bool
    {
        return $this->db->tableExists('transaction_master')
            && $this->db->tableExists('transaction_period_counters')
            && $this->db->tableExists('financial_years');
    }

    /**
     * @return array{ok:bool,number?:string,format_id?:int,inc?:int,message?:string}
     */
    public function peek(string $typeCode, ?string $docDate = null, ?int $formatId = null): array
    {
        return $this->allocate($typeCode, $docDate, $formatId, false);
    }

    /**
     * @return array{ok:bool,number?:string,format_id?:int,inc?:int,message?:string}
     */
    public function next(string $typeCode, ?string $docDate = null, ?int $formatId = null): array
    {
        return $this->allocate($typeCode, $docDate, $formatId, true);
    }

    /**
     * @return array{ok:bool,number?:string,format_id?:int,inc?:int,message?:string}
     */
    private function allocate(string $typeCode, ?string $docDate, ?int $formatId, bool $commit): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Transaction Master not ready.'];
        }
        $typeCode = strtoupper(trim($typeCode));
        $docDate  = $docDate ?: date('Y-m-d');
        $fy       = new FinancialYearService($this->db);
        $active   = $fy->active();
        if (! $active) {
            return ['ok' => false, 'message' => 'No active financial year. Activate one in Financial Year.'];
        }

        $fmt = null;
        if ($formatId && $formatId > 0) {
            $fmt = $this->db->table('transaction_master')->where('id', $formatId)->where('is_active', 1)->get()->getRowArray();
        }
        if (! $fmt) {
            $fmt = $this->db->table('transaction_master')
                ->where(['fy_id' => (int) $active['id'], 'type_code' => $typeCode, 'is_active' => 1])
                ->get()->getRowArray();
        }
        if (! $fmt) {
            (new TransactionMasterService($this->db))->seedMissing((int) $active['id']);
            $fmt = $this->db->table('transaction_master')
                ->where(['fy_id' => (int) $active['id'], 'type_code' => $typeCode, 'is_active' => 1])
                ->get()->getRowArray();
        }
        if (! $fmt) {
            return ['ok' => false, 'message' => 'No number series for ' . $typeCode . ' in the active FY. Open Transaction Master → Seed missing.'];
        }

        $periodKey = 'FY-' . (int) $active['id'];
        $formatId  = (int) $fmt['id'];
        $starter   = max(1, (int) $fmt['num_starter']);

        if ($commit) {
            $this->db->transBegin();
        }
        try {
            $counter = $this->db->query(
                'SELECT id, last_inc FROM transaction_period_counters WHERE format_id = ? AND period_key = ? FOR UPDATE',
                [$formatId, $periodKey]
            )->getRow();

            if ($counter === null) {
                if ($commit) {
                    $this->db->table('transaction_period_counters')->insert([
                        'format_id'  => $formatId,
                        'period_key' => $periodKey,
                        'last_inc'   => $starter - 1,
                    ]);
                    $counter = $this->db->query(
                        'SELECT id, last_inc FROM transaction_period_counters WHERE format_id = ? AND period_key = ? FOR UPDATE',
                        [$formatId, $periodKey]
                    )->getRow();
                } else {
                    $inc = $starter;
                    $number = $this->formatNumber($fmt, $inc, $active);

                    return ['ok' => true, 'number' => $number, 'format_id' => $formatId, 'inc' => $inc];
                }
            }

            $inc = (int) $counter->last_inc + 1;
            if ($inc < $starter) {
                $inc = $starter;
            }
            if ($commit) {
                $this->db->table('transaction_period_counters')
                    ->where('id', (int) $counter->id)
                    ->update(['last_inc' => $inc]);
                $this->db->transCommit();
            }
            $number = $this->formatNumber($fmt, $inc, $active);

            return ['ok' => true, 'number' => $number, 'format_id' => $formatId, 'inc' => $inc];
        } catch (\Throwable $e) {
            if ($commit) {
                $this->db->transRollback();
            }

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param array<string,mixed> $fmt
     * @param array<string,mixed> $fy
     */
    public function formatNumber(array $fmt, int $inc, array $fy): string
    {
        $pad    = max(0, (int) ($fmt['pad_width'] ?? 4));
        $num    = $pad > 0 ? str_pad((string) $inc, $pad, '0', STR_PAD_LEFT) : (string) $inc;
        $prefix = (string) ($fmt['prefix'] ?? '');
        $suffix = (string) ($fmt['suffix'] ?? '');
        $tpl    = trim((string) ($fmt['format_tpl'] ?? ''));
        if ($tpl === '') {
            return $prefix . $num . $suffix;
        }
        $startY = (int) date('Y', strtotime((string) $fy['start_date']));
        $endY   = (int) date('Y', strtotime((string) $fy['end_date']));
        $map    = [
            '{PREFIX}'  => $prefix,
            '{SUFFIX}'  => $suffix,
            '{NUM}'     => $num,
            '{FYLABEL}' => (string) ($fy['name'] ?? ($startY . '-' . substr((string) $endY, -2))),
            '{YYYY}'    => (string) $startY,
            '{YY}'      => substr((string) $startY, -2),
        ];

        return strtr($tpl, $map);
    }

    /** Active formats for a type (series picker). */
    public function formatsForType(string $typeCode): array
    {
        if (! $this->ready()) {
            return [];
        }
        $fyId = (new FinancialYearService($this->db))->activeId();
        if ($fyId <= 0) {
            return [];
        }

        return $this->db->table('transaction_master')
            ->where(['fy_id' => $fyId, 'type_code' => strtoupper($typeCode), 'is_active' => 1])
            ->orderBy('id')
            ->get()->getResultArray();
    }
}
