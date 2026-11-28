<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\ConstructionCatalog;

/**
 * Geography + item-related masters (units / GST / HSN / groups) + construction material seed.
 */
class ConstructionMastersInstall
{
    /** @var list<string> */
    private array $notes = [];

    public function __construct(private BaseConnection $db)
    {
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    public function installAll(): void
    {
        $this->ensureTables();
        $this->ensureItemExtraColumns();
        $this->ensurePartyGeoColumns();
        $this->seedGeography();
        $this->seedItemRelated();
        // Construction materials are NOT auto-seeded — use Seed Catalog (opt-in checkboxes).
        $this->seedDefaultSettings();
    }

    /** Public wrapper so Catalog Seed can ensure units / GST / HSN / groups only. */
    public function seedMastersOnly(): void
    {
        $this->ensureTables();
        $this->ensureItemExtraColumns();
        $this->seedItemRelated();
    }

    private function note(string $msg): void
    {
        $this->notes[] = $msg;
    }

    private function ensureTables(): void
    {
        $forge = \Config\Database::forge();

        if (! $this->db->tableExists('states')) {
            $forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'name' => ['type' => 'VARCHAR', 'constraint' => 80],
                'code' => ['type' => 'INT', 'constraint' => 11],
                'alpha' => ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('code');
            $forge->createTable('states', true);
            $this->note('Created table states');
        }

        if (! $this->db->tableExists('districts')) {
            $forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'name' => ['type' => 'VARCHAR', 'constraint' => 80],
                'state_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $forge->addKey('id', true);
            $forge->addKey(['state_id', 'is_active', 'name']);
            $forge->createTable('districts', true);
            $this->note('Created table districts');
        }

        if (! $this->db->tableExists('units')) {
            $forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 20],
                'name' => ['type' => 'VARCHAR', 'constraint' => 80],
                'symbol' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('code');
            $forge->createTable('units', true);
            $this->note('Created table units');
        }

        if (! $this->db->tableExists('tax_slabs')) {
            $forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 20],
                'name' => ['type' => 'VARCHAR', 'constraint' => 80],
                'rate' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('code');
            $forge->createTable('tax_slabs', true);
            $this->note('Created table tax_slabs');
        }

        if (! $this->db->tableExists('hsn_sac')) {
            $forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 20],
                'name' => ['type' => 'VARCHAR', 'constraint' => 200],
                'kind' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'hsn'],
                'slab_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('code');
            $forge->createTable('hsn_sac', true);
            $this->note('Created table hsn_sac');
        }

        if (! $this->db->tableExists('item_groups')) {
            $forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 40],
                'name' => ['type' => 'VARCHAR', 'constraint' => 120],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('code');
            $forge->createTable('item_groups', true);
            $this->note('Created table item_groups');
        }
    }

    private function ensureItemExtraColumns(): void
    {
        if (! $this->db->tableExists('items')) {
            return;
        }
        $forge = \Config\Database::forge();
        $cols  = [
            'group_code' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'hsn_code'   => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'barcode'    => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
        ];
        foreach ($cols as $name => $def) {
            if ($this->db->fieldExists($name, 'items')) {
                continue;
            }
            $forge->addColumn('items', [$name => $def]);
            $this->note('Added items.' . $name);
        }
    }

    private function ensurePartyGeoColumns(): void
    {
        $forge = \Config\Database::forge();
        $int   = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true];
        foreach (['vendors', 'customers', 'contractors', 'locations'] as $table) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            foreach (['state_id' => $int, 'district_id' => $int] as $name => $def) {
                if ($this->db->fieldExists($name, $table)) {
                    continue;
                }
                $forge->addColumn($table, [$name => $def]);
                $this->note('Added ' . $table . '.' . $name);
            }
        }
    }

    private function seedGeography(): void
    {
        if (! $this->db->tableExists('states')) {
            return;
        }
        $path = APPPATH . 'Database/Data/india_geography.json';
        if (! is_file($path)) {
            $this->note('Geography JSON missing — skip seed');

            return;
        }
        if ($this->db->table('states')->countAllResults() > 0) {
            return;
        }

        $raw = json_decode((string) file_get_contents($path), true);
        if (! is_array($raw)) {
            return;
        }

        $stateCount = 0;
        $distCount  = 0;
        foreach ($raw as $state) {
            $code = (int) ($state['code'] ?? 0);
            $name = trim((string) ($state['name'] ?? ''));
            if ($code < 1 || $name === '') {
                continue;
            }
            $this->db->table('states')->insert([
                'name'      => $name,
                'code'      => $code,
                'alpha'     => $state['alpha'] ?? null,
                'is_active' => 1,
            ]);
            $stateId = (int) $this->db->insertID();
            $stateCount++;
            foreach ($state['districts'] ?? [] as $d) {
                $dName = trim((string) ($d['name'] ?? ''));
                if ($dName === '') {
                    continue;
                }
                $this->db->table('districts')->insert([
                    'name'      => $dName,
                    'state_id'  => $stateId,
                    'code'      => $d['code'] ?? null,
                    'is_active' => 1,
                ]);
                $distCount++;
            }
        }
        $this->note("Seeded India geography ({$stateCount} states, {$distCount} districts)");
    }

    private function seedItemRelated(): void
    {
        $now = date('Y-m-d H:i:s');

        if ($this->db->tableExists('units')) {
            foreach (ConstructionCatalog::units() as $u) {
                if ($this->db->table('units')->where('code', $u['code'])->countAllResults() > 0) {
                    continue;
                }
                $this->db->table('units')->insert([
                    'code' => $u['code'], 'name' => $u['name'], 'symbol' => $u['symbol'], 'is_active' => 1,
                ]);
            }
        }

        if ($this->db->tableExists('tax_slabs')) {
            foreach (ConstructionCatalog::taxSlabs() as $t) {
                if ($this->db->table('tax_slabs')->where('code', $t['code'])->countAllResults() > 0) {
                    continue;
                }
                $this->db->table('tax_slabs')->insert([
                    'code' => $t['code'], 'name' => $t['name'], 'rate' => $t['rate'], 'is_active' => 1,
                ]);
            }
        }

        if ($this->db->tableExists('hsn_sac')) {
            foreach (ConstructionCatalog::hsnCodes() as $h) {
                if ($this->db->table('hsn_sac')->where('code', $h['code'])->countAllResults() > 0) {
                    continue;
                }
                $this->db->table('hsn_sac')->insert([
                    'code' => $h['code'], 'name' => $h['name'], 'kind' => 'hsn', 'slab_code' => $h['slab'], 'is_active' => 1,
                ]);
            }
        }

        if ($this->db->tableExists('item_groups')) {
            foreach (ConstructionCatalog::itemGroups() as $g) {
                if ($this->db->table('item_groups')->where('code', $g['code'])->countAllResults() > 0) {
                    continue;
                }
                $this->db->table('item_groups')->insert([
                    'code' => $g['code'], 'name' => $g['name'], 'is_active' => 1,
                ]);
            }
        }

        $this->note('Seeded units / GST slabs / HSN / item groups');
    }

    private function seedDefaultSettings(): void
    {
        $added = (new OrgSpecService($this->db))->ensureDefaults();
        if ($added > 0) {
            $this->note('Seeded organisation specs (' . $added . ' keys)');
        }
    }
}
