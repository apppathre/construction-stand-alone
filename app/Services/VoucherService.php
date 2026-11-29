<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Header + lines voucher engine shared by PO, GRN, returns, issues, sales and transfers.
 *
 * Standard workflow: DRAFT -> SUBMITTED -> APPROVED -> POSTED (stock moves at POSTED), or CANCELLED.
 * Subclasses describe tables / fields and implement onPost() (and optionally validate/afterSave).
 *
 * Return shape of every public action: ['ok'=>bool, 'message'=>string, 'id'?=>int, 'warnings'?=>list<string>]
 */
abstract class VoucherService
{
    protected BaseConnection $db;
    protected StockMovementService $stock;
    protected NumberSeriesService $numbers;
    protected DocumentAttachService $attach;
    protected MasterCrudService $crud;

    protected string $label        = 'Document';
    protected string $docType      = '';
    protected string $headerTable  = '';
    protected string $lineTable    = '';
    protected string $lineFk       = '';
    protected string $numberColumn = '';
    protected string $dateColumn   = '';
    protected string $qtyField     = 'qty';

    /** null = table has no status column */
    protected ?string $initialStatus = 'DRAFT';

    /** statuses in which header + lines may be rewritten */
    protected array $editableStatuses = ['DRAFT'];

    /** post stock in the same transaction as create (transfers, material returns) */
    protected bool $postOnCreate = false;

    /** @var list<string> */
    protected array $allowedActions = ['submit', 'reopen', 'approve', 'post', 'cancel'];

    /** @var array<string,array<string,mixed>> */
    protected array $headerFields = [];

