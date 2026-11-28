<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Daily-wage muster + wage pay runs posting to money log.
 */
class LabourWageService
{
    private BaseConnection $db;
    private NumberSeriesService $numbers;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->numbers = new NumberSeriesService($this->db);
    }

    /**
     * @param list<array{labourer_id:int,present:string,ot_hours?:float,work_note?:string,day_rate?:float}> $rows
     */
    public function saveMuster(int $projectId, string $date, array $rows, int $userId, ?int $locationId = null): array
    {
        if ($projectId <= 0) {
            return ['ok' => false, 'message' => 'Select a project.'];
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['ok' => false, 'message' => 'Valid attend date required.'];
        }
        $now = date('Y-m-d H:i:s');
        $n   = 0;
        $this->db->transBegin();
        try {
            foreach ($rows as $row) {
                $lid = (int) ($row['labourer_id'] ?? 0);
                if ($lid <= 0) {
                    continue;
                }
                $present = strtoupper((string) ($row['present'] ?? 'N'));
                if (! in_array($present, ['Y', 'N', 'HALF'], true)) {
                    $present = 'N';
                }
                $lab = $this->db->table('labourers')->where('id', $lid)->get()->getRow();
                if (! $lab) {
                    continue;
                }
                $rate = round((float) ($row['day_rate'] ?? $lab->day_rate), 2);
                $days = $present === 'Y' ? 1.0 : ($present === 'HALF' ? 0.5 : 0.0);
                $amt  = round($days * $rate, 2);
                $data = [
                    'labourer_id' => $lid,
                    'project_id'  => $projectId,
                    'location_id' => $locationId,
                    'attend_date' => $date,
                    'present'     => $present,
                    'ot_hours'    => round((float) ($row['ot_hours'] ?? 0), 2),
                    'day_rate'    => $rate,
                    'amount'      => $amt,
                    'work_note'   => trim((string) ($row['work_note'] ?? '')) ?: null,
                    'created_by'  => $userId ?: null,
                    'created_at'  => $now,
                ];
                $exists = $this->db->table('labour_attendance')
                    ->where(['labourer_id' => $lid, 'attend_date' => $date, 'project_id' => $projectId])
                    ->get()->getRow();
                $status = (new LaborPeriodService($this->db))->requiresApproval() ? 'SUBMITTED' : 'APPROVED';
                $data['approval_status'] = $status;
                if ($status === 'APPROVED') {
                    $data['approved_by'] = $userId ?: null;
                    $data['approved_at'] = $now;
                }
                if ($exists) {
                    if (! empty($exists->wage_payment_id)) {
                        continue; // already paid — skip overwrite
                    }
                    if (($exists->approval_status ?? '') === 'APPROVED') {
                        continue; // locked
                    }
                    unset($data['created_at'], $data['created_by']);
                    $this->db->table('labour_attendance')->where('id', (int) $exists->id)->update($data);
                } else {
                    $this->db->table('labour_attendance')->insert($data);
                }
                $n++;
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => "Muster saved ({$n} row(s)).", 'count' => $n];
    }

    /**
     * @return array{rows:list<array>,trial:array<string,float|int>}
     */
    public function musterForDate(int $projectId, string $date): array
    {
        $labs = $this->db->table('labourers')
            ->where('is_active', 1)
            ->groupStart()
                ->where('project_id', $projectId)
                ->orWhere('project_id', null)
                ->orWhere('project_id', 0)
            ->groupEnd()
            ->orderBy('name')
            ->get()->getResultArray();
        $att = [];
        foreach ($this->db->table('labour_attendance')
            ->where(['project_id' => $projectId, 'attend_date' => $date])
            ->get()->getResult() as $a) {
            $att[(int) $a->labourer_id] = (array) $a;
        }
        $rows = [];
        $present = 0;
        $est = 0.0;
        foreach ($labs as $l) {
            $a = $att[(int) $l['id']] ?? null;
            $p = $a['present'] ?? 'N';
            $rate = (float) ($a['day_rate'] ?? $l['day_rate']);
            $amt = (float) ($a['amount'] ?? 0);
            if (! $a) {
                $amt = 0;
            }
            if ($p === 'Y' || $p === 'HALF') {
                $present++;
                $est += $amt > 0 ? $amt : ($p === 'HALF' ? $rate * 0.5 : $rate);
            }
            $rows[] = [
                'labourer_id'     => (int) $l['id'],
                'name'            => $l['name'],
                'pay_basis'       => $l['pay_basis'] ?? 'wage',
                'day_rate'        => $rate,
                'present'         => $p,
                'ot_hours'        => (float) ($a['ot_hours'] ?? 0),
                'work_note'       => $a['work_note'] ?? '',
                'amount'          => $amt,
                'approval_status' => $a['approval_status'] ?? '',
                'paid'            => ! empty($a['wage_payment_id']),
            ];
        }

        return [
            'rows'  => $rows,
            'trial' => ['headcount' => $present, 'estimated' => round($est, 2), 'workers' => count($rows)],
        ];
    }

    /**
     * Build draft wage payment from unpaid attendance in range.
     *
     * @return array{ok:bool,message?:string,id?:int,lines?:list<array>}
     */
    public function createPayFromMuster(int $projectId, string $from, string $to, int $userId): array
    {
        $b = $this->db->table('labour_attendance a')
            ->select('a.labourer_id, l.name, SUM(CASE WHEN a.present = \'Y\' THEN 1 WHEN a.present = \'HALF\' THEN 0.5 ELSE 0 END) AS days,
                AVG(a.day_rate) AS day_rate, SUM(a.amount) AS amount', false)
            ->join('labourers l', 'l.id = a.labourer_id')
            ->where('a.project_id', $projectId)
            ->where('a.attend_date >=', $from)
            ->where('a.attend_date <=', $to)
            ->where('a.wage_payment_id', null)
            ->whereIn('a.present', ['Y', 'HALF']);
        if ($this->db->fieldExists('approval_status', 'labour_attendance')) {
            $b->where('a.approval_status', 'APPROVED');
        }
        if ($this->db->fieldExists('pay_basis', 'labourers')) {
            $b->groupStart()
                ->where('l.pay_basis', 'wage')
                ->orWhere('l.pay_basis', null)
                ->orWhere('l.pay_basis', '')
                ->groupEnd();
        }
        $rows = $b->groupBy('a.labourer_id, l.name')
            ->having('SUM(CASE WHEN a.present = \'Y\' THEN 1 WHEN a.present = \'HALF\' THEN 0.5 ELSE 0 END) > 0', null, false)
            ->get()->getResultArray();
        if ($rows === []) {
            return ['ok' => false, 'message' => 'No unpaid present days in this range.'];
        }
        $total = 0.0;
        foreach ($rows as &$r) {
            $r['days']     = round((float) $r['days'], 2);
            $r['day_rate'] = round((float) $r['day_rate'], 2);
            $r['amount']   = round((float) $r['amount'], 2);
            if ($r['amount'] <= 0) {
                $r['amount'] = round($r['days'] * $r['day_rate'], 2);
            }
            $total += $r['amount'];
        }
        unset($r);

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $no = $this->numbers->nextNumber('LW');
            $this->db->table('labour_wage_payments')->insert([
                'pay_no'       => $no,
                'project_id'   => $projectId,
                'period_from'  => $from,
                'period_to'    => $to,
                'pay_date'     => date('Y-m-d'),
                'total_amount' => round($total, 2),
                'status'       => 'DRAFT',
                'narration'    => 'Wage muster ' . $from . ' to ' . $to,
                'created_by'   => $userId ?: null,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $id = (int) $this->db->insertID();
            foreach ($rows as $r) {
                $this->db->table('labour_wage_payment_lines')->insert([
                    'payment_id'  => $id,
                    'labourer_id' => (int) $r['labourer_id'],
                    'days'        => $r['days'],
                    'day_rate'    => $r['day_rate'],
                    'amount'      => $r['amount'],
                ]);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Draft wage pay ' . $no . ' created.', 'id' => $id, 'lines' => $rows];
    }

    public function getPayment(int $id): array
    {
        $h = $this->db->table('labour_wage_payments')->where('id', $id)->get()->getRowArray();
        if (! $h) {
            return ['ok' => false, 'message' => 'Wage payment not found.'];
        }
        $lines = $this->db->table('labour_wage_payment_lines ln')
            ->select('ln.*, l.name AS labourer_name')
            ->join('labourers l', 'l.id = ln.labourer_id', 'left')
            ->where('ln.payment_id', $id)
            ->get()->getResultArray();

        return ['ok' => true, 'header' => $h, 'lines' => $lines];
    }

    /** @return list<array<string,mixed>> */
    public function listPayments(?int $projectId = null): array
    {
        $b = $this->db->table('labour_wage_payments t')
            ->select('t.*, p.name AS project_name')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->orderBy('t.pay_date', 'DESC')->orderBy('t.id', 'DESC');
        if ($projectId) {
            $b->where('t.project_id', $projectId);
        }

        return $b->limit(200)->get()->getResultArray();
    }

    public function confirmPay(int $id, int $cashLedgerId, int $userId): array
    {
        $got = $this->getPayment($id);
        if (! ($got['ok'] ?? false)) {
            return $got;
        }
        $h = $got['header'];
        if (($h['status'] ?? '') === 'POSTED') {
            return ['ok' => false, 'message' => 'Already posted.'];
        }
        if ($cashLedgerId <= 0) {
            return ['ok' => false, 'message' => 'Choose cash / bank ledger.'];
        }
        $amount = (float) $h['total_amount'];
        if ($amount <= 0) {
            return ['ok' => false, 'message' => 'Nothing to pay.'];
        }
        $wageLedger = $this->systemLedgerId('WAGE');
        if ($wageLedger <= 0) {
            return ['ok' => false, 'message' => 'Wage expense ledger missing. Run construction:upgrade-acl.'];
        }

        $pay = new LaborPaymentService($this->db);
        $this->db->transBegin();
        try {
            $entry = $pay->recordPayment([
                'pay_date'        => (string) $h['pay_date'],
                'amount'          => $amount,
                'mode'            => 'cash',
                'cash_ledger_id'  => $cashLedgerId,
                'party_ledger_id' => $wageLedger,
                'source_type'     => 'LW',
                'source_id'       => $id,
                'narration'       => 'Labour wages ' . $h['pay_no'],
            ], $userId, false);

            $this->db->table('labour_wage_payments')->where('id', $id)->update([
                'status'         => 'POSTED',
                'cash_ledger_id' => $cashLedgerId,
                'acc_voucher_id' => $entry['acc_voucher_id'] ?? null,
                'updated_at'     => date('Y-m-d H:i:s'),
            ]);
            // Mark attendance rows as paid
            $this->db->table('labour_attendance')
                ->where('project_id', (int) $h['project_id'])
                ->where('attend_date >=', $h['period_from'])
                ->where('attend_date <=', $h['period_to'])
                ->where('wage_payment_id', null)
                ->whereIn('present', ['Y', 'HALF'])
                ->update(['wage_payment_id' => $id]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Wage payment posted to accounts.', 'id' => $id];
    }

    private function systemLedgerId(string $code): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)->where('code', $code)->get()->getRow();

        return $row ? (int) $row->id : 0;
    }
}
