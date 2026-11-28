<?php

namespace App\Services;

/**
 * Material returns with transfer-style receive + photo.
 * Create → IN_TRANSIT (stock posts immediately) → Receive → RECEIVED.
 */
class MaterialReturnService extends VoucherService
{
    protected string $label        = 'Material return';
    protected string $docType      = 'MR';
    protected string $headerTable  = 'material_returns';
    protected string $lineTable    = 'material_return_items';
    protected string $lineFk       = 'return_id';
    protected string $numberColumn = 'return_no';
    protected string $dateColumn   = 'return_date';
    protected string $qtyField     = 'qty_returned';

    protected ?string $initialStatus  = 'IN_TRANSIT';
    protected array $editableStatuses = [];
    protected bool $postOnCreate      = true;
    protected array $allowedActions   = ['receive', 'cancel'];

    protected array $headerFields = [
        'return_type'  => ['label' => 'Return type', 'type' => 'enum', 'options' => ['SITE_TO_STORE', 'STORE_TO_VENDOR'], 'default' => 'SITE_TO_STORE'],
        'location_id'  => ['label' => 'Store / location', 'type' => 'int', 'required' => true],
        'reference_id' => ['label' => 'Against issue', 'type' => 'int', 'null' => true],
        'return_date'  => ['label' => 'Return date', 'type' => 'date', 'required' => true],
        'reason'       => ['label' => 'Reason', 'type' => 'string', 'max' => 500, 'null' => true],
    ];

    protected array $lineFields = [
        'item_id'      => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'    => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_returned' => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'unit_rate'    => ['label' => 'Rate', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function creatorColumns(): array
    {
        return [];
    }

    protected function listSelect(): string
    {
        return 'l.name AS location_name, mi.issue_no';
    }

    protected function listJoins(): array
    {
        return [['locations l', 'l.id = t.location_id'], ['material_issues mi', 'mi.id = t.reference_id']];
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Location not found.';
        }
        if ($header['return_type'] !== 'SITE_TO_STORE') {
            return null;
        }
        if (empty($header['reference_id'])) {
            return null;
        }

        $issue = $this->db->table('material_issues')->where('id', $header['reference_id'])->get()->getRow();
        if ($issue === null || ! in_array($issue->status, ['POSTED', 'IN_TRANSIT', 'RECEIVED'], true)) {
            return 'Select a dispatched or received material issue to return against.';
        }
        $room = $this->returnableMap((int) $issue->id);
        $ask  = [];
        foreach ($lines as $line) {
            $key       = $line['item_id'] . '|' . strtolower((string) ($line['unit_code'] ?: ''));
            $ask[$key] = ($ask[$key] ?? 0) + (float) $line['qty_returned'];
        }
        foreach ($ask as $key => $qty) {
            [$itemId] = explode('|', $key);
            $unitLess = array_filter($room, static fn ($r, $k) => str_starts_with($k, $itemId . '|'), ARRAY_FILTER_USE_BOTH);
            $avail = isset($room[$key]) ? $room[$key]['returnable'] : array_sum(array_column($unitLess, 'returnable'));
            if ($qty > $avail + 0.0004) {
                $name = $this->db->table('items')->select('name')->where('id', $itemId)->get()->getRow()->name ?? 'Item';

                return sprintf('%s: only %s can still be returned against %s.', $name, $this->n($avail), $issue->issue_no);
            }
        }

        return null;
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        $in = $header['return_type'] === 'SITE_TO_STORE';
        foreach ($lines as $line) {
            $sign = $in ? 1 : -1;
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                $sign * (float) $line['qty_returned'],
                $in ? StockMovementService::RETURN_IN : StockMovementService::RETURN_OUT,
                'MR',
                $id,
                (float) $line['unit_rate'],
                $userId ?: null
            );
        }
    }

    public function transition(int $id, string $action, int $userId, array $opts = []): array
    {
        if (! in_array($action, $this->allowedActions, true)) {
            return $this->fail('Action "' . $action . '" is not available for returns.');
        }

        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException('Return not found.');
            }
            $this->requireStatus((string) ($row['status'] ?? 'IN_TRANSIT'), ['IN_TRANSIT'], $action === 'receive' ? 'received' : 'cancelled');
            $lines = $this->db->table($this->lineTable)->where($this->lineFk, $id)->orderBy('id')->get()->getResultArray();

