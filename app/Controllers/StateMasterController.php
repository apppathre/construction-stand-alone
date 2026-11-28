<?php

namespace App\Controllers;

use App\Services\MasterCrudService;

/**
 * Combined State · District master (CSO-style tabs). One menu ACL: stateMaster.
 */
class StateMasterController extends BaseController
{
    private MasterCrudService $crud;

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
        $tab = strtolower(trim((string) ($this->request->getGet('tab') ?: 'states')));
        if (! in_array($tab, ['states', 'districts'], true)) {
            $tab = 'states';
        }

        return $this->page('masters/state_master', [
            'title'    => 'State Master',
            'subtitle' => 'State · District — India places for GST & party addresses',
            'icon'     => 'bi-geo-alt',
            'tab'      => $tab,
            'canWrite' => $this->can(self::ACL_WRITE),
            'canDelete'=> $this->can(self::ACL_APPROVE),
        ]);
    }

    public function statesData()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $status = $this->request->getGet('status');
        $q      = trim((string) ($this->request->getGet('q') ?: ''));
        $b      = db_connect()->table('states')->select('id, name, code, alpha, is_active')->orderBy('name');
        if ($status === '0' || $status === '1') {
            $b->where('is_active', (int) $status);
        }
        if ($q !== '') {
            $b->groupStart()->like('name', $q)->orLike('alpha', $q)->orLike('code', $q)->groupEnd();
        }

        return $this->jsonOk(['rows' => $b->get()->getResultArray()]);
    }

    public function districtsData()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $status  = $this->request->getGet('status');
        $stateId = (int) ($this->request->getGet('state_id') ?: 0);
        $q       = trim((string) ($this->request->getGet('q') ?: ''));
        $b       = db_connect()->table('districts d')
            ->select('d.id, d.name, d.code, d.state_id, d.is_active, s.name AS state_name')
            ->join('states s', 's.id = d.state_id', 'left')
            ->orderBy('s.name')
            ->orderBy('d.name');
        if ($stateId > 0) {
            $b->where('d.state_id', $stateId);
        }
        if ($status === '0' || $status === '1') {
            $b->where('d.is_active', (int) $status);
        }
        if ($q !== '') {
            $b->groupStart()->like('d.name', $q)->orLike('d.code', $q)->orLike('s.name', $q)->groupEnd();
        }

        return $this->jsonOk(['rows' => $b->get()->getResultArray()]);
    }

    public function saveState()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id   = (int) ($this->request->getPost('id') ?: 0) ?: null;
        $name = trim((string) $this->request->getPost('name'));
        $code = (int) $this->request->getPost('code');
        $alpha= strtoupper(trim((string) $this->request->getPost('alpha')));
        $active = $this->request->getPost('is_active') ? 1 : 0;
        if ($name === '' || $code < 1 || $code > 99) {
            return $this->jsonFail('State name and GST code (1–99) are required.', 422);
        }
        if ($this->crud->isDuplicate('states', 'code', (string) $code, $id)) {
            return $this->jsonFail('GST state code already exists.', 422);
        }
        $newId = $this->crud->save('states', [
            'name' => $name, 'code' => $code, 'alpha' => $alpha !== '' ? $alpha : null, 'is_active' => $active,
        ], $id);

        return $this->jsonOk(['id' => $newId, 'message' => 'State saved.']);
    }

    public function saveDistrict()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id      = (int) ($this->request->getPost('id') ?: 0) ?: null;
        $stateId = (int) $this->request->getPost('state_id');
        $name    = trim((string) $this->request->getPost('name'));
        $code    = strtoupper(trim((string) $this->request->getPost('code')));
        $active  = $this->request->getPost('is_active') ? 1 : 0;
        if ($stateId < 1 || $name === '') {
            return $this->jsonFail('State and district name are required.', 422);
        }
        if (db_connect()->table('states')->where('id', $stateId)->countAllResults() < 1) {
            return $this->jsonFail('Selected state was not found.', 422);
        }
        $newId = $this->crud->save('districts', [
            'state_id' => $stateId, 'name' => $name, 'code' => $code !== '' ? $code : null, 'is_active' => $active,
        ], $id);

        return $this->jsonOk(['id' => $newId, 'message' => 'District saved.']);
    }

    public function toggleState()
    {
        return $this->toggleRow('states');
    }

    public function toggleDistrict()
    {
        return $this->toggleRow('districts');
    }

    public function deleteState()
    {
        return $this->deleteRow('states', [['districts', 'state_id'], ['vendors', 'state_id'], ['customers', 'state_id']]);
    }

    public function deleteDistrict()
    {
        return $this->deleteRow('districts', [['vendors', 'district_id'], ['customers', 'district_id']]);
    }

    private function toggleRow(string $table)
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $id = (int) $this->request->getPost('id');
        $row = $this->crud->get($table, $id);
        if ($row === null) {
            return $this->jsonFail('Record not found.', 404);
        }
        $next = ((int) ($row['is_active'] ?? 0) === 1) ? 0 : 1;
        $this->crud->save($table, ['is_active' => $next], $id);

        return $this->jsonOk(['message' => $next === 1 ? 'Activated.' : 'Deactivated.', 'is_active' => $next]);
    }

    /** @param list<array{0:string,1:string}> $refs */
    private function deleteRow(string $table, array $refs)
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $id = (int) $this->request->getPost('id');
        if ($id <= 0 || $this->crud->get($table, $id) === null) {
            return $this->jsonFail('Record not found.', 404);
        }
        if ($this->crud->isReferenced($refs, $id)) {
            $this->crud->save($table, ['is_active' => 0], $id);

            return $this->jsonOk(['message' => 'In use — deactivated instead of deleted.', 'soft' => true]);
        }
        $this->crud->delete($table, $id);

        return $this->jsonOk(['message' => 'Deleted.']);
    }
}
