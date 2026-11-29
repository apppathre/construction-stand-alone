<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\SiteContextService;
use App\Services\StockMovementService;

/** Read-only stock views: on-hand matrix (item/unit × location) and movement history. */
class StockLedgerController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud    = new MasterCrudService();
        $sites   = new SiteContextService();
        $service = new StockMovementService();
        $tab     = $this->request->getGet('tab') === 'history' ? 'history' : 'matrix';
        $f       = $this->filters($sites);
        $db      = db_connect();
        $allowed = $sites->allowedSites($this->userId());

        $categories = [];
        foreach ($db->query("SELECT DISTINCT category FROM items WHERE category IS NOT NULL AND category <> '' ORDER BY category")->getResult() as $c) {
            $categories[] = (string) $c->category;
        }

        return $this->page('inventory/stock_ledger', [
            'subtitle'  => 'On-hand is the sum of movements per site, item and unit — limited to your allocated sites.',
            'tab'       => $tab,
            'f'         => $f,
            'locations' => $allowed,
            'projects'  => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'items'     => $crud->options('items', "CONCAT(sku, ' — ', name)", [], 'name ASC'),
            'categories' => $categories,
            'types'     => $this->movementTypes(),
            'matrix'    => $tab === 'matrix' ? $service->matrix($f) : ['locations' => [], 'rows' => []],
            'history'   => $tab === 'history' ? $service->history($f) : [],
        ]);
    }

    /** GET stockLedger/onhand?location_id=&item_id=&unit_code= */
    public function onhand()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $loc  = (int) $this->request->getGet('location_id');
        $item = (int) $this->request->getGet('item_id');
        $unit = (string) $this->request->getGet('unit_code');
        $svc  = new StockMovementService();
        if ($loc <= 0 || $item <= 0) {
            return $this->jsonFail('location_id and item_id are required.', 422);
        }
        if (! (new SiteContextService())->userCanAccessSite($this->userId(), $loc)) {
            return $this->jsonFail('You do not have access to that site.', 403);
        }

        return $this->jsonOk($unit !== ''
            ? ['qty' => $svc->onHand($loc, $item, $unit), 'unit_code' => $unit]
            : ['buckets' => $svc->onHandBuckets($loc, $item)]);
    }

    /** GET stockLedger/history (same filters as the screen) */
    public function history()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }

        return $this->jsonOk(['rows' => (new StockMovementService())->history($this->filters(new SiteContextService()))]);
    }

    /** @return array<string,mixed> */
    private function filters(?SiteContextService $sites = null): array
    {
        $sites ??= new SiteContextService();
        $allowed = $sites->allowedSiteIds($this->userId());
        $f       = [];
        foreach (['location_id', 'project_id', 'item_id'] as $key) {
            $v = (int) $this->request->getGet($key);
            if ($v > 0) {
                $f[$key] = $v;
            }
        }
        if (! empty($f['location_id']) && ! in_array((int) $f['location_id'], $allowed, true)) {
            unset($f['location_id']);
        }
        if (empty($f['location_id'])) {
            $working = $sites->workingSiteId($this->userId());
            if ($working !== null) {
                $f['location_id'] = $working;
            } elseif ($allowed !== []) {
                $f['allowed_location_ids'] = $allowed;
            } else {
                $f['location_id'] = -1; // no access → empty matrix
            }
        }
        foreach (['category', 'search', 'movement_type', 'from', 'to'] as $key) {
            $v = trim((string) ($this->request->getGet($key) ?? ''));
            if ($v !== '') {
                $f[$key] = $v;
            }
        }
        if ($this->request->getGet('hide_zero') === '1') {
            $f['hide_zero'] = true;
        }
        $limit = (int) $this->request->getGet('limit');
        if ($limit > 0) {
            $f['limit'] = $limit;
        }

        return $f;
    }

    /** @return list<string> */
    private function movementTypes(): array
    {
        return [
            StockMovementService::GRN_IN,
            StockMovementService::PURCHASE_RETURN_OUT,
            StockMovementService::TRANSFER_OUT,
            StockMovementService::TRANSFER_IN,
            StockMovementService::TRANSFER_CANCEL,
            StockMovementService::ISSUE_OUT,
            StockMovementService::RETURN_IN,
            StockMovementService::RETURN_OUT,
            StockMovementService::SALE_OUT,
            StockMovementService::SALE_RETURN_IN,
            StockMovementService::JOURNAL_OUT,
            StockMovementService::JOURNAL_IN,
            StockMovementService::PHYSICAL_OUT,
            StockMovementService::PHYSICAL_IN,
        ];
    }
}
