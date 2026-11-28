<?php

namespace App\Commands;

use App\Services\TruckReceiveService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class SmokeTruckReceive extends BaseCommand
{
    protected $group       = 'ERP';
    protected $name        = 'erp:smoke-truck';
    protected $description = 'Smoke-check Truck Receive → GRN + stock + suggest qty';

    public function run(array $params)
    {
        $db  = Database::connect();
        $svc = new TruckReceiveService($db);
        CLI::write('ready: ' . ($svc->ready() ? 'Y' : 'N'));
        $menu = $db->table('menu_main')->where('menu_key', 'truckReceive')->get()->getRow();
        CLI::write('menu: ' . ($menu ? $menu->label : 'MISSING'));
        CLI::write('TM TR: ' . $db->table('transaction_master')->where('type_code', 'TR')->countAllResults());

        $vendor = $db->table('vendors')->where('is_active', 1)->get()->getRowArray();
        $loc    = $db->table('locations')->get()->getRowArray();
        $item   = $db->table('items')->where('is_active', 1)->get()->getRowArray();
        $admin  = $db->table('users')->where('role', 'ADMIN')->get()->getRowArray();
        if (! $vendor || ! $loc || ! $item || ! $admin) {
            CLI::write('Skip post smoke — missing vendor/location/item/admin.', 'yellow');

            return;
        }

        $unit = (string) ($item['default_unit'] ?? 'Nos');
        $res  = $svc->save([
            'vendor_id'   => (int) $vendor['id'],
            'location_id' => (int) $loc['id'],
            'tr_date'     => date('Y-m-d'),
            'vehicle_no'  => 'SMOKE-TR',
            'arrived_at'  => date('Y-m-d H:i:s'),
            'challan_no'  => 'CH-SMOKE',
            'narration'   => 'erp:smoke-truck',
        ], [[
            'item_id'   => (int) $item['id'],
            'unit_code' => $unit,
            'qty'       => 7.5,
            'rate'      => 50,
        ]], null, (int) $admin['id'], true, null);

        if (! ($res['ok'] ?? false)) {
            CLI::error($res['message'] ?? 'save failed');

            return;
        }
        $row = $svc->get((int) $res['id']);
        CLI::write('posted ' . ($row['tr_number'] ?? '') . ' status=' . ($row['status'] ?? '') . ' grn_id=' . ($row['grn_id'] ?? ''));
        $moves = $db->table('stock_movements')
            ->where(['reference_type' => 'GRN', 'reference_id' => (int) ($row['grn_id'] ?? 0)])
            ->countAllResults();
        CLI::write('stock moves: ' . $moves);
        $sug = $svc->suggestQty((int) $vendor['id'], (int) $item['id'], (int) $loc['id']);
        CLI::write('suggest qty: ' . json_encode($sug));
        CLI::write('OK', 'green');
    }
}
