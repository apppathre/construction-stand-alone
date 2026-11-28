<?php

namespace App\Controllers;

use App\Services\MasterCrudService;
use App\Services\ReraProjectCheckService;

/** India RERA document checklist + submission follow-up per project. */
class ReraProjectCheckController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $crud      = new MasterCrudService();
        $projectId = (int) $this->request->getGet('project_id');
        $svc       = new ReraProjectCheckService();
        $rows      = [];
        $progress  = ['required' => 0, 'collected' => 0, 'submitted' => 0, 'accepted' => 0, 'pending' => 0];
        $project   = null;
        if ($projectId > 0) {
            $project = db_connect()->table('projects')->where('id', $projectId)->get()->getRowArray();
            if ($project !== null) {
                $rows     = $svc->ensureChecklist($projectId);
                $progress = $svc->progress($projectId);
            } else {
                $projectId = 0;
            }
        }

        return $this->page('projects/rera_check', [
            'title'     => 'RERA Project Check',
            'subtitle'  => 'Collect RERA documents, track submission, and keep optional papers for future reference',
            'icon'      => 'bi-clipboard-check',
            'projects'  => $crud->options('projects', "CONCAT(code, ' — ', name)", [], 'code ASC'),
            'projectId' => $projectId,
            'project'   => $project,
            'rows'      => $rows,
            'progress'  => $progress,
            'statuses'  => ReraProjectCheckService::STATUSES,
            'base'      => site_url('reraProjectCheck'),
            'canWrite'  => $this->can(self::ACL_WRITE),
        ]);
    }

    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $projectId = (int) $this->request->getGet('project_id');
        $svc       = new ReraProjectCheckService();
        $rows      = $projectId > 0 ? $svc->ensureChecklist($projectId) : [];

        return $this->jsonOk([
            'rows'     => $rows,
            'progress' => $projectId > 0 ? $svc->progress($projectId) : [],
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new ReraProjectCheckService())->saveRow(
            $this->request->getPost() ?? [],
            $this->request->getFile('attachment'),
            $this->userId()
        );

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 422);
    }

    public function removeAttachment()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $res = (new ReraProjectCheckService())->removeAttachment(
            (int) $this->request->getPost('attachment_id'),
            (int) $this->request->getPost('doc_id')
        );

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 404);
    }
}
