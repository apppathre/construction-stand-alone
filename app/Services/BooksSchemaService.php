<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;
use Config\Books;

/**
 * Idempotent schema for unified stock + money books.
 */
class BooksSchemaService
{
    private BaseConnection $db;
    private Forge $forge;

    /** @var list<string> */
    private array $notes = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? db_connect();
        $this->forge = \Config\Database::forge($this->db);
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    public function install(): void
    {
        $this->ensureStockStatusColumn();
        $this->ensureLedgersTable();
        $this->ensureLedgerDetailColumns();
        $this->ensureAccVouchersTable();
        $this->ensureAccVoucherLinesTable();
        $this->ensureLedgerEntriesTable();
        $this->ensureSaleReturnTables();
        $this->ensureStockJournalTables();
        $this->widenIssueReturnStatuses();
        $this->seedDefaultLedgers();
        $this->seedFormats();
    }

    /** Allow IN_TRANSIT / RECEIVED on material issues (dispatch → receive). */
    private function widenIssueReturnStatuses(): void
    {
        if ($this->db->tableExists('material_issues')) {
            try {
                $this->db->query("ALTER TABLE material_issues MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'DRAFT'");
                $this->note('Widened material_issues.status for receive flow');
            } catch (\Throwable) {
                // already wide enough
            }
            if (! $this->db->fieldExists('received_by', 'material_issues')) {
                $this->forge->addColumn('material_issues', [
                    'received_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                ]);
                $this->note('Added material_issues.received_by');
            }
        }
        if ($this->db->tableExists('material_issue_items') && ! $this->db->fieldExists('qty_received', 'material_issue_items')) {
            $this->forge->addColumn('material_issue_items', [
                'qty_received' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0, 'null' => true],
            ]);
            $this->note('Added material_issue_items.qty_received');
        }
        if ($this->db->tableExists('material_returns')) {
            try {
                $this->db->query("ALTER TABLE material_returns MODIFY COLUMN status VARCHAR(20) NULL DEFAULT NULL");
            } catch (\Throwable) {
            }
            if (! $this->db->fieldExists('status', 'material_returns')) {
                $this->forge->addColumn('material_returns', [
                    'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'default' => 'IN_TRANSIT'],
                ]);
                $this->note('Added material_returns.status');
            }
            if (! $this->db->fieldExists('received_by', 'material_returns')) {
                $this->forge->addColumn('material_returns', [
                    'received_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                ]);
            }
        }
    }

    private function note(string $msg): void
    {
        $this->notes[] = $msg;
    }

    private function ensureStockStatusColumn(): void
    {
        if (! $this->db->tableExists('stock_movements')) {
            return;
        }
        if ($this->db->fieldExists('status', 'stock_movements')) {
            return;
        }
        $this->forge->addColumn('stock_movements', [
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active', 'null' => true, 'after' => 'unit_cost'],
        ]);
        $this->db->table('stock_movements')->where('status', null)->orWhere('status', '')->update(['status' => Books::LOG_ACTIVE]);
        $this->note('Added stock_movements.status');
    }

    private function ensureLedgersTable(): void
    {
        if ($this->db->tableExists(Books::LEDGER_TABLE)) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'group_name' => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => 'General'],
            'nature' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'asset'], // asset|liability|income|expense|equity
            'party_type' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true], // customer|vendor|null
            'party_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'is_cash_bank' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_system' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'opening_balance' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('name');
        $this->forge->addKey(['party_type', 'party_id']);
        $this->forge->createTable(Books::LEDGER_TABLE, true);
        $this->note('Created table ledgers');
    }

    /** Bank / UPI / TDS detail columns + account_kind (upgrade-safe). */
    private function ensureLedgerDetailColumns(): void
    {
        if (! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return;
        }
        $cols = [
            'account_kind'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'general', 'null' => false],
            'bank_name'      => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'bank_branch'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'bank_account'   => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'bank_ifsc'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'upi_id'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'upi_payee_name' => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
            'tds_section'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'tds_rate'       => ['type' => 'DECIMAL', 'constraint' => '6,3', 'null' => true],
            'pan'            => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'notes'          => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
        ];
        foreach ($cols as $name => $def) {
            if ($this->db->fieldExists($name, Books::LEDGER_TABLE)) {
                continue;
            }
            $this->forge->addColumn(Books::LEDGER_TABLE, [$name => $def]);
            $this->note('Added ledgers.' . $name);
        }

