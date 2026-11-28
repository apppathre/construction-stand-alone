<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Per-flat unit inventory + allotment / sale register (book no. + dates).
 */
class ProjectUnitBookService
{
    public const UNIT_STATUSES = [
        'AVAILABLE'  => 'Available',
        'BOOKED'     => 'Booked',
        'ALLOTTED'   => 'Allotted',
        'REGISTERED' => 'Registered',
        'CANCELLED'  => 'Cancelled',
    ];

    public const ALLOT_STATUSES = [
        'BOOKED'     => 'Booked',
        'ALLOTTED'   => 'Allotted',
        'REGISTERED' => 'Registered',
        'CANCELLED'  => 'Cancelled',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function units(int $projectId): array
    {
        if ($projectId <= 0 || ! $this->db->tableExists('project_units')) {
            return [];
        }
        $rows = $this->db->table('project_units u')
            ->select('u.*, t.unit_label AS type_label, a.buyer_name, a.buyer_phone, a.buyer_email, a.agreement_no, a.agreement_date, a.allotment_date, a.register_book_no, a.register_entry_no, a.register_entry_date, a.consideration_amount, a.notes AS allotment_notes, a.id AS allotment_id')
            ->join('project_unit_types t', 't.id = u.unit_type_id', 'left')
            ->join('project_unit_allotments a', 'a.project_unit_id = u.id AND a.is_current = 1', 'left')
            ->where('u.project_id', $projectId)
            ->orderBy('u.sort_order', 'asc')
            ->orderBy('u.wing_tower', 'asc')
            ->orderBy('u.floor_no', 'asc')
            ->orderBy('u.unit_no', 'asc')
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $r['status_label'] = self::UNIT_STATUSES[$r['status']] ?? $r['status'];
        }
        unset($r);

        return $rows;
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string,id?:int}
     */
    public function saveUnit(array $post): array
    {
        $projectId = (int) ($post['project_id'] ?? 0);
        $id        = (int) ($post['id'] ?? 0);
        if ($projectId <= 0) {
            return ['ok' => false, 'message' => 'Project is required.'];
        }
        $unitNo = trim((string) ($post['unit_no'] ?? ''));
        if ($unitNo === '') {
            return ['ok' => false, 'message' => 'Unit / flat no. is required.'];
        }

        $status = strtoupper(trim((string) ($post['status'] ?? 'AVAILABLE')));
        if (! isset(self::UNIT_STATUSES[$status])) {
            $status = 'AVAILABLE';
        }

        $data = [
            'project_id'    => $projectId,
            'unit_type_id'  => ((int) ($post['unit_type_id'] ?? 0)) ?: null,
            'wing_tower'    => $this->nullStr($post['wing_tower'] ?? null, 80),
            'floor_no'      => $this->nullStr($post['floor_no'] ?? null, 40),
            'unit_no'       => mb_substr($unitNo, 0, 80),
            'carpet_sqft'   => $this->nullDec($post['carpet_sqft'] ?? null),
            'built_up_sqft' => $this->nullDec($post['built_up_sqft'] ?? null),
            'status'        => $status,
            'sort_order'    => (int) ($post['sort_order'] ?? 0),
            'updated_at'    => date('Y-m-d H:i:s'),
        ];

        $q = $this->db->table('project_units')
            ->where('project_id', $projectId)
            ->where('unit_no', $data['unit_no']);
        if ($data['wing_tower'] === null) {
            $q->groupStart()->where('wing_tower', null)->orWhere('wing_tower', '')->groupEnd();
        } else {
            $q->where('wing_tower', $data['wing_tower']);
        }
        if ($id > 0) {
            $q->where('id !=', $id);
        }
        if ($q->countAllResults() > 0) {
            return ['ok' => false, 'message' => 'Unit "' . $data['unit_no'] . '" already exists for this wing/tower.'];
        }

        if ($id > 0) {
            $exists = $this->db->table('project_units')->where('id', $id)->where('project_id', $projectId)->countAllResults();
            if ($exists < 1) {
                return ['ok' => false, 'message' => 'Unit not found.'];
            }
            $this->db->table('project_units')->where('id', $id)->update($data);

            return ['ok' => true, 'message' => 'Unit updated.', 'id' => $id];
        }

        $data['created_at'] = date('Y-m-d H:i:s');
        $this->db->table('project_units')->insert($data);

        return ['ok' => true, 'message' => 'Unit added.', 'id' => (int) $this->db->insertID()];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function deleteUnit(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Unit id required.'];
        }
        $this->db->table('project_unit_allotments')->where('project_unit_id', $id)->delete();
        $this->db->table('project_units')->where('id', $id)->delete();

        return ['ok' => true, 'message' => 'Unit removed.'];
    }

