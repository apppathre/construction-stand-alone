<?php

namespace App\Controllers;

use App\Services\DocumentAttachService;
use App\Services\MasterCrudService;
use App\Services\SiteContextService;
use App\Services\StockMovementService;
use App\Services\VoucherService;

/**
 * Shared screens + JSON endpoints for header/lines vouchers (PO, GRN, returns, transfers, issues, sales).
 *
 * uiConfig() keys: singular, subtitle, statuses[], headerFields[], lineColumns[], listColumns[], actions[status],
 *                  editable[], onhandField, linked, receive, filters[]
 */
abstract class VoucherController extends BaseController
{
    protected MasterCrudService $crud;

    abstract protected function service(): VoucherService;

    /** @return array<string,mixed> */
    abstract protected function uiConfig(): array;

    public function initController(
        \CodeIgniter\HTTP\RequestInterface $request,
        \CodeIgniter\HTTP\ResponseInterface $response,
        \Psr\Log\LoggerInterface $logger
    ) {
        parent::initController($request, $response, $logger);
        $this->crud = new MasterCrudService();
    }

    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $ui      = $this->applyWorkingSiteDefaults($this->uiConfig());
        $service = $this->service();
        // Form-first: do not paint the list on first load (CSO / TMS). List loads via AJAX.
        $filters = [
            'from' => date('Y-m-01'),
            'to'   => date('Y-m-d'),
        ];

        $headerNames = array_column($ui['headerFields'] ?? [], 'name');
        $listFilterKeys = [];
        if (in_array('project_id', $headerNames, true)) {
            $listFilterKeys[] = 'project_id';
        }
        if (in_array('vendor_id', $headerNames, true)) {
            $listFilterKeys[] = 'vendor_id';
        }
        if (count(array_intersect($headerNames, ['location_id', 'target_location_id', 'from_location_id'])) > 0) {
            $listFilterKeys[] = 'location_id';
        }

