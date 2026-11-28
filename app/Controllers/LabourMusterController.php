<?php

namespace App\Controllers;

use App\Services\LaborPeriodService;
use App\Services\LabourWageService;
use App\Services\MasterCrudService;

/** Daily muster attendance for wage labourers. */
class LabourMusterController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud      = new MasterCrudService();
        $projectId = (int) $this->request->getGet('project_id');
        $date      = (string) ($this->request->getGet('date') ?? date('Y-m-d'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $projects = $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC');
        if ($projectId <= 0 && $projects !== []) {
            $projectId = (int) array_key_first($projects);
        }
        $svc  = new LabourWageService();
        $data = $projectId > 0
            ? $svc->musterForDate($projectId, $date)
            : ['rows' => [], 'trial' => ['headcount' => 0, 'estimated' => 0, 'workers' => 0]];

        return $this->page('labor/muster', [
            'subtitle'  => 'Muster — mark present workers for the day',
            'rows'      => $data['rows'],
            'trial'     => $data['trial'],
            'projects'  => $projects,
            'projectId' => $projectId,
            'date'      => $date,
            'base'       => site_url('labourMuster'),
            'canWrite'   => $this->can(self::ACL_WRITE),
            'canApprove' => $this->can(self::ACL_APPROVE),
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $projectId = (int) $this->request->getPost('project_id');
        $date      = (string) $this->request->getPost('attend_date');
        $raw       = $this->request->getPost('rows');
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }
        if (! is_array($raw)) {
            $raw = [];
        }
        $res = (new LabourWageService())->saveMuster($projectId, $date, $raw, $this->userId());

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    /** POST project_id, attend_date, status=APPROVED|REJECTED, reason? */
    public function setStatus()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $res = (new LaborPeriodService())->setMusterStatus(
            (int) $this->request->getPost('project_id'),
            (string) $this->request->getPost('attend_date'),
            (string) $this->request->getPost('status'),
            $this->userId(),
            $this->request->getPost('reason')
        );

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }
}
