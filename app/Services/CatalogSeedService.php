<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\ConstructionCatalog;

/**
 * Optional construction catalog — preview, selective add, CSV export.
 * Never auto-seeds items; caller must pass explicit SKUs.
 */
class CatalogSeedService
{
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * @return list<array{
     *   sku:string,name:string,group:string,unit:string,gst:float,hsn:string,
     *   category:string,barcode:string,pack:string,pack_label:string,in_erp:bool
     * }>
     */
    public function preview(?string $pack = null): array
    {
        $packs = ConstructionCatalog::packs();
        $existing = $this->existingSkus();
        $rows = $pack ? ConstructionCatalog::materialsByPack($pack) : ConstructionCatalog::materials();
        $out  = [];
        foreach ($rows as $m) {
            $pk = (string) ($m['pack'] ?? '');
            $out[] = array_merge($m, [
                'pack_label' => (string) ($packs[$pk]['label'] ?? $pk),
                'in_erp'     => isset($existing[strtoupper($m['sku'])]),
            ]);
        }

        return $out;
    }

    /** @return array{total:int,in_erp:int,available:int,by_pack:array<string,array{total:int,in_erp:int,available:int}>} */
    public function summary(): array
    {
        $existing = $this->existingSkus();
        $byPack   = [];
        $total = $in = $avail = 0;
        foreach (ConstructionCatalog::materials() as $m) {
            $pk = (string) ($m['pack'] ?? 'misc');
            if (! isset($byPack[$pk])) {
                $byPack[$pk] = ['total' => 0, 'in_erp' => 0, 'available' => 0];
            }
            $byPack[$pk]['total']++;
            $total++;
            if (isset($existing[strtoupper($m['sku'])])) {
                $byPack[$pk]['in_erp']++;
                $in++;
            } else {
                $byPack[$pk]['available']++;
                $avail++;
            }
        }

        return ['total' => $total, 'in_erp' => $in, 'available' => $avail, 'by_pack' => $byPack];
    }

    /**
     * Ensure units / slabs / HSN / groups exist (safe upsert). Does not touch items.
     */
    public function ensureMasters(): int
    {
        $install = new ConstructionMastersInstall($this->db);
        $before  = count($install->notes());
        // Re-run only the master portion via public wrapper.
        $install->seedMastersOnly();

        return count($install->notes()) - $before;
    }

    /**
     * Add only the requested SKUs. Skips already-present. Never adds unchecked/unknown SKUs.
     *
     * @param list<string> $skus
     * @return array{ok:bool,added:int,skipped:int,unknown:int,message:string,added_skus:list<string>}
     */
    public function addSelected(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $sku) {
            $sku = strtoupper(trim((string) $sku));
            if ($sku !== '') {
                $wanted[$sku] = true;
            }
        }
        if ($wanted === []) {
            return ['ok' => false, 'added' => 0, 'skipped' => 0, 'unknown' => 0, 'message' => 'Select at least one item to add.', 'added_skus' => []];
        }

        $this->ensureMasters();
        $map      = ConstructionCatalog::materialsBySku();
        $existing = $this->existingSkus();
        $now      = date('Y-m-d H:i:s');
        $added = $skipped = $unknown = 0;
        $addedSkus = [];

        foreach (array_keys($wanted) as $sku) {
            if (! isset($map[$sku])) {
                $unknown++;
                continue;
            }
            if (isset($existing[$sku])) {
                $skipped++;
                continue;
            }
            $m = $map[$sku];
            $this->db->table('items')->insert([
                'sku'           => $m['sku'],
                'name'          => $m['name'],
                'category'      => $m['category'],
                'default_unit'  => $m['unit'],
                'gst_rate'      => $m['gst'],
                'group_code'    => $m['group'],
                'hsn_code'      => $m['hsn'],
                'barcode'       => $m['barcode'],
                'reorder_level' => 0,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $itemId = (int) $this->db->insertID();
            if ($this->db->tableExists('item_units') && $itemId > 0) {
                $existsUnit = $this->db->table('item_units')
                    ->where(['item_id' => $itemId, 'unit_code' => $m['unit']])
                    ->countAllResults();
                if ($existsUnit === 0) {
                    $this->db->table('item_units')->insert([
                        'item_id' => $itemId, 'unit_code' => $m['unit'], 'is_base' => 1, 'factor_to_base' => 1,
                    ]);
                }
            }
            $existing[$sku] = true;
            $added++;
            $addedSkus[] = $sku;
        }

        $parts = [];
        if ($added > 0) {
            $parts[] = "Added {$added}";
        }
        if ($skipped > 0) {
            $parts[] = "skipped {$skipped} already in ERP";
        }
        if ($unknown > 0) {
            $parts[] = "ignored {$unknown} unknown SKU";
        }

        return [
            'ok'         => $added > 0 || ($skipped > 0 && $unknown === 0),
            'added'      => $added,
            'skipped'    => $skipped,
            'unknown'    => $unknown,
            'message'    => $parts !== [] ? implode('; ', $parts) . '.' : 'Nothing to add.',
            'added_skus' => $addedSkus,
        ];
    }

    /**
     * CSV for selected SKUs only (or whole pack when $skus empty and pack set).
     *
     * @param list<string> $skus
     */
    public function exportCsv(array $skus = [], ?string $pack = null): string
    {
        $map = ConstructionCatalog::materialsBySku();
        $rows = [];
        if ($skus !== []) {
            foreach ($skus as $sku) {
                $sku = strtoupper(trim((string) $sku));
                if (isset($map[$sku])) {
                    $rows[] = $map[$sku];
                }
            }
        } else {
            $rows = $pack ? ConstructionCatalog::materialsByPack($pack) : ConstructionCatalog::materials();
        }

        $existing = $this->existingSkus();
        $lines    = ['sku,name,pack,group,unit,gst,hsn,category,barcode,in_erp'];
        foreach ($rows as $m) {
            $lines[] = implode(',', [
                $this->csv($m['sku']),
                $this->csv($m['name']),
                $this->csv($m['pack']),
                $this->csv($m['group']),
                $this->csv($m['unit']),
                $this->csv((string) $m['gst']),
                $this->csv($m['hsn']),
                $this->csv($m['category']),
                $this->csv($m['barcode']),
                isset($existing[strtoupper($m['sku'])]) ? 'yes' : 'no',
            ]);
        }

        return implode("\r\n", $lines) . "\r\n";
    }

    /** @return array<string,true> */
    private function existingSkus(): array
    {
        $map = [];
        if (! $this->db->tableExists('items')) {
            return $map;
        }
        foreach ($this->db->table('items')->select('sku')->get()->getResult() as $row) {
            $sku = strtoupper(trim((string) $row->sku));
            if ($sku !== '') {
                $map[$sku] = true;
            }
        }

        return $map;
    }

    private function csv(string $value): string
    {
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }

        return $value;
    }
}
