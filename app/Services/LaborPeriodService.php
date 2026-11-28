<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use DateTimeImmutable;

/**
 * Cadence periods, zero-day packs, submit/approve for khata (+ muster status helpers).
 */
class LaborPeriodService
{
    public const CADENCE_DAILY = 'daily';
    public const CADENCE_2D    = 'every_2_days';
    public const CADENCE_WEEK  = 'weekly';

    private BaseConnection $db;
    private OrgSpecService $specs;
    private LaborKhataService $khata;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? db_connect();
        $this->specs = new OrgSpecService();
        $this->khata = new LaborKhataService($this->db);
    }

    public function cadence(): string
    {
        $c = (string) $this->specs->get('labor_submit_cadence', self::CADENCE_DAILY);
        if (! in_array($c, [self::CADENCE_DAILY, self::CADENCE_2D, self::CADENCE_WEEK], true)) {
            return self::CADENCE_DAILY;
        }

        return $c;
    }

    public function requiresApproval(): bool
    {
        return $this->specs->bool('labor_requires_approval', true);
    }

    /**
     * @return array{period_key:string,dates:list<string>,from:string,to:string}
     */
    public function resolvePeriod(string $startDate, ?string $cadence = null): array
    {
        $cadence = $cadence ?: $this->cadence();
        $start   = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        if (! $start || $start->format('Y-m-d') !== $startDate) {
            throw new \InvalidArgumentException('Invalid period start date.');
        }

        if ($cadence === self::CADENCE_WEEK) {
            // Monday of week containing start
            $dow = (int) $start->format('N'); // 1=Mon
            $mon = $start->modify('-' . ($dow - 1) . ' days');
            $sun = $mon->modify('+6 days');
            $dates = [];
            for ($d = $mon; $d <= $sun; $d = $d->modify('+1 day')) {
                $dates[] = $d->format('Y-m-d');
            }
            $key = $mon->format('o') . '-W' . $mon->format('W');

            return ['period_key' => $key, 'dates' => $dates, 'from' => $mon->format('Y-m-d'), 'to' => $sun->format('Y-m-d')];
        }

        if ($cadence === self::CADENCE_2D) {
            $next = $start->modify('+1 day');
            $key  = $start->format('Y-m-d') . '_2d';

            return [
                'period_key' => $key,
                'dates'      => [$start->format('Y-m-d'), $next->format('Y-m-d')],
                'from'       => $start->format('Y-m-d'),
                'to'         => $next->format('Y-m-d'),
            ];
        }

        // daily
        $key = $start->format('Y-m-d');

        return [
            'period_key' => $key,
            'dates'      => [$start->format('Y-m-d')],
            'from'       => $key,
            'to'         => $key,
        ];
    }

    /**
     * Save period pack: work lines and/or no_work days, then optionally submit.
     *
     * @param array{
     *   project_id:int,contractor_id:int,start_date:string,submit?:bool,
     *   days:list<array{date:string,no_work?:bool,lines?:list<array>}>
     * } $payload
     * @return array{ok:bool,message:string,period_key?:string}
     */
    public function savePeriodPack(array $payload, int $userId, ?UploadedFile $photo = null): array
    {
        $projectId    = (int) ($payload['project_id'] ?? 0);
        $contractorId = (int) ($payload['contractor_id'] ?? 0);
        $start        = (string) ($payload['start_date'] ?? '');
        $submit       = ! empty($payload['submit']);
        if ($projectId <= 0 || $contractorId <= 0) {
            return ['ok' => false, 'message' => 'Project and contractor are required.'];
        }
        try {
            $period = $this->resolvePeriod($start);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $daysIn = $payload['days'] ?? [];
        if (! is_array($daysIn)) {
            $daysIn = [];
        }
        $byDate = [];
        foreach ($daysIn as $day) {
            $d = (string) ($day['date'] ?? '');
            if ($d !== '') {
                $byDate[$d] = $day;
            }
        }

        // Completeness when submitting
        if ($submit) {
            foreach ($period['dates'] as $d) {
                $day = $byDate[$d] ?? null;
                if ($day === null) {
                    return ['ok' => false, 'message' => "Mark work or No work for {$d}."];
                }
                $noWork = ! empty($day['no_work']);
                $lines  = $day['lines'] ?? [];
                if (! $noWork && (! is_array($lines) || $lines === [])) {
                    // allow if DB already has rows for that day in this period? still require payload
                    return ['ok' => false, 'message' => "Mark work or No work for {$d}."];
                }
            }
        }

        $status = $this->requiresApproval()
            ? ($submit ? 'SUBMITTED' : 'DRAFT')
            : 'APPROVED';
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            // Remove editable prior rows for this period+contractor+project (DRAFT/REJECTED/SUBMITTED only)
            $this->db->table('work_progress_logs')
                ->where([
                    'period_key'    => $period['period_key'],
                    'contractor_id' => $contractorId,
                    'project_id'    => $projectId,
                ])
                ->whereIn('approval_status', ['DRAFT', 'REJECTED', 'SUBMITTED'])
                ->delete();

            foreach ($period['dates'] as $d) {
                $day = $byDate[$d] ?? null;
                if ($day === null) {
                    continue;
                }
                if (! empty($day['no_work'])) {
                    // Need a WO for FK — use first active WO for contractor+project
                    $wo = $this->db->table('contractor_work_orders')
                        ->where(['contractor_id' => $contractorId, 'project_id' => $projectId])
                        ->orderBy('id', 'DESC')->get()->getRow();
                    if (! $wo) {
                        throw new \RuntimeException('No work order for this contractor/project to record No work.');
                    }
                    $this->db->table('work_progress_logs')->insert([
                        'work_order_id'      => (int) $wo->id,
                        'project_id'         => $projectId,
                        'contractor_id'      => $contractorId,
                        'log_date'           => $d,
                        'qty_completed'      => 0,
                        'unit_code'          => $wo->unit ?: 'Sq Ft',
                        'rate'               => 0,
                        'amount'             => 0,
                        'completion_percent' => 0,
                        'work_desc'          => 'No work',
                        'no_work'            => 1,
                        'period_key'         => $period['period_key'],
                        'approval_status'    => $status,
                        'approved_by'        => $status === 'APPROVED' ? ($userId ?: null) : null,
                        'approved_at'        => $status === 'APPROVED' ? $now : null,
                        'created_by'         => $userId ?: null,
                        'created_at'         => $now,
                        'remarks'            => 'No work',
                    ]);
                    continue;
                }
                foreach ($day['lines'] ?? [] as $line) {
                    $woId = (int) ($line['work_order_id'] ?? 0);
                    $qty  = round((float) ($line['qty_completed'] ?? 0), 3);
                    if ($woId <= 0 || $qty <= 0) {
                        continue;
                    }
                    $in = [
                        'work_order_id'       => $woId,
                        'log_date'            => $d,
                        'qty_completed'       => $qty,
                        'rate'                => $line['rate'] ?? null,
                        'unit_code'           => $line['unit_code'] ?? null,
                        'work_desc'           => $line['work_desc'] ?? null,
                        'remarks'             => $line['remarks'] ?? null,
                        'completion_percent'  => $line['completion_percent'] ?? '',
                    ];
                    $res = $this->khata->saveLog($in, $userId, null);
                    if (! ($res['ok'] ?? false) || empty($res['id'])) {
                        throw new \RuntimeException($res['message'] ?? 'Could not save work line.');
                    }
                    $upd = [
                        'period_key'      => $period['period_key'],
                        'no_work'         => 0,
                        'approval_status' => $status,
                        'created_by'      => $userId ?: null,
                        'contractor_id'   => $contractorId,
                        'project_id'      => $projectId,
                    ];
                    if ($status === 'APPROVED') {
                        $upd['approved_by'] = $userId ?: null;
                        $upd['approved_at'] = $now;
                    }
                    $this->db->table('work_progress_logs')->where('id', (int) $res['id'])->update($upd);
                }
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $msg = $submit
            ? ($this->requiresApproval() ? 'Period submitted for approval.' : 'Period saved and auto-approved.')
            : 'Period draft saved.';

        return ['ok' => true, 'message' => $msg, 'period_key' => $period['period_key']];
    }

    /** @return array{ok:bool,message:string} */
    public function setPackStatus(string $periodKey, int $contractorId, string $status, int $userId, ?string $reason = null): array
    {
        $status = strtoupper($status);
        if (! in_array($status, ['APPROVED', 'REJECTED', 'SUBMITTED'], true)) {
            return ['ok' => false, 'message' => 'Invalid status.'];
        }
        $now = date('Y-m-d H:i:s');
        $upd = [
            'approval_status' => $status,
            'reject_reason'   => $status === 'REJECTED' ? (trim((string) $reason) ?: 'Rejected') : null,
        ];
        if ($status === 'APPROVED') {
            $upd['approved_by'] = $userId ?: null;
            $upd['approved_at'] = $now;
        }
        $this->db->table('work_progress_logs')
            ->where(['period_key' => $periodKey, 'contractor_id' => $contractorId])
            ->whereIn('approval_status', ['SUBMITTED', 'REJECTED', 'DRAFT', 'APPROVED'])
            ->update($upd);

        return ['ok' => true, 'message' => 'Period marked ' . $status . '.'];
    }

    /** Approve/reject muster rows for project+date (or period_key). */
    public function setMusterStatus(int $projectId, string $date, string $status, int $userId, ?string $reason = null): array
    {
        $status = strtoupper($status);
        if (! in_array($status, ['APPROVED', 'REJECTED', 'SUBMITTED'], true)) {
            return ['ok' => false, 'message' => 'Invalid status.'];
        }
        $now = date('Y-m-d H:i:s');
        $upd = [
            'approval_status' => $status,
            'reject_reason'   => $status === 'REJECTED' ? (trim((string) $reason) ?: 'Rejected') : null,
        ];
        if ($status === 'APPROVED') {
            $upd['approved_by'] = $userId ?: null;
            $upd['approved_at'] = $now;
        }
        $this->db->table('labour_attendance')
            ->where(['project_id' => $projectId, 'attend_date' => $date])
            ->update($upd);

        return ['ok' => true, 'message' => 'Muster ' . $status . '.'];
    }
}