        return $this->page('inventory/voucher', [
            'subtitle'   => $ui['subtitle'] ?? null,
            'ui'         => $ui,
            'filters'    => $filters,
            'base'       => site_url($this->acl['controller']),
            'docType'    => $service->docType(),
            'canWrite'   => $this->can(self::ACL_WRITE),
            'canApprove' => $this->can(self::ACL_APPROVE),
            'items'      => $this->itemsCatalog(),
            'listFilterKeys' => $listFilterKeys,
            'filterProjects' => in_array('project_id', $listFilterKeys, true)
                ? $this->crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC')
                : [],
            'filterVendors' => in_array('vendor_id', $listFilterKeys, true)
                ? $this->crud->options('vendors', 'name', ['is_active' => 1], 'name ASC')
                : [],
            'filterLocations' => in_array('location_id', $listFilterKeys, true)
                ? (new SiteContextService())->allowedSites($this->userId())
                : [],
            'js'         => [
                'base'        => site_url($this->acl['controller']),
                'docType'     => $service->docType(),
                'singular'    => $ui['singular'],
                'lineColumns' => $ui['lineColumns'],
                'headerNames' => $headerNames,
                'listFilterKeys' => $listFilterKeys,
                'editable'    => $ui['editable'] ?? ['DRAFT'],
                'onhandField' => $ui['onhandField'] ?? null,
                'linked'      => $ui['linked'] ?? null,
                'receive'     => $ui['receive'] ?? false,
                'canWrite'    => $this->can(self::ACL_WRITE),
                'scanLoad'    => $this->autoScanLoadEnabled() && ! empty($ui['scanLoad']),
                'qtyKey'      => $ui['scanQtyKey'] ?? null,
                'taxKey'      => $ui['scanTaxKey'] ?? null,
            ],
        ]);
    }

    protected function autoScanLoadEnabled(): bool
    {
        try {
            return (new \App\Services\OrgSpecService())->bool('auto_scan_load', true);
        } catch (\Throwable) {
            return true;
        }
    }

    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }

        return $this->jsonOk(['rows' => $this->service()->listRows($this->filtersFromRequest())]);
    }

    public function get($id = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $data = $this->service()->find((int) $id);
        if ($data === null) {
            return $this->jsonFail('Document not found.', 404);
        }

        return $this->jsonOk($data);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $lines = json_decode((string) $this->request->getPost('lines'), true);
        if (! is_array($lines)) {
            return $this->jsonFail('Lines were not received correctly.', 422);
        }
        $id      = (int) $this->request->getPost('id') ?: null;
        $post    = $this->request->getPost() ?? [];
        if ($denySite = $this->assertPostedSitesAllowed($post)) {
            return $this->jsonFail($denySite, 403);
        }
        $service = $this->service();
        $result  = $service->save($post, $lines, $this->userId(), $id);
        if (! $result['ok']) {
            return $this->jsonFail($result['message'], 422);
        }

        $warnings = $result['warnings'] ?? [];
        $file     = $this->request->getFile('attachment');
        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            $att = (new DocumentAttachService())->store($service->docType(), (int) $result['id'], $file, $this->userId());
            if (! $att['ok']) {
                $warnings[] = 'Saved, but the attachment failed: ' . $att['message'];
            } else {
                // challan warning from afterSave is stale now
                $warnings = array_values(array_filter($warnings, static fn ($w) => stripos($w, 'No delivery challan') === false));
            }
        }

        return $this->jsonOk([
            'id'       => $result['id'],
            'number'   => $result['number'] ?? '',
            'message'  => $result['message'],
            'warnings' => $warnings,
        ]);
    }

    public function delete()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $res = $this->service()->delete((int) $this->request->getPost('id'));

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function submit()
    {
        return $this->runAction('submit');
    }

    public function approve()
    {
        return $this->runAction('approve');
    }

    /** Generic target-status endpoint: status = SUBMITTED | DRAFT | APPROVED | POSTED | CANCELLED | RECEIVED */
    public function postStatus()
    {
        $map = [
            'SUBMITTED' => 'submit', 'DRAFT' => 'reopen', 'APPROVED' => 'approve',
            'POSTED' => 'post', 'CANCELLED' => 'cancel', 'RECEIVED' => 'receive',
        ];
        $status = strtoupper((string) $this->request->getPost('status'));
        if (! isset($map[$status])) {
            return $this->jsonFail('Unknown target status.', 422);
        }

        return $this->runAction($map[$status]);
    }

    public function receive()
    {
        return $this->runAction('receive');
    }

    public function attach()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $service = $this->service();
        $id      = (int) $this->request->getPost('id');
        if ($service->find($id) === null) {
            return $this->jsonFail('Document not found.', 404);
        }
        $res = (new DocumentAttachService())->store($service->docType(), $id, $this->request->getFile('attachment'), $this->userId());

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function removeAttachment()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $service = $this->service();
        $ok      = (new DocumentAttachService())->delete(
            (int) $this->request->getPost('attachment_id'),
            $service->docType(),
            (int) $this->request->getPost('id')
        );

        return $ok ? $this->jsonOk(['message' => 'Attachment removed.']) : $this->jsonFail('Attachment not found.', 404);
    }

    /** GET ?location_id=&item_id= → on-hand buckets per unit */
    public function onhand()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $loc  = (int) $this->request->getGet('location_id');
        $item = (int) $this->request->getGet('item_id');
        if ($loc <= 0 || $item <= 0) {
            return $this->jsonOk(['buckets' => []]);
        }
        if (! (new SiteContextService())->userCanAccessSite($this->userId(), $loc)) {
            return $this->jsonFail('You do not have access to that site.', 403);
        }

        return $this->jsonOk(['buckets' => (new StockMovementService())->onHandBuckets($loc, $item)]);
    }

    protected function runAction(string $action)
    {
        $level = in_array($action, ['approve'], true) ? self::ACL_APPROVE : self::ACL_WRITE;
        if ($deny = $this->guard($level, true)) {
            return $deny;
        }
        $opts = [];
        if ($action === 'approve') {
            $opts['post'] = in_array((string) $this->request->getPost('post'), ['1', 'true'], true);
        }
        if ($action === 'receive') {
            $recv = $this->request->getPost('received');
            $opts['received'] = is_array($recv) ? $recv : [];
        }
        $res = $this->service()->transition((int) $this->request->getPost('id'), $action, $this->userId(), $opts);

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    /** @return array<string,string> */
    protected function filtersFromRequest(): array
    {
        $out = [];
        foreach (['status', 'from', 'to', 'q', 'project_id', 'vendor_id', 'location_id', 'start_date', 'end_date'] as $key) {
            $val = trim((string) ($this->request->getPost($key) ?? $this->request->getGet($key) ?? ''));
            if ($val === '') {
                continue;
            }
            // CSO aliases → construction from/to
            if ($key === 'start_date') {
                $out['from'] = $val;
                continue;
            }
            if ($key === 'end_date') {
                $out['to'] = $val;
                continue;
            }
            $out[$key] = $val;
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    protected function itemsCatalog(): array
    {
        $db    = db_connect();
        $units = [];
        foreach ($db->table('item_units')->orderBy('is_base', 'desc')->orderBy('unit_code')->get()->getResult() as $u) {
            $units[(int) $u->item_id][] = (string) $u->unit_code;
        }
        $out = [];
        foreach ($db->table('items')->orderBy('name')->get()->getResult() as $i) {
            $list  = $units[(int) $i->id] ?? [(string) $i->default_unit];
            $out[] = [
                'id'           => (int) $i->id,
                'sku'          => (string) $i->sku,
                'name'         => (string) $i->name,
                'default_unit' => (string) $i->default_unit,
                'units'        => $list,
                'gst_rate'     => (float) ($i->gst_rate ?? 0),
                'barcode'      => (string) ($i->barcode ?? ''),
                'active'       => (int) $i->is_active === 1,
            ];
        }

        return $out;
    }

    /**
     * Row buttons per status for the DRAFT -> SUBMITTED -> APPROVED (-> POSTED) workflow.
     *
     * @return array<string,list<array<string,mixed>>>
     */
    protected function workflowActions(bool $posts): array
    {
        $submit  = ['label' => 'Submit', 'url' => 'submit', 'icon' => 'bi-send', 'level' => 2];
        $reopen  = ['label' => 'Back to draft', 'url' => 'postStatus', 'params' => ['status' => 'DRAFT'], 'icon' => 'bi-arrow-counterclockwise', 'level' => 2];
        $approve = ['label' => 'Approve', 'url' => 'approve', 'icon' => 'bi-check2-circle', 'level' => 3, 'class' => 'btn-success'];
        $cancel  = ['label' => 'Cancel', 'url' => 'postStatus', 'params' => ['status' => 'CANCELLED'], 'icon' => 'bi-x-circle', 'level' => 2, 'confirm' => 'Cancel this document?'];

        if (! $posts) {
            return [
                'DRAFT'     => [$submit, $cancel],
                'SUBMITTED' => [$approve, $reopen],
                'APPROVED'  => [$cancel],
            ];
        }

        return [
            'DRAFT'     => [$submit, $cancel],
            'SUBMITTED' => [
                $approve,
                ['label' => 'Approve & post', 'url' => 'approve', 'params' => ['post' => 1], 'icon' => 'bi-lightning-charge', 'level' => 3, 'class' => 'btn-primary', 'confirm' => 'Approve and post to stock now?'],
                $reopen,
            ],
            'APPROVED'  => [
                ['label' => 'Post to stock', 'url' => 'postStatus', 'params' => ['status' => 'POSTED'], 'icon' => 'bi-box-arrow-in-down', 'level' => 2, 'class' => 'btn-primary', 'confirm' => 'Post this document to stock?'],
                $cancel,
            ],
        ];
    }

    /** @return array<int,string> */
    protected function opts(string $table, string $label = 'name', array $where = [], string $order = 'name ASC'): array
    {
        return $this->crud->options($table, $label, $where, $order);
    }

    protected function locationOptions(): array
    {
        return (new SiteContextService())->allowedSites($this->userId());
    }

    /** Prefill site fields from the shell working-site context. */
    protected function applyWorkingSiteDefaults(array $ui): array
    {
        $working = (new SiteContextService())->workingSiteId($this->userId());
        if ($working === null) {
            return $ui;
        }
        $siteFields = ['location_id', 'target_location_id', 'from_location_id'];
        foreach ($ui['headerFields'] ?? [] as $i => $field) {
            $name = (string) ($field['name'] ?? '');
            if (in_array($name, $siteFields, true) && ($field['default'] ?? '') === '') {
                $ui['headerFields'][$i]['default'] = (string) $working;
            }
        }

        return $ui;
    }

    /** @param array<string,mixed> $post */
    protected function assertPostedSitesAllowed(array $post): ?string
    {
        $svc = new SiteContextService();
        foreach (['location_id', 'target_location_id', 'from_location_id', 'to_location_id'] as $key) {
            $id = (int) ($post[$key] ?? 0);
            if ($id > 0 && ! $svc->userCanAccessSite($this->userId(), $id)) {
                return 'You do not have access to that site.';
            }
        }

        return null;
    }
}
