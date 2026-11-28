<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Document numbers — prefers FY Transaction Master; falls back to legacy transaction_formats.
 */
class NumberSeriesService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return array{number:string,format_id:?int,inc:?int}
     */
    public function allocate(string $typeCode, ?string $docDate = null, ?int $formatId = null): array
    {
        $typeCode = strtoupper(trim($typeCode));
        if ($typeCode === '') {
            throw new \InvalidArgumentException('Number series type code is required.');
        }

        $gen = new TransactionNumberGenerator($this->db);
        if ($gen->ready() && (new FinancialYearService($this->db))->activeId() > 0) {
            $res = $gen->next($typeCode, $docDate, $formatId);
            if (! ($res['ok'] ?? false)) {
                throw new \RuntimeException($res['message'] ?? 'Could not allocate document number.');
            }

            return [
                'number'    => (string) $res['number'],
                'format_id' => (int) ($res['format_id'] ?? 0) ?: null,
                'inc'       => (int) ($res['inc'] ?? 0) ?: null,
            ];
        }

        return [
            'number'    => $this->legacyNext($typeCode),
            'format_id' => null,
            'inc'       => null,
        ];
    }

    public function nextNumber(string $typeCode, ?string $docDate = null, ?int $formatId = null): string
    {
        return $this->allocate($typeCode, $docDate, $formatId)['number'];
    }

    private function legacyNext(string $typeCode): string
    {
        $this->db->transBegin();
        try {
            $row = $this->db->query(
                'SELECT id, prefix, next_number, pad_length FROM transaction_formats WHERE type_code = ? FOR UPDATE',
                [$typeCode]
            )->getRow();

            if ($row === null) {
                $this->db->table('transaction_formats')->insert([
                    'type_code'   => $typeCode,
                    'prefix'      => $typeCode . '-',
                    'next_number' => 1,
                    'pad_length'  => 4,
                ]);
                $row = $this->db->query(
                    'SELECT id, prefix, next_number, pad_length FROM transaction_formats WHERE type_code = ? FOR UPDATE',
                    [$typeCode]
                )->getRow();
            }

            $number = (int) $row->next_number;
            $this->db->table('transaction_formats')
                ->where('id', (int) $row->id)
                ->update(['next_number' => $number + 1]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return (string) $row->prefix . str_pad((string) $number, max(1, (int) $row->pad_length), '0', STR_PAD_LEFT);
    }
}