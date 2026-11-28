<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Site truck / gate receive — stock via linked GRN on POST; money later on Purchase Entry.
 */
class TruckReceiveService
{
    private BaseConnection $db;
    private NumberSeriesService $numbers;
    private StockMovementService $stock;
    private DocumentAttachService $attach;
    private SiteContextService $sites;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->numbers = new NumberSeriesService($this->db);
        $this->stock   = new StockMovementService($this->db);
        $this->attach  = new DocumentAttachService($this->db);
        $this->sites   = new SiteContextService($this->db);
    }

    public function ready(): bool
    {
        return $this->db->tableExists('truck_receives') && $this->db->tableExists('truck_receive_items');
    }

    /**
     * @param list<int>|null $locationIds null = all
     * @return list<array<string,mixed>>
     */
    public function list(?array $locationIds = null, array $filters = []): array
    {
        if (! $this->ready()) {
            return [];
        }
        $b = $this->db->table('truck_receives t')
            ->select('t.*, v.name AS vendor_name, l.name AS location_name, g.grn_number')
            ->join('vendors v', 'v.id = t.vendor_id', 'left')
            ->join('locations l', 'l.id = t.location_id', 'left')
            ->join('grns g', 'g.id = t.grn_id', 'left')
            ->orderBy('t.tr_date', 'DESC')
            ->orderBy('t.id', 'DESC');
        if ($locationIds !== null) {
            if ($locationIds === []) {
                return [];
            }
            $b->whereIn('t.location_id', $locationIds);
        }
        if (! empty($filters['vendor_id'])) {
            $b->where('t.vendor_id', (int) $filters['vendor_id']);
        }
        if (! empty($filters['status'])) {
            $b->where('t.status', (string) $filters['status']);
        }
        if (! empty($filters['from'])) {
            $b->where('t.tr_date >=', (string) $filters['from']);
        }
        if (! empty($filters['to'])) {
            $b->where('t.tr_date <=', (string) $filters['to']);
        }

        return $b->get()->getResultArray();
    }

    public function get(int $id): ?array
    {
        if ($id <= 0 || ! $this->ready()) {
            return null;
        }
        $row = $this->db->table('truck_receives')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $row['lines'] = $this->db->table('truck_receive_items tri')
            ->select('tri.*, i.name AS item_name, i.sku')
            ->join('items i', 'i.id = tri.item_id', 'left')
            ->where('tri.tr_id', $id)
            ->orderBy('tri.id')
            ->get()->getResultArray();
        $row['attachments'] = $this->attach->listFor('TR', $id);

        return $row;
    }

    /**
     * Last posted truck qty for vendor + item (same site preferred).
     */
    public function suggestQty(int $vendorId, int $itemId, ?int $locationId = null): array
    {
        if ($vendorId <= 0 || $itemId <= 0 || ! $this->ready()) {
            return ['ok' => true, 'qty' => null, 'unit_code' => null, 'rate' => null];
        }
        $b = $this->db->table('truck_receive_items tri')
            ->select('tri.qty, tri.unit_code, tri.rate, t.tr_number, t.tr_date, t.vehicle_no, t.location_id')
            ->join('truck_receives t', 't.id = tri.tr_id', 'inner')
            ->where('t.vendor_id', $vendorId)
            ->where('tri.item_id', $itemId)
            ->where('t.status', 'POSTED')
            ->orderBy('t.tr_date', 'DESC')
            ->orderBy('t.id', 'DESC')
            ->limit(8);
        $rows = $b->get()->getResultArray();
        if ($rows === []) {
            return ['ok' => true, 'qty' => null, 'unit_code' => null, 'rate' => null];
        }
        $row = $rows[0];
        if ($locationId && $locationId > 0) {
            foreach ($rows as $cand) {
                if ((int) ($cand['location_id'] ?? 0) === $locationId) {
                    $row = $cand;
                    break;
                }
            }
        }

        return [
            'ok'        => true,
            'qty'       => (float) $row['qty'],
            'unit_code' => (string) $row['unit_code'],
            'rate'      => (float) $row['rate'],
            'from'      => $row['tr_number'] ?? null,
            'from_date' => $row['tr_date'] ?? null,
            'vehicle'   => $row['vehicle_no'] ?? null,
        ];
    }

    /**
     * @param array<string,mixed> $header
     * @param list<array<string,mixed>> $lines
     * @return array{ok:bool,message:string,id?:int,warnings?:list<string>}
     */
    public function save(array $header, array $lines, ?int $id, int $userId, bool $post = false, ?UploadedFile $file = null): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Truck Receive not installed. Run erp:patch.'];
        }
        $vendorId   = (int) ($header['vendor_id'] ?? 0);
        $locationId = (int) ($header['location_id'] ?? 0);
        $date       = trim((string) ($header['tr_date'] ?? date('Y-m-d')));
        if ($vendorId <= 0) {
            return ['ok' => false, 'message' => 'Supplier / vendor is required.'];
        }
        if ($locationId <= 0) {
            return ['ok' => false, 'message' => 'Site / location is required.'];
        }
        if (! $this->sites->userCanAccessSite($userId, $locationId)) {
            return ['ok' => false, 'message' => 'You cannot receive stock on this site.'];
        }
        if (! $this->db->table('vendors')->where('id', $vendorId)->countAllResults()) {
            return ['ok' => false, 'message' => 'Vendor not found.'];
        }

        $clean = [];
        foreach ($lines as $ln) {
            $itemId = (int) ($ln['item_id'] ?? 0);
            $qty    = round((float) ($ln['qty'] ?? 0), 3);
            if ($itemId <= 0 || $qty <= 0) {
                continue;
            }
            $clean[] = [
                'item_id'   => $itemId,
                'unit_code' => trim((string) ($ln['unit_code'] ?? 'Nos')) ?: 'Nos',
                'qty'       => $qty,
                'rate'      => round((float) ($ln['rate'] ?? 0), 2),
            ];
        }
        if ($clean === []) {
            return ['ok' => false, 'message' => 'Add at least one item with quantity.'];
        }

        $arrived = $this->normalizeDt($header['arrived_at'] ?? null);
        $left    = $this->normalizeDt($header['left_at'] ?? null);
        if ($post && $arrived === null) {
            return ['ok' => false, 'message' => 'Arrival time is required before posting.'];
        }
        if ($left !== null && $arrived !== null && $left < $arrived) {
            return ['ok' => false, 'message' => 'Left time cannot be before arrival.'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            if ($id) {
                $cur = $this->db->table('truck_receives')->where('id', $id)->get()->getRowArray();
                if (! $cur || ($cur['status'] ?? '') !== 'DRAFT') {
                    throw new \RuntimeException('Only draft truck receives can be edited.');
                }
                $this->db->table('truck_receives')->where('id', $id)->update([
                    'tr_date'     => $date,
                    'vendor_id'   => $vendorId,
                    'location_id' => $locationId,
                    'vehicle_no'  => trim((string) ($header['vehicle_no'] ?? '')) ?: null,
                    'arrived_at'  => $arrived,
                    'left_at'     => $left,
                    'challan_no'  => trim((string) ($header['challan_no'] ?? '')) ?: null,
                    'narration'   => trim((string) ($header['narration'] ?? '')) ?: null,
                    'updated_at'  => $now,
                ]);
                $this->db->table('truck_receive_items')->where('tr_id', $id)->delete();
            } else {
                $alloc = $this->numbers->allocate('TR', $date);
                $this->db->table('truck_receives')->insert([
                    'tr_number'   => $alloc['number'],
                    'tr_date'     => $date,
                    'vendor_id'   => $vendorId,
                    'location_id' => $locationId,
                    'vehicle_no'  => trim((string) ($header['vehicle_no'] ?? '')) ?: null,
                    'arrived_at'  => $arrived,
                    'left_at'     => $left,
                    'challan_no'  => trim((string) ($header['challan_no'] ?? '')) ?: null,
                    'status'      => 'DRAFT',
                    'narration'   => trim((string) ($header['narration'] ?? '')) ?: null,
                    'format_id'   => $alloc['format_id'],
                    'tnx_inc'     => $alloc['inc'],
                    'created_by'  => $userId ?: null,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
                $id = (int) $this->db->insertID();
            }
            foreach ($clean as $ln) {
                $ln['tr_id'] = $id;
                $this->db->table('truck_receive_items')->insert($ln);
            }

            if ($file !== null && $file->isValid() && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $att = $this->attach->store('TR', $id, $file, $userId);
                if (! ($att['ok'] ?? false)) {
                    throw new \RuntimeException($att['message'] ?? 'Attachment failed.');
                }
            }

            if ($post) {
                $this->postToGrn($id, $userId);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return [
            'ok'      => true,
            'message' => $post ? 'Truck received and stock posted (GRN linked).' : 'Truck receive saved.',
            'id'      => $id,
        ];
    }

    private function postToGrn(int $trId, int $userId): void
    {
        $tr = $this->db->table('truck_receives')->where('id', $trId)->get()->getRowArray();
        if (! $tr || ($tr['status'] ?? '') === 'POSTED') {
            throw new \RuntimeException('Already posted or not found.');
        }
        if (empty($tr['arrived_at'])) {
            throw new \RuntimeException('Arrival time is required to post.');
        }
        $lines = $this->db->table('truck_receive_items')->where('tr_id', $trId)->get()->getResultArray();
        if ($lines === []) {
            throw new \RuntimeException('No lines to post.');
        }

        $now   = date('Y-m-d H:i:s');
        $date  = (string) $tr['tr_date'];
        $alloc = $this->numbers->allocate('GRN', $date);
        $this->db->table('grns')->insert([
            'grn_number'    => $alloc['number'],
            'po_id'         => null,
            'location_id'   => (int) $tr['location_id'],
            'vendor_id'     => (int) $tr['vendor_id'],
            'received_date' => $date,
            'challan_no'    => $tr['challan_no'] ?? ($tr['vehicle_no'] ?? null),
            'status'        => 'POSTED',
            'received_by'   => $userId ?: null,
            'created_by'    => $userId ?: null,
            'posted_at'     => $now,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        // format_id / tnx_inc if columns exist
        $grnId = (int) $this->db->insertID();
        if ($this->db->fieldExists('format_id', 'grns')) {
            $this->db->table('grns')->where('id', $grnId)->update([
                'format_id' => $alloc['format_id'],
                'tnx_inc'   => $alloc['inc'],
            ]);
        }

        foreach ($lines as $ln) {
            $this->db->table('grn_items')->insert([
                'grn_id'       => $grnId,
                'po_item_id'   => null,
                'item_id'      => (int) $ln['item_id'],
                'qty_received' => (float) $ln['qty'],
                'unit_code'    => (string) $ln['unit_code'],
                'unit_rate'    => (float) $ln['rate'],
            ]);
            $this->stock->recordMove(
                (int) $tr['location_id'],
                (int) $ln['item_id'],
                (string) $ln['unit_code'],
                (float) $ln['qty'],
                StockMovementService::GRN_IN,
                'GRN',
                $grnId,
                (float) $ln['rate'],
                $userId ?: null
            );
        }

        // Copy TR attachments onto GRN for PE / challan visibility.
        foreach ($this->attach->listFor('TR', $trId) as $att) {
            $src = DocumentAttachService::uploadRoot() . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $att['file_name']);
            if (! is_file($src)) {
                continue;
            }
            $module = DocumentAttachService::moduleFor('GRN');
            $dir    = DocumentAttachService::uploadRoot() . $module . DIRECTORY_SEPARATOR;
            $this->attach->ensureDir($dir);
            $ext    = pathinfo($src, PATHINFO_EXTENSION) ?: 'bin';
            $stored = 'grn_' . $grnId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (@copy($src, $dir . $stored)) {
                $this->db->table('document_attachments')->insert([
                    'doc_type'      => 'GRN',
                    'doc_id'        => $grnId,
                    'file_name'     => $module . '/' . $stored,
                    'original_name' => $att['original_name'] ?? $stored,
                    'mime'          => $att['mime'] ?? null,
                    'size_bytes'    => $att['size_bytes'] ?? null,
                    'created_by'    => $userId ?: null,
                    'created_at'    => $now,
                ]);
            }
        }

        $this->db->table('truck_receives')->where('id', $trId)->update([
            'status'     => 'POSTED',
            'grn_id'     => $grnId,
            'updated_at' => $now,
        ]);
    }

    private function normalizeDt(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));
        if ($s === '') {
            return null;
        }
        // Accept HTML datetime-local "YYYY-MM-DDTHH:MM"
        $s = str_replace('T', ' ', $s);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) {
            $s .= ':00';
        }
        $ts = strtotime($s);

        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

}

