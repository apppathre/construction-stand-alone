<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\SiteContextService;
use App\Services\TruckReceiveService;

class TruckReceiveController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $sites = new SiteContextService();
        $uid   = $this->userId();
        $allowed = $sites->allowedSites($uid);
        $working = $sites->workingSiteId($uid);
        $svc     = new TruckReceiveService();
        $filters = [
            'vendor_id' => (int) ($this->request->getGet('vendor_id') ?: 0) ?: null,
            'status'    => $this->request->getGet('status') ?: null,
            'from'      => $this->request->getGet('from') ?: null,
            'to'        => $this->request->getGet('to') ?: null,
        ];
        $locIds = $sites->isAdmin($uid) ? null : array_map('intval', array_keys($allowed));

        $vendors = [];
        foreach ((new MasterCrudService())->list('vendors', ['where' => ['is_active' => 1], 'order' => 't.name ASC']) as $v) {
            $vendors[(int) $v['id']] = (string) $v['name'];
        }
        $items = [];
        foreach ((new MasterCrudService())->list('items', ['where' => ['is_active' => 1], 'order' => 't.name ASC', 'limit' => 2000]) as $i) {
            $items[] = [
                'id'   => (int) $i['id'],
                'name' => (string) $i['name'],
                'sku'  => (string) ($i['sku'] ?? ''),
                'unit' => (string) ($i['default_unit'] ?? $i['unit_code'] ?? 'Nos'),
            ];
        }

        return $this->page('inventory/truck_receive', [
            'title'       => 'Truck Receive',
            'subtitle'    => 'Site gate receive — vehicle, arrival/left times, qty. Posts stock via GRN; accounts bills later on Purchase Entry.',
            'icon'        => 'bi-truck',
            'rows'        => $svc->list($locIds, array_filter($filters)),
            'vendors'     => $vendors,
            'items'       => $items,
            'sites'       => $allowed,
            'workingSite' => $working,
            'filters'     => $filters,
            'canWrite'    => $this->can(self::ACL_WRITE),
        ]);
    }

    public function get(int $id)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $row = (new TruckReceiveService())->get($id);
        if (! $row) {
            return $this->jsonFail('Not found.', 404);
        }
        $sites = new SiteContextService();
        if (! $sites->userCanAccessSite($this->userId(), (int) $row['location_id'])) {
            return $this->jsonFail('Access denied for this site.', 403);
        }

        return $this->jsonOk(['row' => $row]);
    }

    public function suggestQty()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $vendorId = (int) $this->request->getGet('vendor_id');
        $itemId   = (int) $this->request->getGet('item_id');
        $locId    = (int) ($this->request->getGet('location_id') ?: 0) ?: null;

        return $this->jsonOk((new TruckReceiveService())->suggestQty($vendorId, $itemId, $locId));
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id    = (int) $this->request->getPost('id');
        $post  = (string) $this->request->getPost('do_post') === '1';
        $lines = json_decode((string) $this->request->getPost('lines'), true);
        if (! is_array($lines)) {
            $lines = [];
        }
        $file = $this->request->getFile('photo');
        $res  = (new TruckReceiveService())->save(
            $this->request->getPost(),
            $lines,
            $id ?: null,
            $this->userId(),
            $post,
            $file
        );

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }
}
