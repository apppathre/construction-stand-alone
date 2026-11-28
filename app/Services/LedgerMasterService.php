<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

class LedgerMasterService
{
    /** @var array<string, array{label:string, group:string, nature:string, cash_bank:bool}> */
    public const KINDS = [
        'general' => ['label' => 'General ledger', 'group' => 'General', 'nature' => 'asset', 'cash_bank' => false],
        'cash'    => ['label' => 'Cash', 'group' => 'Cash & Bank', 'nature' => 'asset', 'cash_bank' => true],
        'bank'    => ['label' => 'Bank account', 'group' => 'Cash & Bank', 'nature' => 'asset', 'cash_bank' => true],
        'upi'     => ['label' => 'UPI / wallet', 'group' => 'Cash & Bank', 'nature' => 'asset', 'cash_bank' => true],
        'tds'     => ['label' => 'TDS payable', 'group' => 'Duties & Taxes', 'nature' => 'liability', 'cash_bank' => false],
    ];

    /** Common Indian TDS sections for construction / contractors. */
    public const TDS_SECTIONS = [
        '194C'  => '194C — Contractors',
        '194A'  => '194A — Interest other than securities',
        '194H'  => '194H — Commission / brokerage',
        '194I'  => '194I — Rent',
        '194J'  => '194J — Professional / technical fees',
        '194Q'  => '194Q — Purchase of goods',
        'OTHER' => 'Other / specify in notes',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        if (! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return [];
        }
        $rows = $this->db->table(Books::LEDGER_TABLE)->orderBy('group_name')->orderBy('name')->get()->getResultArray();
        foreach ($rows as &$r) {
            $kind = (string) ($r['account_kind'] ?? 'general');
            if ($kind === '' || $kind === 'general') {
                if (! empty($r['is_cash_bank'])) {
                    $code = strtoupper((string) ($r['code'] ?? ''));
                    $kind = $code === 'CASH' ? 'cash' : 'bank';
                } else {
                    $kind = 'general';
                }
            }
            $r['account_kind']       = $kind;
            $r['account_kind_label'] = self::KINDS[$kind]['label'] ?? $kind;
            $r['detail_summary']     = $this->detailSummary($r);
        }
        unset($r);

        return $rows;
    }

    public function get(int $id): ?array
    {
        if ($id <= 0 || ! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return null;
        }
        $row = $this->db->table(Books::LEDGER_TABLE)->where('id', $id)->get()->getRowArray();

        return $row ?: null;
    }