            if ($action === 'receive') {
                $extra = $this->crud->hasColumn($this->headerTable, 'received_by') ? ['received_by' => $userId ?: null] : [];
                $this->setStatus($id, 'RECEIVED', $extra);
                $message = 'received';
            } else {
                $in = ($row['return_type'] ?? '') === 'SITE_TO_STORE';
                foreach ($lines as $line) {
                    $this->stock->recordMove(
                        (int) $row['location_id'],
                        (int) $line['item_id'],
                        (string) $line['unit_code'],
                        ($in ? -1 : 1) * (float) $line['qty_returned'],
                        $in ? StockMovementService::RETURN_OUT : StockMovementService::RETURN_IN,
                        'MR',
                        $id,
                        (float) $line['unit_rate'],
                        $userId ?: null
                    );
                }
                $this->setStatus($id, 'CANCELLED');
                $message = 'cancelled';
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return ['ok' => true, 'message' => 'Return ' . $row['return_no'] . ' ' . $message . '.', 'id' => $id];
    }

    /** @return array<string,array<string,mixed>> */
    private function returnableMap(int $issueId): array
    {
        $map = [];
        foreach ($this->db->table('material_issue_items')->where('issue_id', $issueId)->get()->getResult() as $l) {
            $k = $l->item_id . '|' . strtolower((string) $l->unit_code);
            $map[$k] ??= ['item_id' => (int) $l->item_id, 'unit_code' => (string) $l->unit_code, 'issued' => 0.0, 'returned' => 0.0, 'unit_cost' => (float) $l->unit_cost];
            $map[$k]['issued'] += (float) $l->qty_issued;
        }
        $ret = $this->db->table('material_return_items mri')
            ->select('mri.item_id, mri.unit_code, SUM(mri.qty_returned) AS q')
            ->join('material_returns mr', 'mr.id = mri.return_id')
            ->where(['mr.reference_id' => $issueId, 'mr.return_type' => 'SITE_TO_STORE'])
            ->groupStart()
                ->whereIn('mr.status', ['IN_TRANSIT', 'RECEIVED'])
                ->orWhere('mr.status', null)
            ->groupEnd()
            ->groupBy('mri.item_id, mri.unit_code')->get()->getResult();
        foreach ($ret as $r) {
            $k = $r->item_id . '|' . strtolower((string) $r->unit_code);
            if (isset($map[$k])) {
                $map[$k]['returned'] += (float) $r->q;
            }
        }
        foreach ($map as &$m) {
            $m['returnable'] = max(0, round($m['issued'] - $m['returned'], 3));
        }
        unset($m);

        return $map;
    }

    /**
     * @return array{issue:array<string,mixed>,lines:list<array<string,mixed>>}|null
     */
    public function issueLines(int $issueId): ?array
    {
        $issue = $this->db->table('material_issues')->where('id', $issueId)->get()->getRowArray();
        if (! $issue) {
            return null;
        }
        $names = [];
        foreach ($this->db->table('items')->select('id, name, sku')->get()->getResult() as $i) {
            $names[(int) $i->id] = $i;
        }
        $lines = [];
        foreach ($this->returnableMap($issueId) as $m) {
            $lines[] = [
                'item_id'    => $m['item_id'],
                'item_name'  => $names[$m['item_id']]->name ?? '',
                'item_sku'   => $names[$m['item_id']]->sku ?? '',
                'unit_code'  => $m['unit_code'],
                'issued_qty' => $m['issued'],
                'returnable' => $m['returnable'],
                'unit_rate'  => $m['unit_cost'],
            ];
        }

        return ['issue' => $issue, 'lines' => $lines];
    }

    /** @return list<array<string,mixed>> */
    public function postedIssues(): array
    {
        return $this->db->table('material_issues mi')
            ->select('mi.id, mi.issue_no, mi.location_id, mi.project_id, p.name AS project_name')
            ->join('projects p', 'p.id = mi.project_id', 'left')
            ->whereIn('mi.status', ['POSTED', 'IN_TRANSIT', 'RECEIVED'])
            ->orderBy('mi.id', 'desc')->limit(300)->get()->getResultArray();
    }

    private function n(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') ?: '0';
    }
}
