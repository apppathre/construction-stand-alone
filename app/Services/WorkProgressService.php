<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Work progress logs against contractor work orders.
 * Progress % = qty completed / allocated qty when the work order has an allocated qty and qty was logged,
 * otherwise the latest logged completion %.
 */
class WorkProgressService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @param list<int> $workOrderIds
     * @return array<int,float>
     */
    public function progressMap(array $workOrderIds): array
    {
        $map = [];
        if ($workOrderIds === []) {
            return $map;
        }
        $orders = $this->db->table('contractor_work_orders')->select('id, allocated_qty')->whereIn('id', $workOrderIds)->get()->getResult();
        $sums   = [];
        foreach ($this->db->table('work_progress_logs')->select('work_order_id, SUM(qty_completed) AS q')
            ->whereIn('work_order_id', $workOrderIds)->groupBy('work_order_id')->get()->getResult() as $s) {
            $sums[(int) $s->work_order_id] = (float) $s->q;
        }
        $latest = [];
        foreach ($this->db->query(
            'SELECT l.work_order_id, l.completion_percent FROM work_progress_logs l
             INNER JOIN (SELECT work_order_id, MAX(id) AS mid FROM work_progress_logs
                         WHERE work_order_id IN (' . implode(',', array_map('intval', $workOrderIds)) . ') GROUP BY work_order_id) x
                ON x.mid = l.id'
        )->getResult() as $l) {
            $latest[(int) $l->work_order_id] = (float) $l->completion_percent;
        }

        foreach ($orders as $o) {
            $id    = (int) $o->id;
            $alloc = (float) $o->allocated_qty;
            $qty   = $sums[$id] ?? 0.0;
            if ($alloc > 0 && $qty > 0) {
                $map[$id] = min(100.0, round($qty / $alloc * 100, 2));
            } else {
                $map[$id] = min(100.0, $latest[$id] ?? 0.0);
            }
        }

        return $map;
    }

    public function progressFor(int $workOrderId): float
    {
        return $this->progressMap([$workOrderId])[$workOrderId] ?? 0.0;
    }

    /**
     * @return array{ok:bool,message:string,id?:int,progress?:float}
     */
    public function addLog(array $in, int $userId, ?UploadedFile $photo = null): array
    {
        $woId = (int) ($in['work_order_id'] ?? 0);
        $wo   = $this->db->table('contractor_work_orders')->where('id', $woId)->get()->getRow();
        if ($wo === null) {
            return ['ok' => false, 'message' => 'Select a work order.'];
        }
        $date = (string) ($in['log_date'] ?? '');
        $d    = \DateTime::createFromFormat('Y-m-d', $date);
        if (! $d || $d->format('Y-m-d') !== $date) {
            return ['ok' => false, 'message' => 'Enter a valid log date.'];
        }

        $qtyRaw = trim((string) ($in['qty_completed'] ?? ''));
        $pctRaw = trim((string) ($in['completion_percent'] ?? ''));
        if (($qtyRaw !== '' && ! is_numeric($qtyRaw)) || ($pctRaw !== '' && ! is_numeric($pctRaw))) {
            return ['ok' => false, 'message' => 'Quantity and percentage must be numbers.'];
        }
        $qty = $qtyRaw === '' ? 0.0 : round((float) $qtyRaw, 3);
        if ($qty < 0) {
            return ['ok' => false, 'message' => 'Quantity cannot be negative.'];
        }
        if ($qty <= 0 && $pctRaw === '') {
            return ['ok' => false, 'message' => 'Enter the quantity completed or the completion %.'];
        }

        if ($pctRaw !== '') {
            $pct = (float) $pctRaw;
        } else {
            $prev = (float) ($this->db->table('work_progress_logs')->selectSum('qty_completed', 's')->where('work_order_id', $woId)->get()->getRow()->s ?? 0);
            $pct  = (float) $wo->allocated_qty > 0 ? ($prev + $qty) / (float) $wo->allocated_qty * 100 : 0;
        }
        if ($pct < 0 || $pct > 100.0001) {
            return ['ok' => false, 'message' => 'Completion % must be between 0 and 100.'];
        }
        $pct = round(min(100, $pct), 2);

        $this->db->transBegin();
        try {
            $this->db->table('work_progress_logs')->insert([
                'work_order_id'      => $woId,
                'log_date'           => $date,
                'qty_completed'      => $qty,
                'completion_percent' => $pct,
                'verified_by'        => ! empty($in['verified_by']) ? (int) $in['verified_by'] : null,
                'remarks'            => trim((string) ($in['remarks'] ?? '')) ?: null,
                'created_at'         => date('Y-m-d H:i:s'),
            ]);
            $logId = (int) $this->db->insertID();

            if ($photo !== null && $photo->getError() !== UPLOAD_ERR_NO_FILE) {
                $res = (new DocumentAttachService($this->db))->store('WP', $logId, $photo, $userId ?: null);
                if (! $res['ok']) {
                    throw new \RuntimeException($res['message']);
                }
                $this->db->table('work_progress_logs')->where('id', $logId)->update(['photo_path' => $res['attachment']['file_name']]);
            }

            $progress = $this->syncWorkOrder($woId);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e instanceof \RuntimeException ? $e->getMessage() : 'Could not save the progress log.'];
        }

        return ['ok' => true, 'message' => 'Progress logged. Work order is now ' . rtrim(rtrim(number_format($progress, 2), '0'), '.') . '% complete.', 'id' => $logId, 'progress' => $progress];
    }

    public function deleteLog(int $logId): array
    {
        $log = $this->db->table('work_progress_logs')->where('id', $logId)->get()->getRow();
        if ($log === null) {
            return ['ok' => false, 'message' => 'Log not found.'];
        }
        $attach = new DocumentAttachService($this->db);
        foreach ($attach->listFor('WP', $logId) as $a) {
            $attach->delete((int) $a['id'], 'WP', $logId);
        }
        $this->db->table('work_progress_logs')->where('id', $logId)->delete();
        $this->syncWorkOrder((int) $log->work_order_id);

        return ['ok' => true, 'message' => 'Progress log deleted.'];
    }

    /** Update work-order status from its progress; returns the progress %. */
    public function syncWorkOrder(int $woId): float
    {
        $progress = $this->progressFor($woId);
        $wo       = $this->db->table('contractor_work_orders')->where('id', $woId)->get()->getRow();
        if ($wo === null) {
            return $progress;
        }
        $status = (string) $wo->status;
        if ($progress >= 100) {
            $status = 'COMPLETED';
        } elseif ($progress > 0 && in_array($status, ['OPEN', 'COMPLETED'], true)) {
            $status = 'IN_PROGRESS';
        } elseif ($progress <= 0 && $status === 'COMPLETED') {
            $status = 'OPEN';
        }
        if ($status !== (string) $wo->status) {
            $this->db->table('contractor_work_orders')->where('id', $woId)
                ->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        return $progress;
    }
}
