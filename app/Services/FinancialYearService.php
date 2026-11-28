<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class FinancialYearService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ready(): bool
    {
        return $this->db->tableExists('financial_years');
    }

    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        if (! $this->ready()) {
            return [];
        }

        return $this->db->table('financial_years')->orderBy('start_date', 'DESC')->get()->getResultArray();
    }

    public function get(int $id): ?array
    {
        if ($id <= 0 || ! $this->ready()) {
            return null;
        }
        $row = $this->db->table('financial_years')->where('id', $id)->get()->getRowArray();

        return $row ?: null;
    }

    public function active(): ?array
    {
        if (! $this->ready()) {
            return null;
        }
        $row = $this->db->table('financial_years')->where('is_active', 1)->orderBy('id', 'DESC')->get()->getRowArray();

        return $row ?: null;
    }

    public function activeId(): int
    {
        $a = $this->active();

        return $a ? (int) $a['id'] : 0;
    }

    /**
     * Clamp a date range to the active FY when no explicit from/to given.
     *
     * @return array{from:string,to:string,fy:?array<string,mixed>}
     */
    public function reportRange(?string $from = null, ?string $to = null): array
    {
        $fy = $this->active();
        if ($from && $to) {
            return ['from' => $from, 'to' => $to, 'fy' => $fy];
        }
        if ($fy) {
            return [
                'from' => (string) $fy['start_date'],
                'to'   => (string) $fy['end_date'],
                'fy'   => $fy,
            ];
        }
        $y = date('Y');

        return ['from' => $y . '-04-01', 'to' => date('Y-m-d'), 'fy' => null];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{ok:bool,message:string,id?:int}
     */
    public function save(array $data, ?int $id = null): array
    {
        $name  = trim((string) ($data['name'] ?? ''));
        $start = trim((string) ($data['start_date'] ?? ''));
        $end   = trim((string) ($data['end_date'] ?? ''));
        if ($name === '' || $start === '' || $end === '') {
            return ['ok' => false, 'message' => 'Name, start and end dates are required.'];
        }
        if ($end < $start) {
            return ['ok' => false, 'message' => 'End date must be on or after start date.'];
        }
        $now = date('Y-m-d H:i:s');
        $row = [
            'name'       => $name,
            'start_date' => $start,
            'end_date'   => $end,
            'updated_at' => $now,
        ];
        if ($id) {
            $existing = $this->get($id);
            if (! $existing) {
                return ['ok' => false, 'message' => 'Financial year not found.'];
            }
            $this->db->table('financial_years')->where('id', $id)->update($row);
        } else {
            $row['is_active']  = 0;
            $row['created_at'] = $now;
            $this->db->table('financial_years')->insert($row);
            $id = (int) $this->db->insertID();
        }

        $activate = ! empty($data['is_active']) && (string) $data['is_active'] !== '0';
        $autoSeed = ! isset($data['auto_seed']) || (string) $data['auto_seed'] !== '0';
        if ($activate) {
            $this->activate($id, $autoSeed);
        } elseif ($autoSeed) {
            (new TransactionMasterService($this->db))->seedMissing($id);
        }

        return ['ok' => true, 'message' => 'Financial year saved.', 'id' => $id];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function activate(int $id, bool $autoSeed = true): array
    {
        $fy = $this->get($id);
        if (! $fy) {
            return ['ok' => false, 'message' => 'Financial year not found.'];
        }
        $this->db->table('financial_years')->update(['is_active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->db->table('financial_years')->where('id', $id)->update([
            'is_active'  => 1,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if ($autoSeed) {
            $n = (new TransactionMasterService($this->db))->seedMissing($id);
            return ['ok' => true, 'message' => 'Financial year activated. Seeded ' . $n . ' series.'];
        }

        return ['ok' => true, 'message' => 'Financial year activated.'];
    }

    /**
     * Create next Indian FY from the latest year and optionally activate + seed.
     *
     * @return array{ok:bool,message:string,id?:int}
     */
    public function createNext(bool $activate = true): array
    {
        $last = $this->db->table('financial_years')->orderBy('end_date', 'DESC')->get()->getRowArray();
        if ($last) {
            $start = date('Y-m-d', strtotime((string) $last['end_date'] . ' +1 day'));
            $endY  = (int) date('Y', strtotime($start)) + 1;
            $end   = sprintf('%04d-03-31', $endY);
            $name  = date('Y', strtotime($start)) . '-' . substr((string) $endY, -2);
        } else {
            return $this->save([
                'name'       => date('Y') . '-' . substr((string) (date('Y') + 1), -2),
                'start_date' => date('Y') . '-04-01',
                'end_date'   => (date('Y') + 1) . '-03-31',
                'is_active'  => $activate ? '1' : '0',
                'auto_seed'  => '1',
            ]);
        }

        return $this->save([
            'name'       => $name,
            'start_date' => $start,
            'end_date'   => $end,
            'is_active'  => $activate ? '1' : '0',
            'auto_seed'  => '1',
        ]);
    }
}