    /** @var array<string,array<string,mixed>> */
    protected array $lineFields = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->stock   = new StockMovementService($this->db);
        $this->numbers = new NumberSeriesService($this->db);
        $this->attach  = new DocumentAttachService($this->db);
        $this->crud    = new MasterCrudService($this->db);
    }

    public function docType(): string
    {
        return $this->docType;
    }

    public function label(): string
    {
        return $this->label;
    }

    // ------------------------------------------------------------------ reads

    protected function listSelect(): string
    {
        return '';
    }

    /** @return list<array{0:string,1:string,2?:string}> */
    protected function listJoins(): array
    {
        return [];
    }

    protected function applyFilters($builder, array $filters): void
    {
    }

    /**
     * @param array{status?:string,from?:string,to?:string,q?:string} $filters
     * @return list<array<string,mixed>>
     */
    public function listRows(array $filters = []): array
    {
        $b = $this->db->table($this->headerTable . ' t')
            ->select('t.*' . ($this->listSelect() !== '' ? ', ' . $this->listSelect() : ''), false);
        foreach ($this->listJoins() as $join) {
            $b->join($join[0], $join[1], $join[2] ?? 'left');
        }
        if (! empty($filters['status']) && $this->initialStatus !== null) {
            $b->where('t.status', $filters['status']);
        }
        if (! empty($filters['from'])) {
            $b->where('t.' . $this->dateColumn . ' >=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $b->where('t.' . $this->dateColumn . ' <=', $filters['to']);
        }
        if (! empty($filters['q'])) {
            $b->like('t.' . $this->numberColumn, (string) $filters['q']);
        }
        $this->applyFilters($b, $filters);

        $rows = $b->orderBy('t.id', 'desc')->limit(500)->get()->getResultArray();
        if ($rows === []) {
            return [];
        }

        $ids    = array_column($rows, 'id');
        $counts = [];
        foreach ($this->db->table('document_attachments')->select('doc_id, COUNT(*) AS c')
            ->where('doc_type', $this->docType)->whereIn('doc_id', $ids)->groupBy('doc_id')->get()->getResult() as $c) {
            $counts[(int) $c->doc_id] = (int) $c->c;
        }
        $lines = [];
        foreach ($this->db->table($this->lineTable)->select($this->lineFk . ' AS fk, COUNT(*) AS c')
            ->whereIn($this->lineFk, $ids)->groupBy($this->lineFk)->get()->getResult() as $c) {
            $lines[(int) $c->fk] = (int) $c->c;
        }
        foreach ($rows as &$row) {
            $row['attach_count'] = $counts[(int) $row['id']] ?? 0;
            $row['line_count']   = $lines[(int) $row['id']] ?? 0;
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>,attachments:list<array<string,mixed>>}|null
     */
    public function find(int $id): ?array
    {
        $b = $this->db->table($this->headerTable . ' t')
            ->select('t.*' . ($this->listSelect() !== '' ? ', ' . $this->listSelect() : ''), false);
        foreach ($this->listJoins() as $join) {
            $b->join($join[0], $join[1], $join[2] ?? 'left');
        }
        $header = $b->where('t.id', $id)->get()->getRowArray();
        if (! $header) {
            return null;
        }

        $lines = $this->db->table($this->lineTable . ' l')
            ->select('l.*, i.name AS item_name, i.sku AS item_sku')
            ->join('items i', 'i.id = l.item_id', 'left')
            ->where('l.' . $this->lineFk, $id)
            ->orderBy('l.id')->get()->getResultArray();

        return [
            'header'      => $header,
            'lines'       => $this->decorateLines($header, $lines),
            'attachments' => $this->attach->listFor($this->docType, $id),
        ];
    }

    /** @param list<array<string,mixed>> $lines */
    protected function decorateLines(array $header, array $lines): array
    {
        return $lines;
    }

    // ------------------------------------------------------------------ save

    /**
     * Create or replace a document (replace only while editable).
     *
     * @param array<string,mixed>             $input
     * @param list<array<string,mixed>>       $rawLines
     */
    public function save(array $input, array $rawLines, int $userId, ?int $id = null): array
    {
        $error  = null;
        $header = $this->clean($this->headerFields, $input, '', $error);
        if ($header === null) {
            return $this->fail($error);
        }

        $lines = [];
        $n     = 0;
        foreach ($rawLines as $raw) {
            $n++;
            if (! is_array($raw)) {
                continue;
            }
            $blank = (empty($raw['item_id'])) && (! isset($raw[$this->qtyField]) || (float) $raw[$this->qtyField] == 0.0);
            if ($blank) {
                continue;
            }
            $line = $this->clean($this->lineFields, $raw, 'Line ' . $n . ': ', $error);
            if ($line === null) {
                return $this->fail($error);
            }
            if ((float) $line[$this->qtyField] <= 0) {
                return $this->fail('Line ' . $n . ': quantity must be greater than zero.');
            }
            $lines[] = $line;
        }
        if ($lines === []) {
            return $this->fail('Add at least one line with an item and quantity.');
        }
        if ($msg = $this->checkItemsAndUnits($lines)) {
            return $this->fail($msg);
        }
        if ($msg = $this->checkBackdated($header)) {
            return $this->fail($msg);
        }

        $this->db->transBegin();
        try {
            $current = null;
            if ($id !== null) {
                $current = $this->lockHeader($id);
                if ($current === null) {
                    throw new \RuntimeException($this->label . ' not found.');
                }
                if ($this->initialStatus === null || ! in_array($current['status'] ?? '', $this->editableStatuses, true)) {
                    throw new \RuntimeException($this->label . ' can no longer be edited in its current status.');
                }
            }
            if ($msg = $this->validate($header, $lines, $current, $userId)) {
                throw new \RuntimeException($msg);
            }
            [$header, $lines] = $this->prepareLines($header, $lines);

            $now = date('Y-m-d H:i:s');
            if ($id !== null) {
                if ($this->crud->hasColumn($this->headerTable, 'updated_at')) {
                    $header['updated_at'] = $now;
                }
                $this->db->table($this->headerTable)->where('id', $id)->update($header);
                $this->db->table($this->lineTable)->where($this->lineFk, $id)->delete();
            } else {
                $docDate = null;
                if ($this->dateColumn !== '' && ! empty($header[$this->dateColumn])) {
                    $docDate = (string) $header[$this->dateColumn];
                }
                $alloc = $this->numbers->allocate($this->docType, $docDate);
                $header[$this->numberColumn] = $alloc['number'];
                if ($alloc['format_id'] && $this->crud->hasColumn($this->headerTable, 'format_id')) {
                    $header['format_id'] = $alloc['format_id'];
                }
                if ($alloc['inc'] && $this->crud->hasColumn($this->headerTable, 'tnx_inc')) {
                    $header['tnx_inc'] = $alloc['inc'];
                }
                if ($this->initialStatus !== null) {
                    $header['status'] = $this->initialStatus;
                }
                foreach ($this->creatorColumns() as $col) {
                    if ($this->crud->hasColumn($this->headerTable, $col)) {
                        $header[$col] = $userId ?: null;
                    }
                }
                foreach (['created_at', 'updated_at'] as $col) {
                    if ($this->crud->hasColumn($this->headerTable, $col)) {
                        $header[$col] = $now;
                    }
                }
                $this->db->table($this->headerTable)->insert($header);
                $id = (int) $this->db->insertID();
            }

            foreach ($lines as $line) {
                $line[$this->lineFk] = $id;
                $this->db->table($this->lineTable)->insert($line);
            }

            $stored   = $this->lockHeader($id);
            $warnings = $this->afterSave($id, $stored ?? $header, $lines, $current === null);
            if ($this->postOnCreate && $current === null) {
                $storedLines = $this->db->table($this->lineTable)->where($this->lineFk, $id)->orderBy('id')->get()->getResultArray();
                $this->onPost($id, $stored ?? $header, $storedLines, $userId);
                if (in_array('post', $this->allowedActions, true)) {
                    $this->setStatus($id, 'POSTED');
                }
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return [
            'ok'       => true,
            'message'  => $this->label . ' ' . ($header[$this->numberColumn] ?? $stored[$this->numberColumn] ?? '') . ' saved.',
            'id'       => $id,
            'number'   => $stored[$this->numberColumn] ?? ($header[$this->numberColumn] ?? ''),
            'warnings' => $warnings,
        ];
    }

    /** @return list<string> header columns that receive the acting user on create */
    protected function creatorColumns(): array
    {
        return ['created_by'];
    }

    /**
     * @param array<string,mixed>      $header
     * @param list<array<string,mixed>> $lines
     * @param array<string,mixed>|null  $current existing header when editing
     */
    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        return null;
    }

    /**
     * Compute line totals / header totals before writing.
     *
     * @return array{0:array<string,mixed>,1:list<array<string,mixed>>}
     */
    protected function prepareLines(array $header, array $lines): array
    {
        return [$header, $lines];
    }

    /** @return list<string> non-blocking warnings */
    protected function afterSave(int $id, array $header, array $lines, bool $isNew): array
    {
        return [];
    }

    // ------------------------------------------------------------------ workflow

    /**
     * @param array{post?:bool,received?:array<int|string,mixed>} $opts
     */
    public function transition(int $id, string $action, int $userId, array $opts = []): array
    {
        if (! in_array($action, $this->allowedActions, true)) {
            return $this->fail('Action "' . $action . '" is not available for ' . strtolower($this->label) . '.');
        }

        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException($this->label . ' not found.');
            }
            $status  = (string) $row['status'];
            $message = '';
            $now     = date('Y-m-d H:i:s');

            switch ($action) {
                case 'submit':
                    $this->requireStatus($status, ['DRAFT'], 'submitted');
                    $this->setStatus($id, 'SUBMITTED');
                    $message = 'submitted for approval';
                    break;

                case 'reopen':
                    $this->requireStatus($status, ['SUBMITTED'], 'reopened');
                    $this->setStatus($id, 'DRAFT');
                    $message = 'moved back to draft';
                    break;

                case 'approve':
                    $from = $this->approveFromStatuses();
                    $this->requireStatus($status, $from, 'approved');
                    $extra = [];
                    if ($this->crud->hasColumn($this->headerTable, 'approved_by')) {
                        $extra['approved_by'] = $userId ?: null;
                    }
                    if ($this->crud->hasColumn($this->headerTable, 'approved_at')) {
                        $extra['approved_at'] = $now;
                    }
                    $this->setStatus($id, 'APPROVED', $extra);
                    $message = 'approved';
                    if (! empty($opts['post']) && in_array('post', $this->allowedActions, true)) {
                        $this->postNow($id, $userId);
                        $message = 'approved and posted';
                    }
                    break;

                case 'post':
                    $this->requireStatus($status, ['APPROVED'], 'posted');
                    $this->postNow($id, $userId);
                    $message = 'posted';
                    break;

                case 'cancel':
                    $this->requireStatus($status, ['DRAFT', 'SUBMITTED', 'APPROVED'], 'cancelled');
                    $this->onCancel($id, $row, $userId);
                    $this->setStatus($id, 'CANCELLED');
                    $message = 'cancelled';
                    break;
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return ['ok' => true, 'message' => $this->label . ' ' . $row[$this->numberColumn] . ' ' . $message . '.', 'id' => $id];
    }

    public function delete(int $id): array
    {
        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException($this->label . ' not found.');
            }
            if ($msg = $this->checkDeleteAllowed($row)) {
                throw new \RuntimeException($msg);
            }
            foreach ($this->attach->listFor($this->docType, $id) as $att) {
                $this->attach->delete((int) $att['id'], $this->docType, $id);
            }
            $this->db->table($this->lineTable)->where($this->lineFk, $id)->delete();
            $this->db->table($this->headerTable)->where('id', $id)->delete();
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return ['ok' => true, 'message' => $this->label . ' deleted.'];
    }

    /** Block voucher dates earlier than today when org setting disallows backdating. */
    protected function checkBackdated(array $header): ?string
    {
        if ($this->dateColumn === '' || empty($header[$this->dateColumn])) {
            return null;
        }
        $specs = new OrgSpecService($this->db);
        if ($specs->bool('allow_backdated_vouchers', true)) {
            return null;
        }
        $date = (string) $header[$this->dateColumn];
        if ($date < date('Y-m-d')) {
            return 'Backdated vouchers are not allowed in Organisation settings.';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $row
     */
    protected function checkDeleteAllowed(array $row): ?string
    {
        if ($this->initialStatus === null) {
            return null;
        }
        $mode   = (new OrgSpecService($this->db))->get('voucher_delete_mode', 'draft');
        $status = (string) ($row['status'] ?? '');
        if ($mode === 'block') {
            return 'Document delete is blocked in Organisation settings.';
        }
        if ($mode === 'complete') {
            if (in_array($status, ['POSTED', 'PARTIAL', 'RECEIVED', 'IN_TRANSIT'], true)) {
                return 'Posted or in-progress documents cannot be deleted.';
            }

            return null;
        }
        // draft (default)
        if (! in_array($status, ['DRAFT', 'CANCELLED'], true)) {
            return 'Only draft or cancelled documents can be deleted.';
        }

        return null;
    }

    /**
     * Statuses from which approve is allowed. Override or use org spec for PO.
     *
     * @return list<string>
     */
    protected function approveFromStatuses(): array
    {
        return ['SUBMITTED'];
    }

    /** Stock effect when a document is posted. Throw to abort the whole transaction. */
    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
    }

    protected function onCancel(int $id, array $header, int $userId): void
    {
    }

    /** Status written after onPost (override for dispatch→receive flows). */
    protected function postedStatus(): string
    {
        return 'POSTED';
    }

    protected function postNow(int $id, int $userId): void
    {
        $header = $this->lockHeader($id);
        $lines  = $this->db->table($this->lineTable)->where($this->lineFk, $id)->orderBy('id')->get()->getResultArray();
        if ($lines === []) {
            throw new \RuntimeException('Document has no lines to post.');
        }
        $this->onPost($id, $header, $lines, $userId);
        $extra = $this->crud->hasColumn($this->headerTable, 'posted_at') ? ['posted_at' => date('Y-m-d H:i:s')] : [];
        $this->setStatus($id, $this->postedStatus(), $extra);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string,mixed>|null */
    protected function lockHeader(int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM `' . $this->headerTable . '` WHERE id = ? FOR UPDATE', [$id])->getRowArray();

        return $row ?: null;
    }

    protected function setStatus(int $id, string $status, array $extra = []): void
    {
        $data = ['status' => $status] + $extra;
        if ($this->crud->hasColumn($this->headerTable, 'updated_at')) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        $this->db->table($this->headerTable)->where('id', $id)->update($data);
    }

    protected function requireStatus(string $current, array $allowed, string $verb): void
    {
        if (! in_array($current, $allowed, true)) {
            throw new \RuntimeException(sprintf(
                '%s in status %s cannot be %s (needs %s).',
                $this->label,
                $current,
                $verb,
                implode(' / ', $allowed)
            ));
        }
    }

    /**
     * Ensures every item exists and the unit is one defined for that item.
     *
     * @param list<array<string,mixed>> $lines
     */
    private function checkItemsAndUnits(array &$lines): ?string
    {
        $ids   = array_values(array_unique(array_map(static fn ($l) => (int) $l['item_id'], $lines)));
        $items = [];
        foreach ($this->db->table('items')->whereIn('id', $ids)->get()->getResult() as $i) {
            $items[(int) $i->id] = $i;
        }
        $units = [];
        foreach ($this->db->table('item_units')->whereIn('item_id', $ids)->get()->getResult() as $u) {
            $units[(int) $u->item_id][strtolower((string) $u->unit_code)] = (string) $u->unit_code;
        }
        foreach ($lines as $idx => &$line) {
            $item = $items[(int) $line['item_id']] ?? null;
            if ($item === null) {
                return 'Line ' . ($idx + 1) . ': item not found.';
            }
            $unit = trim((string) ($line['unit_code'] ?? ''));
            if ($unit === '') {
                $unit = (string) $item->default_unit;
            }
            $known = $units[(int) $item->id] ?? [(strtolower((string) $item->default_unit)) => (string) $item->default_unit];
            $key   = strtolower($unit);
            if (! isset($known[$key])) {
                return sprintf('Line %d: unit "%s" is not defined for %s. Add it on the Items screen first.', $idx + 1, $unit, $item->name);
            }
            $line['unit_code'] = $known[$key];
        }
        unset($line);

        return null;
    }

    /**
     * @param array<string,array<string,mixed>> $spec
     * @return array<string,mixed>|null
     */
    protected function clean(array $spec, array $in, string $ctx, ?string &$error): ?array
    {
        $out = [];
        foreach ($spec as $name => $def) {
            $label = $ctx . ($def['label'] ?? $name);
            $type  = $def['type'] ?? 'string';
            $raw   = $in[$name] ?? null;
            if (is_string($raw)) {
                $raw = trim($raw);
            }
            if ($raw === null || $raw === '') {
                if (! empty($def['required'])) {
                    $error = $label . ' is required.';

                    return null;
                }
                $out[$name] = array_key_exists('default', $def)
                    ? $def['default']
                    : (! empty($def['null']) ? null : (in_array($type, ['int', 'decimal'], true) ? 0 : ''));
                continue;
            }
            switch ($type) {
                case 'int':
                    if (! is_numeric($raw) || (int) $raw != $raw) {
                        $error = $label . ' is invalid.';

                        return null;
                    }
                    $out[$name] = (int) $raw;
                    if (! empty($def['required']) && $out[$name] <= 0) {
                        $error = $label . ' is required.';

                        return null;
                    }
                    break;
                case 'decimal':
                    if (! is_numeric($raw)) {
                        $error = $label . ' must be a number.';

                        return null;
                    }
                    $v = round((float) $raw, (int) ($def['scale'] ?? 3));
                    if ($v < (float) ($def['min'] ?? 0)) {
                        $error = $label . ' cannot be negative.';

                        return null;
                    }
                    $out[$name] = $v;
                    break;
                case 'date':
                    $d = \DateTime::createFromFormat('Y-m-d', (string) $raw);
                    if (! $d || $d->format('Y-m-d') !== $raw) {
                        $error = $label . ' must be a valid date.';

                        return null;
                    }
                    $out[$name] = $raw;
                    break;
                case 'enum':
                    if (! in_array($raw, $def['options'], true)) {
                        $error = $label . ' is invalid.';

                        return null;
                    }
                    $out[$name] = $raw;
                    break;
                default:
                    $max = (int) ($def['max'] ?? 0);
                    if ($max > 0 && mb_strlen((string) $raw) > $max) {
                        $error = $label . ' is too long (max ' . $max . ').';

                        return null;
                    }
                    $out[$name] = (string) $raw;
            }
        }

        return $out;
    }

    protected function fail(?string $message, array $extra = []): array
    {
        return ['ok' => false, 'message' => $message ?: 'Request failed.'] + $extra;
    }

    protected function failFrom(\Throwable $e): array
    {
        if ($e instanceof DatabaseException) {
            log_message('error', $this->label . ' database error: ' . $e->getMessage());

            return $this->fail('A database error occurred. Nothing was saved.');
        }

        return $this->fail($e->getMessage());
    }
}