    /**
     * Generate placeholder units from project_unit_types counts (editable afterwards).
     *
     * @return array{ok:bool,message:string,added?:int}
     */
    public function generateFromMix(int $projectId): array
    {
        if ($projectId <= 0) {
            return ['ok' => false, 'message' => 'Project is required.'];
        }
        $types = $this->db->table('project_unit_types')
            ->where('project_id', $projectId)
            ->orderBy('sort_order', 'asc')
            ->get()->getResultArray();
        if ($types === []) {
            return ['ok' => false, 'message' => 'Add a unit mix on the Project first.'];
        }

        $existing = (int) $this->db->table('project_units')->where('project_id', $projectId)->countAllResults();
        if ($existing > 0) {
            return ['ok' => false, 'message' => 'Units already exist. Add more manually or clear first.'];
        }

        $now   = date('Y-m-d H:i:s');
        $added = 0;
        $sort  = 0;
        foreach ($types as $t) {
            $count = max(0, (int) ($t['unit_count'] ?? 0));
            $label = preg_replace('/\s+/', '', (string) ($t['unit_label'] ?? 'U')) ?: 'U';
            $label = mb_substr(strtoupper($label), 0, 12);
            for ($i = 1; $i <= $count; $i++) {
                $this->db->table('project_units')->insert([
                    'project_id'    => $projectId,
                    'unit_type_id'  => (int) $t['id'],
                    'wing_tower'    => null,
                    'floor_no'      => null,
                    'unit_no'       => $label . '-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'carpet_sqft'   => $t['carpet_sqft'] !== null ? (float) $t['carpet_sqft'] : null,
                    'built_up_sqft' => $t['built_up_sqft'] !== null ? (float) $t['built_up_sqft'] : null,
                    'status'        => 'AVAILABLE',
                    'sort_order'    => $sort++,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $added++;
            }
        }

        return ['ok' => true, 'message' => "Generated {$added} unit(s) from mix.", 'added' => $added];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string,id?:int}
     */
    public function saveAllotment(array $post): array
    {
        $unitId = (int) ($post['project_unit_id'] ?? 0);
        if ($unitId <= 0) {
            return ['ok' => false, 'message' => 'Unit is required.'];
        }
        $unit = $this->db->table('project_units')->where('id', $unitId)->get()->getRowArray();
        if ($unit === null) {
            return ['ok' => false, 'message' => 'Unit not found.'];
        }

        $buyer = trim((string) ($post['buyer_name'] ?? ''));
        if ($buyer === '') {
            return ['ok' => false, 'message' => 'Buyer name is required.'];
        }

        $allotStatus = strtoupper(trim((string) ($post['unit_status'] ?? 'ALLOTTED')));
        if (! isset(self::ALLOT_STATUSES[$allotStatus])) {
            $allotStatus = 'ALLOTTED';
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transStart();
        $this->db->table('project_unit_allotments')
            ->where('project_unit_id', $unitId)
            ->where('is_current', 1)
            ->update(['is_current' => 0, 'updated_at' => $now]);

        $row = [
            'project_unit_id'      => $unitId,
            'buyer_name'           => mb_substr($buyer, 0, 200),
            'buyer_phone'          => $this->nullStr($post['buyer_phone'] ?? null, 40),
            'buyer_email'          => $this->nullStr($post['buyer_email'] ?? null, 191),
            'agreement_no'         => $this->nullStr($post['agreement_no'] ?? null, 120),
            'agreement_date'       => $this->nullDate($post['agreement_date'] ?? null),
            'allotment_date'       => $this->nullDate($post['allotment_date'] ?? null),
            'register_book_no'     => $this->nullStr($post['register_book_no'] ?? null, 80),
            'register_entry_no'    => $this->nullStr($post['register_entry_no'] ?? null, 80),
            'register_entry_date'  => $this->nullDate($post['register_entry_date'] ?? null),
            'consideration_amount' => $this->nullDec($post['consideration_amount'] ?? null),
            'unit_status'          => $allotStatus,
            'notes'                => $this->nullStr($post['notes'] ?? null, 500),
            'is_current'           => $allotStatus === 'CANCELLED' ? 0 : 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ];
        $this->db->table('project_unit_allotments')->insert($row);
        $allotId = (int) $this->db->insertID();

        $unitStatus = $allotStatus === 'CANCELLED' ? 'AVAILABLE' : $allotStatus;
        $this->db->table('project_units')->where('id', $unitId)->update([
            'status'     => $unitStatus,
            'updated_at' => $now,
        ]);
        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return ['ok' => false, 'message' => 'Could not save allotment.'];
        }

        return ['ok' => true, 'message' => 'Allotment saved.', 'id' => $allotId];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function unitTypes(int $projectId): array
    {
        if ($projectId <= 0) {
            return [];
        }

        return $this->db->table('project_unit_types')
            ->where('project_id', $projectId)
            ->orderBy('sort_order', 'asc')
            ->get()->getResultArray();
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

    private function nullDec(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }

        return (float) $v;
    }
}
