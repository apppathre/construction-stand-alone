<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Measurement khata: progress logs with qty × rate = amount against work orders.
 */
class LaborKhataService
{
    private BaseConnection $db;
    private WorkProgressService $progress;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db       = $db ?? db_connect();
        $this->progress = new WorkProgressService($this->db);
    }

    /**
     * @param array{project_id?:int,contractor_id?:int,work_order_id?:int,from?:string,to?:string} $filters
     * @return array{rows:list<array<string,mixed>>,trial:array<string,float>}
     */
    public function listLogs(array $filters = []): array
    {
        $b = $this->db->table('work_progress_logs l')
            ->select('l.*, w.wo_number, w.unit AS wo_unit, w.rate AS wo_rate, w.work_description,
                c.name AS contractor_name, p.name AS project_name, p.code AS project_code,
                u.name AS verified_name, loc.name AS location_name')
            ->join('contractor_work_orders w', 'w.id = l.work_order_id')
            ->join('contractors c', 'c.id = w.contractor_id', 'left')
            ->join('projects p', 'p.id = w.project_id', 'left')
            ->join('users u', 'u.id = l.verified_by', 'left')
            ->join('locations loc', 'loc.id = l.location_id', 'left');
        if (! empty($filters['project_id'])) {
            $b->groupStart()
                ->where('l.project_id', (int) $filters['project_id'])
                ->orWhere('w.project_id', (int) $filters['project_id'])
                ->groupEnd();
        }
        if (! empty($filters['contractor_id'])) {
            $b->groupStart()
                ->where('l.contractor_id', (int) $filters['contractor_id'])
                ->orWhere('w.contractor_id', (int) $filters['contractor_id'])
                ->groupEnd();
        }
        if (! empty($filters['work_order_id'])) {
            $b->where('l.work_order_id', (int) $filters['work_order_id']);
        }
        if (! empty($filters['from'])) {
            $b->where('l.log_date >=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $b->where('l.log_date <=', $filters['to']);
        }
        $rows = $b->orderBy('l.log_date', 'DESC')->orderBy('l.id', 'DESC')->limit(500)->get()->getResultArray();

        $qty = $amt = 0.0;
        foreach ($rows as &$r) {
            $r['unit_code'] = $r['unit_code'] ?: ($r['wo_unit'] ?? '');
            $r['rate']      = (float) ($r['rate'] ?: ($r['wo_rate'] ?? 0));
            if ((float) $r['amount'] <= 0 && (float) $r['qty_completed'] > 0) {
                $r['amount'] = round((float) $r['qty_completed'] * (float) $r['rate'], 2);
            }
            $qty += (float) $r['qty_completed'];
            $amt += (float) $r['amount'];
            $r['photo_url'] = null;
            if (! empty($r['photo_path'])) {
                $r['photo_url'] = base_url('uploads/' . ltrim((string) $r['photo_path'], '/'));
            }
        }
        unset($r);

        $paid = $this->paidForFilters($filters);
        $trial = [
            'qty'     => round($qty, 3),
            'amount'  => round($amt, 2),
            'paid'    => $paid,
            'balance' => round($amt - $paid, 2),
        ];

        return ['rows' => $rows, 'trial' => $trial];
    }

    /** Unpaid khata amount for a work order (for bill default gross). Only APPROVED, non-zero-day rows. */
    public function unpaidKhataForWo(int $workOrderId): float
    {
        $b = $this->db->table('work_progress_logs')
            ->selectSum('amount', 'a')
            ->where('work_order_id', $workOrderId)
            ->where('approval_status', 'APPROVED');
        if ($this->db->fieldExists('no_work', 'work_progress_logs')) {
            $b->groupStart()->where('no_work', 0)->orWhere('no_work', null)->groupEnd();
        }
        $logged = (float) ($b->get()->getRow()->a ?? 0);
        // Fallback if amount not filled
        if ($logged <= 0) {
            $wo = $this->db->table('contractor_work_orders')->where('id', $workOrderId)->get()->getRow();
            $qb = $this->db->table('work_progress_logs')
                ->selectSum('qty_completed', 'q')
                ->where('work_order_id', $workOrderId)
                ->where('approval_status', 'APPROVED');
            if ($this->db->fieldExists('no_work', 'work_progress_logs')) {
                $qb->groupStart()->where('no_work', 0)->orWhere('no_work', null)->groupEnd();
            }
            $qty = (float) ($qb->get()->getRow()->q ?? 0);
            $logged = round($qty * (float) ($wo->rate ?? 0), 2);
        }
        $billed = (float) ($this->db->table('contractor_payments')
            ->selectSum('gross_amount', 'g')
            ->where('work_order_id', $workOrderId)
            ->whereIn('status', ['PENDING', 'PARTIAL', 'PAID'])
            ->get()->getRow()->g ?? 0);

        return max(0, round($logged - $billed, 2));
    }

    /**
     * @return array{ok:bool,message:string,id?:int,progress?:float}
     */
    public function saveLog(array $in, int $userId, ?UploadedFile $photo = null): array
    {
        $woId = (int) ($in['work_order_id'] ?? 0);
        $wo   = $this->db->table('contractor_work_orders')->where('id', $woId)->get()->getRow();
        if ($wo === null) {
            return ['ok' => false, 'message' => 'Select a work order.'];
        }

        $qty  = round((float) ($in['qty_completed'] ?? 0), 3);
        $rate = round((float) ($in['rate'] ?? $wo->rate ?? 0), 2);
        $unit = trim((string) ($in['unit_code'] ?? $wo->unit ?? 'Sq Ft')) ?: 'Sq Ft';
        if ($qty <= 0 && trim((string) ($in['completion_percent'] ?? '')) === '') {
            return ['ok' => false, 'message' => 'Enter quantity completed (e.g. Sq Ft) or completion %.'];
        }
        $amount = round($qty * $rate, 2);

        $in['qty_completed'] = $qty;
        $res = $this->progress->addLog($in, $userId, $photo);
        if (! ($res['ok'] ?? false) || empty($res['id'])) {
            return $res;
        }

        $upd = [
            'unit_code'     => $unit,
            'rate'          => $rate,
            'amount'        => $amount,
            'work_desc'     => trim((string) ($in['work_desc'] ?? '')) ?: null,
            'location_id'   => ! empty($in['location_id']) ? (int) $in['location_id'] : null,
            'project_id'    => (int) $wo->project_id,
            'contractor_id' => (int) $wo->contractor_id,
        ];
        $period = new LaborPeriodService($this->db);
        $status = $period->requiresApproval() ? 'SUBMITTED' : 'APPROVED';
        $upd['approval_status'] = $status;
        $upd['no_work']         = 0;
        $upd['created_by']      = $userId ?: null;
        if ($status === 'APPROVED') {
            $upd['approved_by'] = $userId ?: null;
            $upd['approved_at'] = date('Y-m-d H:i:s');
        }
        $this->db->table('work_progress_logs')->where('id', (int) $res['id'])->update($upd);
        $res['message'] = 'Khata day log saved. Amount ₹ ' . number_format($amount, 2) . '.';

        return $res;
    }

    /** @param array{project_id?:int,contractor_id?:int,work_order_id?:int,from?:string,to?:string} $filters */
    private function paidForFilters(array $filters): float
    {
        $b = $this->db->table('contractor_payments t')->selectSum('t.paid_amount', 'p');
        if (! empty($filters['project_id'])) {
            $b->where('t.project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['contractor_id'])) {
            $b->where('t.contractor_id', (int) $filters['contractor_id']);
        }
        if (! empty($filters['work_order_id'])) {
            $b->where('t.work_order_id', (int) $filters['work_order_id']);
        }
        if (! empty($filters['from'])) {
            $b->where('t.bill_date >=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $b->where('t.bill_date <=', $filters['to']);
        }

        return round((float) ($b->get()->getRow()->p ?? 0), 2);
    }
}