        // Backfill kinds for classic cash/bank rows without wiping custom data.
        if ($this->db->fieldExists('account_kind', Books::LEDGER_TABLE)) {
            $this->db->table(Books::LEDGER_TABLE)->where('code', 'CASH')->where('account_kind', 'general')->update(['account_kind' => 'cash']);
            $this->db->table(Books::LEDGER_TABLE)->where('code', 'BANK')->where('account_kind', 'general')->update(['account_kind' => 'bank']);
            $this->db->table(Books::LEDGER_TABLE)
                ->where('is_cash_bank', 1)
                ->where('account_kind', 'general')
                ->groupStart()
                    ->like('group_name', 'Bank')
                    ->orLike('name', 'Bank')
                ->groupEnd()
                ->update(['account_kind' => 'bank']);
        }
    }

    private function ensureAccVouchersTable(): void
    {
        if ($this->db->tableExists(Books::VOUCHER_TABLE)) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'voucher_type' => ['type' => 'VARCHAR', 'constraint' => 30],
            'voucher_no' => ['type' => 'VARCHAR', 'constraint' => 40],
            'voucher_date' => ['type' => 'DATE'],
            'party_ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'cash_ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'source_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'source_doc_type' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'source_doc_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'narration' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'posted'],
            'format_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['voucher_type', 'voucher_date']);
        $this->forge->addKey('voucher_no');
        $this->forge->createTable(Books::VOUCHER_TABLE, true);
        $this->note('Created table acc_vouchers');
    }

    private function ensureAccVoucherLinesTable(): void
    {
        if ($this->db->tableExists(Books::VOUCHER_LINE_TABLE)) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'side' => ['type' => 'VARCHAR', 'constraint' => 4],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'narration' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('voucher_id');
        $this->forge->createTable(Books::VOUCHER_LINE_TABLE, true);
        $this->note('Created table acc_voucher_lines');
    }

    private function ensureLedgerEntriesTable(): void
    {
        if ($this->db->tableExists(Books::MONEY_TABLE)) {
            return;
        }
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'voucher_type' => ['type' => 'VARCHAR', 'constraint' => 30],
            'source_voucher_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'ledger_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'entry_on' => ['type' => 'DATE'],
            'side' => ['type' => 'VARCHAR', 'constraint' => 4],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'narration' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['status', 'entry_on']);
        $this->forge->addKey(['ledger_id', 'entry_on']);
        $this->forge->addKey(['voucher_id', 'status']);
        $this->forge->createTable(Books::MONEY_TABLE, true);
        $this->note('Created table ledger_entries');
    }

    private function ensureSaleReturnTables(): void
    {
        if (! $this->db->tableExists('material_sale_returns')) {
            $this->forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'return_no' => ['type' => 'VARCHAR', 'constraint' => 40],
                'sale_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'customer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'return_date' => ['type' => 'DATE'],
                'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'DRAFT'],
                'total_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'posted_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('return_no');
            $this->forge->addKey('sale_id');
            $this->forge->createTable('material_sale_returns', true);
            $this->note('Created table material_sale_returns');
        }
        if (! $this->db->tableExists('material_sale_return_items')) {
            $this->forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'return_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'sale_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
                'qty_returned' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
                'sale_rate' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
                'line_total' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('return_id');
            $this->forge->createTable('material_sale_return_items', true);
            $this->note('Created table material_sale_return_items');
        }
    }

    private function ensureStockJournalTables(): void
    {
        if (! $this->db->tableExists('stock_journals')) {
            $this->forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'journal_no' => ['type' => 'VARCHAR', 'constraint' => 40],
                'journal_mode' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'FABRICATION'], // FABRICATION|PHYSICAL
                'location_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'journal_date' => ['type' => 'DATE'],
                'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'DRAFT'],
                'narration' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'posted_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('journal_no');
            $this->forge->createTable('stock_journals', true);
            $this->note('Created table stock_journals');
        }
        if ($this->db->tableExists('stock_journals') && ! $this->db->fieldExists('approved_at', 'stock_journals')) {
            $this->forge->addColumn('stock_journals', [
                'approved_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'approved_by'],
            ]);
            $this->note('Added stock_journals.approved_at');
        }
        if (! $this->db->tableExists('stock_journal_items')) {
            $this->forge->addField([
                'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'journal_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'direction' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'out'], // in|out
                'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'unit_code' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Nos'],
                'qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => 0],
                'counted_qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'null' => true],
                'book_qty' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'null' => true],
                'unit_cost' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('journal_id');
            $this->forge->createTable('stock_journal_items', true);
            $this->note('Created table stock_journal_items');
        }
    }

    private function seedDefaultLedgers(): void
    {
        if (! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $seed = [
            ['code' => 'CASH', 'name' => 'Cash', 'group_name' => 'Cash & Bank', 'nature' => 'asset', 'account_kind' => 'cash', 'is_cash_bank' => 1, 'is_system' => 1],
            ['code' => 'BANK', 'name' => 'Bank', 'group_name' => 'Cash & Bank', 'nature' => 'asset', 'account_kind' => 'bank', 'is_cash_bank' => 1, 'is_system' => 1],
            ['code' => 'SALES', 'name' => 'Sales', 'group_name' => 'Income', 'nature' => 'income', 'account_kind' => 'general', 'is_cash_bank' => 0, 'is_system' => 1],
            ['code' => 'PURCH', 'name' => 'Purchase', 'group_name' => 'Expenses', 'nature' => 'expense', 'account_kind' => 'general', 'is_cash_bank' => 0, 'is_system' => 1],
            ['code' => 'STOCK', 'name' => 'Stock / Inventory', 'group_name' => 'Current Assets', 'nature' => 'asset', 'account_kind' => 'general', 'is_cash_bank' => 0, 'is_system' => 1],
        ];
        $hasKind = $this->db->fieldExists('account_kind', Books::LEDGER_TABLE);
        foreach ($seed as $row) {
            $exists = $this->db->table(Books::LEDGER_TABLE)->where('code', $row['code'])->countAllResults();
            if ($exists > 0) {
                continue;
            }
            if (! $hasKind) {
                unset($row['account_kind']);
            }
            $this->db->table(Books::LEDGER_TABLE)->insert($row + [
                'opening_balance' => 0,
                'is_active'       => 1,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
            $this->note('Seeded ledger ' . $row['code']);
        }
        if ($this->db->tableExists('app_settings')) {
            $map = ['CASH' => 'default_cash_ledger_id', 'BANK' => 'default_bank_ledger_id', 'SALES' => 'default_sales_ledger_id'];
            foreach ($map as $code => $key) {
                $led = $this->db->table(Books::LEDGER_TABLE)->where('code', $code)->get()->getRow();
                if (! $led) {
                    continue;
                }
                $exists = $this->db->table('app_settings')->where('setting_key', $key)->countAllResults();
                if ($exists > 0) {
                    $cur = $this->db->table('app_settings')->where('setting_key', $key)->get()->getRow();
                    if ($cur && trim((string) $cur->setting_value) !== '') {
                        continue;
                    }
                    $this->db->table('app_settings')->where('setting_key', $key)->update(['setting_value' => (string) $led->id]);
                } else {
                    $this->db->table('app_settings')->insert([
                        'setting_key'   => $key,
                        'setting_value' => (string) $led->id,
                    ]);
                }
            }
        }
    }

    private function seedFormats(): void
    {
        if (! $this->db->tableExists('transaction_formats')) {
            return;
        }
        foreach ([
            ['type_code' => 'MSR', 'prefix' => 'MSR-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'SJ', 'prefix' => 'SJ-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'PS', 'prefix' => 'PS-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'RV', 'prefix' => 'RV-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'PV', 'prefix' => 'PV-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'CV', 'prefix' => 'CV-', 'next_number' => 1, 'pad_length' => 4],
            ['type_code' => 'JV', 'prefix' => 'JV-', 'next_number' => 1, 'pad_length' => 4],
        ] as $fmt) {
            if ($this->db->table('transaction_formats')->where('type_code', $fmt['type_code'])->countAllResults() > 0) {
                continue;
            }
            $this->db->table('transaction_formats')->insert($fmt);
            $this->note('Seeded transaction format ' . $fmt['type_code']);
        }
    }
}
