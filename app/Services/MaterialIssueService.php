<?php

namespace App\Services;

/**
 * Material issued from a store to site work.
 * Workflow: DRAFT → … → post dispatches (ISSUE_OUT, IN_TRANSIT) → Receive (ack + photo) → RECEIVED.
 * Cancel while IN_TRANSIT reverses stock via cancelled log rows + reverse move.
 */
class MaterialIssueService extends VoucherService
{
    protected string $label        = 'Material issue';
    protected string $docType      = 'MI';
    protected string $headerTable  = 'material_issues';
    protected string $lineTable    = 'material_issue_items';
    protected string $lineFk       = 'issue_id';
    protected string $numberColumn = 'issue_no';
    protected string $dateColumn   = 'issue_date';
    protected string $qtyField     = 'qty_issued';

    protected array $allowedActions = ['submit', 'reopen', 'approve', 'post', 'cancel', 'receive'];

    protected array $headerFields = [
        'project_id'              => ['label' => 'Project', 'type' => 'int', 'null' => true],
        'location_id'             => ['label' => 'Issue from', 'type' => 'int', 'required' => true],
        'issued_to_contractor_id' => ['label' => 'Contractor', 'type' => 'int', 'null' => true],
        'issued_to_name'          => ['label' => 'Issued to (name)', 'type' => 'string', 'max' => 120, 'null' => true],
        'work_area'               => ['label' => 'Work area', 'type' => 'string', 'max' => 120, 'null' => true],
        'issue_date'              => ['label' => 'Issue date', 'type' => 'date', 'required' => true],
    ];

    protected array $lineFields = [
        'item_id'    => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'  => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_issued' => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'unit_cost'  => ['label' => 'Unit cost', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'p.name AS project_name, l.name AS location_name, c.name AS contractor_name';
    }

    protected function listJoins(): array
    {
        return [
            ['projects p', 'p.id = t.project_id'],
            ['locations l', 'l.id = t.location_id'],
            ['contractors c', 'c.id = t.issued_to_contractor_id'],
        ];
    }

    protected function applyFilters($builder, array $filters): void
    {
        if (! empty($filters['project_id'])) {
            $builder->where('t.project_id', (int) $filters['project_id']);
        }
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Issue location not found.';
        }
        if (empty($header['issued_to_contractor_id']) && trim((string) $header['issued_to_name']) === '') {
            return 'Enter who the material is issued to (contractor or name).';
        }
        if (! empty($header['issued_to_contractor_id'])
            && ! $this->db->table('contractors')->where('id', $header['issued_to_contractor_id'])->countAllResults()) {
            return 'Contractor not found.';
        }
        if (! empty($header['project_id'])
            && ! $this->db->table('projects')->where('id', $header['project_id'])->countAllResults()) {
            return 'Project not found.';
        }

        return null;
    }

    protected function prepareLines(array $header, array $lines): array
    {
        if (empty($header['project_id'])) {
            $locPid = (new ProjectEstimateService($this->db))->projectIdForLocation((int) ($header['location_id'] ?? 0));
            if ($locPid > 0) {
                $header['project_id'] = $locPid;
            }
        }

        return [$header, $lines];
    }

    protected function afterSave(int $id, array $header, array $lines, bool $isNew): array
    {
        return (new ProjectEstimateService($this->db))->issueHints(
            (int) ($header['project_id'] ?? 0),
            $lines,
            $id
        );
    }

    protected function postedStatus(): string
    {
        return 'IN_TRANSIT';
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        foreach ($lines as $line) {
            $cost = (float) $line['unit_cost'];
            if ($cost <= 0) {
                $cost = $this->stock->averageCost((int) $header['location_id'], (int) $line['item_id'], (string) $line['unit_code']);
                $this->db->table($this->lineTable)->where('id', $line['id'])->update(['unit_cost' => $cost]);
            }
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                -(float) $line['qty_issued'],
                StockMovementService::ISSUE_OUT,
                'MI',
                $id,
                $cost,
                $userId ?: null
            );
        }
    }

    public function transition(int $id, string $action, int $userId, array $opts = []): array
    {
        if ($action === 'receive') {
            return $this->receiveIssue($id, $userId, (array) ($opts['received'] ?? []));
        }
        if ($action === 'cancel') {
            return $this->cancelOrParent($id, $userId);
        }

        return parent::transition($id, $action, $userId, $opts);
    }

    /** @param array<int|string,mixed> $received */
    private function receiveIssue(int $id, int $userId, array $received): array
    {
        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException('Issue not found.');
            }
            $this->requireStatus((string) $row['status'], ['IN_TRANSIT'], 'received');
            $lines = $this->db->table($this->lineTable)->where($this->lineFk, $id)->orderBy('id')->get()->getResultArray();
            foreach ($lines as $line) {
                $sent = (float) $line['qty_issued'];
                $qty  = $sent;
                if (array_key_exists((string) $line['id'], $received) && $received[(string) $line['id']] !== '') {
                    $qty = round((float) $received[(string) $line['id']], 3);
                }
                if ($qty < 0 || $qty > $sent + 0.0004) {
                    throw new \RuntimeException('Received quantity must be between 0 and qty issued.');
                }
                if ($this->crud->hasColumn($this->lineTable, 'qty_received')) {
                    $this->db->table($this->lineTable)->where('id', $line['id'])->update(['qty_received' => $qty]);
                }
                // Shortfall returns to store
                $short = round($sent - $qty, 3);
                if ($short > 0.0004) {
                    $this->stock->recordMove(
                        (int) $row['location_id'],
                        (int) $line['item_id'],
                        (string) $line['unit_code'],
                        $short,
                        StockMovementService::RETURN_IN,
                        'MI',
                        $id,
                        (float) $line['unit_cost'],
                        $userId ?: null
                    );
                }
            }
            $extra = $this->crud->hasColumn($this->headerTable, 'received_by') ? ['received_by' => $userId ?: null] : [];
            $this->setStatus($id, 'RECEIVED', $extra);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return ['ok' => true, 'message' => 'Issue ' . $row['issue_no'] . ' received.', 'id' => $id];
    }

    private function cancelOrParent(int $id, int $userId): array
    {
        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException('Issue not found.');
            }
            $status = (string) $row['status'];
            if ($status === 'IN_TRANSIT') {
                $lines = $this->db->table($this->lineTable)->where($this->lineFk, $id)->orderBy('id')->get()->getResultArray();
                foreach ($lines as $line) {
                    $this->stock->recordMove(
                        (int) $row['location_id'],
                        (int) $line['item_id'],
                        (string) $line['unit_code'],
                        (float) $line['qty_issued'],
                        StockMovementService::RETURN_IN,
                        'MI',
                        $id,
                        (float) $line['unit_cost'],
                        $userId ?: null
                    );
                }
                $this->setStatus($id, 'CANCELLED');
                $this->db->transCommit();

                return ['ok' => true, 'message' => 'Issue ' . $row['issue_no'] . ' cancelled and stock returned.', 'id' => $id];
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return parent::transition($id, 'cancel', $userId);
    }
}