    public function save(array $data, ?int $id = null): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'message' => 'Name is required.'];
        }

        $kind = strtolower(trim((string) ($data['account_kind'] ?? 'general')));
        if (! isset(self::KINDS[$kind])) {
            $kind = 'general';
        }
        $meta = self::KINDS[$kind];

        $nature = (string) ($data['nature'] ?? $meta['nature']);
        if (! in_array($nature, ['asset', 'liability', 'income', 'expense', 'equity'], true)) {
            $nature = $meta['nature'];
        }

        $group = trim((string) ($data['group_name'] ?? ''));
        if ($group === '') {
            $group = $meta['group'];
        }

        $bankIfsc = strtoupper(preg_replace('/\s+/', '', (string) ($data['bank_ifsc'] ?? '')) ?: '');
        if ($bankIfsc !== '' && ! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $bankIfsc)) {
            return ['ok' => false, 'message' => 'IFSC looks invalid. Use 11 characters (e.g. SBIN0001234).'];
        }

        $pan = strtoupper(preg_replace('/\s+/', '', (string) ($data['pan'] ?? '')) ?: '');
        if ($pan !== '' && ! preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
            return ['ok' => false, 'message' => 'PAN looks invalid (e.g. ABCDE1234F).'];
        }

        $upi = trim((string) ($data['upi_id'] ?? ''));
        if ($kind === 'upi' && $upi === '') {
            return ['ok' => false, 'message' => 'UPI ID / VPA is required for a UPI ledger (e.g. name@upi).'];
        }
        if ($upi !== '' && ! preg_match('/^[\w.\-]{2,}@[\w.\-]{2,}$/', $upi)) {
            return ['ok' => false, 'message' => 'UPI ID format looks invalid (use payee@bank).'];
        }

        $tdsSection = trim((string) ($data['tds_section'] ?? ''));
        $tdsRate    = $data['tds_rate'] ?? null;
        if ($kind === 'tds') {
            if ($tdsSection === '') {
                return ['ok' => false, 'message' => 'Choose a TDS section (e.g. 194C for contractors).'];
            }
            if ($tdsRate === null || $tdsRate === '') {
                return ['ok' => false, 'message' => 'TDS rate (%) is required.'];
            }
            $tdsRate = round((float) $tdsRate, 3);
            if ($tdsRate < 0 || $tdsRate > 100) {
                return ['ok' => false, 'message' => 'TDS rate must be between 0 and 100.'];
            }
        } else {
            $tdsRate = ($tdsRate === null || $tdsRate === '') ? null : round((float) $tdsRate, 3);
        }

        $row = [
            'code'            => trim((string) ($data['code'] ?? '')) ?: null,
            'name'            => $name,
            'group_name'      => $group,
            'nature'          => $nature,
            'is_cash_bank'    => $meta['cash_bank'] ? 1 : 0,
            'opening_balance' => round((float) ($data['opening_balance'] ?? 0), 2),
            'is_active'       => isset($data['is_active']) ? ((int) $data['is_active'] ? 1 : 0) : 1,
            'updated_at'      => date('Y-m-d H:i:s'),
        ];

        if ($this->db->fieldExists('account_kind', Books::LEDGER_TABLE)) {
            $row['account_kind']   = $kind;
            $row['bank_name']      = $kind === 'bank' ? $this->nullStr($data['bank_name'] ?? null, 120) : null;
            $row['bank_branch']    = $kind === 'bank' ? $this->nullStr($data['bank_branch'] ?? null, 120) : null;
            $row['bank_account']   = $kind === 'bank' ? $this->nullStr($data['bank_account'] ?? null, 60) : null;
            $row['bank_ifsc']      = $kind === 'bank' ? ($bankIfsc !== '' ? $bankIfsc : null) : null;
            $row['upi_id']         = $kind === 'upi' ? $this->nullStr($upi, 120) : null;
            $row['upi_payee_name'] = $kind === 'upi' ? $this->nullStr($data['upi_payee_name'] ?? null, 160) : null;
            $row['tds_section']    = $kind === 'tds' ? $this->nullStr($tdsSection, 20) : null;
            $row['tds_rate']       = $kind === 'tds' ? $tdsRate : null;
            $row['pan']            = in_array($kind, ['tds', 'bank', 'upi'], true) ? ($pan !== '' ? $pan : null) : null;
            $row['notes']          = $this->nullStr($data['notes'] ?? null, 500);
        }

        if ($id) {
            $existing = $this->db->table(Books::LEDGER_TABLE)->where('id', $id)->get()->getRowArray();
            if ($existing === null) {
                return ['ok' => false, 'message' => 'Ledger not found.'];
            }
            if (! empty($existing['is_system'])) {
                // Keep system flag; allow detail updates.
                unset($row['is_system']);
            }
            $this->db->table(Books::LEDGER_TABLE)->where('id', $id)->update($row);
        } else {
            $row['created_at'] = $row['updated_at'];
            $row['is_system']  = 0;
            $this->db->table(Books::LEDGER_TABLE)->insert($row);
            $id = (int) $this->db->insertID();
        }

        return ['ok' => true, 'message' => 'Ledger saved.', 'id' => $id];
    }

    /** @param array<string,mixed> $r */
    private function detailSummary(array $r): string
    {
        $kind = (string) ($r['account_kind'] ?? 'general');
        if ($kind === 'bank') {
            $bits = array_filter([
                $r['bank_name'] ?? null,
                ! empty($r['bank_account']) ? 'A/c ' . $r['bank_account'] : null,
                $r['bank_ifsc'] ?? null,
            ]);

            return $bits !== [] ? implode(' · ', $bits) : 'Bank details pending';
        }
        if ($kind === 'upi') {
            return ! empty($r['upi_id']) ? (string) $r['upi_id'] : 'UPI ID pending';
        }
        if ($kind === 'tds') {
            $sec = (string) ($r['tds_section'] ?? '');
            $rate = $r['tds_rate'] !== null && $r['tds_rate'] !== '' ? rtrim(rtrim(number_format((float) $r['tds_rate'], 3, '.', ''), '0'), '.') . '%' : '';

            return trim($sec . ($rate !== '' ? ' @ ' . $rate : '')) ?: 'TDS setup pending';
        }
        if ($kind === 'cash') {
            return 'Cash in hand';
        }

        return (string) ($r['group_name'] ?? 'General');
    }

    private function nullStr(mixed $v, int $max): ?string
    {
        $s = trim((string) ($v ?? ''));
        if ($s === '') {
            return null;
        }

        return mb_substr($s, 0, $max);
    }
}
