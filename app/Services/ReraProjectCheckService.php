<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Per-project RERA document checklist + soft Collect → Submit → Accepted/Rejected flow.
 */
class ReraProjectCheckService
{
    public const STATUSES = [
        'MISSING'   => 'Missing',
        'COLLECTED' => 'Collected',
        'SUBMITTED' => 'Submitted',
        'ACCEPTED'  => 'Accepted',
        'REJECTED'  => 'Rejected',
        'NA'        => 'N/A',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Ensure every active doc type has a row for the project.
     *
     * @return list<array<string,mixed>>
     */
    public function ensureChecklist(int $projectId): array
    {
        if ($projectId <= 0 || ! $this->db->tableExists('project_rera_docs') || ! $this->db->tableExists('rera_doc_types')) {
            return [];
        }
        $types = $this->db->table('rera_doc_types')
            ->where('is_active', 1)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get()->getResultArray();
        $now = date('Y-m-d H:i:s');
        foreach ($types as $t) {
            $exists = $this->db->table('project_rera_docs')
                ->where(['project_id' => $projectId, 'doc_type_id' => (int) $t['id']])
                ->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $this->db->table('project_rera_docs')->insert([
                'project_id'  => $projectId,
                'doc_type_id' => (int) $t['id'],
                'status'      => 'MISSING',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }

        return $this->checklist($projectId);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function checklist(int $projectId): array
    {
        if ($projectId <= 0) {
            return [];
        }
        $rows = $this->db->table('project_rera_docs d')
            ->select('d.*, t.code AS type_code, t.label AS type_label, t.category, t.is_required, t.sort_order')
            ->join('rera_doc_types t', 't.id = d.doc_type_id', 'left')
            ->where('d.project_id', $projectId)
            ->orderBy('t.sort_order', 'asc')
            ->orderBy('d.id', 'asc')
            ->get()->getResultArray();

        $attach = new DocumentAttachService($this->db);
        foreach ($rows as &$row) {
            $row['attachments'] = $attach->listFor('RERA', (int) $row['id']);
            $row['attach_count'] = count($row['attachments']);
            $row['status_label'] = self::STATUSES[$row['status']] ?? $row['status'];
            $row['is_required'] = (int) ($row['is_required'] ?? 0);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array{required:int,collected:int,submitted:int,accepted:int,pending:int}
     */
    public function progress(int $projectId): array
    {
        $rows = $this->checklist($projectId);
        $out  = ['required' => 0, 'collected' => 0, 'submitted' => 0, 'accepted' => 0, 'pending' => 0];
        foreach ($rows as $r) {
            if ((int) $r['is_required'] !== 1) {
                continue;
            }
            $out['required']++;
            $st = (string) $r['status'];
            if (in_array($st, ['COLLECTED', 'SUBMITTED', 'ACCEPTED'], true)) {
                $out['collected']++;
            }
            if (in_array($st, ['SUBMITTED', 'ACCEPTED'], true)) {
                $out['submitted']++;
            }
            if ($st === 'ACCEPTED') {
                $out['accepted']++;
            }
            if (! in_array($st, ['ACCEPTED', 'NA'], true)) {
                $out['pending']++;
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string,row?:array<string,mixed>}
     */
    public function saveRow(array $post, ?UploadedFile $file = null, ?int $userId = null): array
    {
        $id = (int) ($post['id'] ?? 0);
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Document row is required.'];
        }
        $row = $this->db->table('project_rera_docs')->where('id', $id)->get()->getRowArray();
        if ($row === null) {
            return ['ok' => false, 'message' => 'Document row not found.'];
        }

        $status = strtoupper(trim((string) ($post['status'] ?? $row['status'])));
        if (! isset(self::STATUSES[$status])) {
            return ['ok' => false, 'message' => 'Invalid status.'];
        }

        $update = [
            'status'           => $status,
            'doc_ref_no'       => $this->nullStr($post['doc_ref_no'] ?? null, 120),
            'doc_date'         => $this->nullDate($post['doc_date'] ?? null),
            'submitted_on'     => $this->nullDate($post['submitted_on'] ?? null),
            'authority_remark' => $this->nullStr($post['authority_remark'] ?? null, 500),
            'internal_note'    => $this->nullStr($post['internal_note'] ?? null, 500),
            'updated_at'       => date('Y-m-d H:i:s'),
        ];
        if ($status === 'SUBMITTED' && empty($update['submitted_on'])) {
            $update['submitted_on'] = date('Y-m-d');
        }
        if ($status === 'COLLECTED' && $row['status'] === 'MISSING' && $file === null) {
            // Allow status-only collect without file when note/ref present; attach optional.
        }

        $this->db->table('project_rera_docs')->where('id', $id)->update($update);

        if ($file !== null && $file->isValid() && ! $file->hasMoved()) {
            $res = (new DocumentAttachService($this->db))->store('RERA', $id, $file, $userId);
            if (! ($res['ok'] ?? false)) {
                return ['ok' => false, 'message' => $res['message'] ?? 'Could not save attachment.'];
            }
            if ($status === 'MISSING') {
                $this->db->table('project_rera_docs')->where('id', $id)->update([
                    'status'     => 'COLLECTED',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        $list = $this->checklist((int) $row['project_id']);
        $fresh = null;
        foreach ($list as $item) {
            if ((int) $item['id'] === $id) {
                $fresh = $item;
                break;
            }
        }

        return ['ok' => true, 'message' => 'Document updated.', 'row' => $fresh];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function removeAttachment(int $attachmentId, int $docId): array
    {
        $ok = (new DocumentAttachService($this->db))->delete($attachmentId, 'RERA', $docId);

        return $ok
            ? ['ok' => true, 'message' => 'Attachment removed.']
            : ['ok' => false, 'message' => 'Attachment not found.'];
    }

    private function nullStr(mixed $v, int $max): ?string
    {
        $s = trim((string) ($v ?? ''));
        if ($s === '') {
            return null;
        }

        return mb_substr($s, 0, $max);
    }

    private function nullDate(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));
        if ($s === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return null;
        }

        return $s;
    }
}
