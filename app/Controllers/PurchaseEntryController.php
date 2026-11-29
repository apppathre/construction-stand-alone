<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\PurchaseEntryService;

class PurchaseEntryController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $svc = new PurchaseEntryService();
        $vendors = [];
        foreach ((new MasterCrudService())->list('vendors', ['where' => ['is_active' => 1], 'order' => 't.name ASC']) as $v) {
            $vendors[(int) $v['id']] = (string) $v['name'];
        }

        return $this->page('accounts/purchase_entry', [
            'title'    => 'Purchase Entry',
            'subtitle' => 'Bill vendor amounts after GRN receive. Stock stays on GRN; this posts Purchase / Vendor money.',
            'icon'     => 'bi-receipt-cutoff',
            'rows'     => $svc->list(),
            'vendors'  => $vendors,
            'unbilled' => $svc->unbilledGrns(),
            'canWrite' => $this->can(self::ACL_WRITE),
        ]);
    }

    public function get(int $id)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $row = (new PurchaseEntryService())->get($id);
        if (! $row) {
            return $this->jsonFail('Not found.', 404);
        }

        return $this->jsonOk(['row' => $row]);
    }

    public function unbilled()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $vendorId = (int) ($this->request->getGet('vendor_id') ?: 0);
        $grnId    = (int) ($this->request->getGet('grn_id') ?: 0);
        $svc      = new PurchaseEntryService();
        if ($grnId > 0) {
            return $this->jsonOk(['lines' => $svc->unbilledLinesForGrn($grnId)]);
        }

        return $this->jsonOk(['grns' => $svc->unbilledGrns($vendorId ?: null)]);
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
        $res = (new PurchaseEntryService())->save($this->request->getPost(), $lines, $id ?: null, $this->userId(), $post);

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }

    public function cancel()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new PurchaseEntryService())->cancel((int) $this->request->getPost('id'), $this->userId());

        return ($res['ok'] ?? false) ? $this->jsonOk($res) : $this->jsonFail($res['message'] ?? 'Failed', 422);
    }
}
