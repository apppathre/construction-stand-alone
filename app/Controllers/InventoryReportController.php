<?php

namespace App\Controllers;

use App\Services\InventoryReportService;
use App\Services\MasterCrudService;
use App\Services\SiteContextService;

class InventoryReportController extends BaseController
{
    public function stockValuation()
    {
        return $this->show('valuation', 'Stock Valuation', 'stockValuation');
    }

    public function itemConsumption()
    {
        return $this->show('consumption', 'Item Consumption', 'itemConsumption');
    }

    public function purchaseRegister()
    {
        return $this->show('purchaseRegister', 'Purchase Register', 'purchaseRegister');
    }

    public function issueRegister()
    {
        return $this->show('issueRegister', 'Issue Register', 'issueRegister');
    }

    public function stockInTransit()
    {
        return $this->show('inTransit', 'In-transit Stock', 'stockInTransit');
    }

    private function show(string $report, string $title, string $menuKey)
    {
        if ($deny = $this->guard(self::ACL_VIEW, false, $menuKey)) {
            return $deny;
        }

        $sites   = new SiteContextService();
        $crud    = new MasterCrudService();
        $allowed = $sites->allowedSiteIds($this->userId());
        $from    = trim((string) ($this->request->getGet('from') ?? '')) ?: date('Y-m-01');
        $to      = trim((string) ($this->request->getGet('to') ?? '')) ?: date('Y-m-d');
        $f       = [
            'from' => $from,
            'to'   => $to,
        ];
        foreach (['location_id', 'item_id', 'project_id', 'vendor_id', 'contractor_id'] as $key) {
            $v = (int) $this->request->getGet($key);
            if ($v > 0) {
                $f[$key] = $v;
            }
        }
        if (! empty($f['location_id']) && ! in_array((int) $f['location_id'], $allowed, true) && ! $sites->isAdmin($this->userId())) {
            unset($f['location_id']);
        }
        if (empty($f['location_id'])) {
            $f['allowed_location_ids'] = $allowed;
        }
        $cat = trim((string) ($this->request->getGet('category') ?? ''));
        if ($cat !== '') {
            $f['category'] = $cat;
        }
        if ($this->request->getGet('include_sales') === '1') {
            $f['include_sales'] = true;
        }

        $svc  = new InventoryReportService();
        $data = match ($report) {
            'valuation'        => $svc->valuation($f),
            'consumption'      => $svc->consumption($f),
            'purchaseRegister' => $svc->purchaseRegister($f),
            'issueRegister'    => $svc->issueRegister($f),
            'inTransit'        => $svc->inTransit($f),
            default            => ['ok' => false, 'rows' => [], 'message' => 'Unknown report.'],
        };

        $categories = [];
        $db = db_connect();
        if ($db->tableExists('items')) {
            foreach ($db->query("SELECT DISTINCT category FROM items WHERE category IS NOT NULL AND category <> '' ORDER BY category")->getResult() as $c) {
                $categories[] = (string) $c->category;
            }
        }

        return $this->page('inventory/report', [
            'title'      => $title,
            'subtitle'   => 'Inventory report · date range and site filters',
            'icon'       => 'bi-file-earmark-bar-graph',
            'report'     => $report,
            'menuKey'    => $menuKey,
            'from'       => $from,
            'to'         => $to,
            'f'          => $f,
            'data'       => $data,
            'locations'  => $sites->allowedSites($this->userId()),
            'projects'   => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'items'      => $crud->options('items', "CONCAT(sku, ' — ', name)", ['is_active' => 1], 'name ASC'),
            'vendors'    => $crud->options('vendors', 'name', ['is_active' => 1], 'name ASC'),
            'contractors'=> $db->tableExists('contractors')
                ? $crud->options('contractors', 'name', ['is_active' => 1], 'name ASC')
                : [],
            'categories' => $categories,
        ]);
    }
}
