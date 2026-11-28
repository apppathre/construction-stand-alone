<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\ProjectUnitBookService;

/** Flat / unit inventory + allotment register (book no. & dates). */
class ProjectUnitsController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud      = new MasterCrudService();
        $projectId = (int) $this->request->getGet('project_id');
        $svc       = new ProjectUnitBookService();
        $units     = [];
        $types     = [];
        $project   = null;
        if ($projectId > 0) {
            $project = db_connect()->table('projects')->where('id', $projectId)->get()->getRowArray();
            if ($project !== null) {
                $units = $svc->units($projectId);
                $types = $svc->unitTypes($projectId);
            } else {
                $projectId = 0;
            }
        }

        return $this->page('projects/unit_book', [
            'title'     => 'Unit Allotment Book',
            'subtitle'  => 'Flat / unit inventory and allotment register — book no., entry no., and dates',
            'icon'      => 'bi-journal-bookmark',
            'projects'  => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'projectId' => $projectId,
            'project'   => $project,
            'units'     => $units,
            'types'     => $types,
            'statuses'  => ProjectUnitBookService::UNIT_STATUSES,
            'allotStatuses' => ProjectUnitBookService::ALLOT_STATUSES,
            'base'      => site_url('projectUnits'),
            'canWrite'  => $this->can(self::ACL_WRITE),
            'canDelete' => $this->can(self::ACL_APPROVE),
        ]);
    }

    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $projectId = (int) $this->request->getGet('project_id');
        $svc       = new ProjectUnitBookService();

        return $this->jsonOk([
            'rows'  => $projectId > 0 ? $svc->units($projectId) : [],
            'types' => $projectId > 0 ? $svc->unitTypes($projectId) : [],
        ]);
    }

    public function saveUnit()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new ProjectUnitBookService())->saveUnit($this->request->getPost() ?? []);

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function deleteUnit()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $res = (new ProjectUnitBookService())->deleteUnit((int) $this->request->getPost('id'));

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 404);
    }

    public function generate()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new ProjectUnitBookService())->generateFromMix((int) $this->request->getPost('project_id'));

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function saveAllotment()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new ProjectUnitBookService())->saveAllotment($this->request->getPost() ?? []);

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }
}
