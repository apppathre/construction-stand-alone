<?php

namespace App\Controllers;

use App\Services\DashWidgetService;
use App\Services\RoleAclService;

/**
 * Dashboard widget board (admin) + My dashboard layout (user showroom).
 */
class DeskController extends BaseController
{
    public function widgets()
    {
        if ($deny = $this->guard(self::ACL_VIEW, false, 'widgets')) {
            return $deny;
        }

        return $this->page('desk/widgets', [
            'title'    => 'Dashboard widgets',
            'subtitle' => 'Assign catalog widgets to job roles',
            'icon'     => 'bi-layout-wtf',
            'canWrite' => $this->can(self::ACL_APPROVE),
            'roles'    => RoleAclService::ROLES,
        ]);
    }

    public function widgetsData()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true, 'widgets')) {
            return $deny;
        }
        $svc      = new DashWidgetService();
        $roles    = $svc->listRoles();
        $roleCode = strtoupper((string) ($this->request->getGet('role') ?: ($roles[0]['id'] ?? 'ADMIN')));

        return $this->jsonOk([
            'roles'    => $roles,
            'selected' => $roleCode,
            'cards'    => $roleCode !== '' ? $svc->boardForRole($roleCode) : [],
        ]);
    }

    public function saveWidgets()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true, 'widgets')) {
            return $deny;
        }
        $roleCode = strtoupper((string) $this->request->getPost('role'));
        $raw      = $this->request->getPost('items');
        $items    = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
        $result   = (new DashWidgetService())->saveRoleBoard($roleCode, $items);

        return ($result['ok'] ?? false)
            ? $this->jsonOk(['message' => $result['message'], 'cards' => (new DashWidgetService())->boardForRole($roleCode)])
            : $this->jsonFail($result['message'] ?? 'Save failed.', 422);
    }

    public function myDashboardLayout()
    {
        $acl = $this->requireMenuAccess('myDashboardLayout', self::ACL_VIEW);
        if (! $acl['ok']) {
            $acl = $this->requireMenuAccess('dashboard', self::ACL_VIEW);
        }
        if (! $acl['ok']) {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', ['message' => 'Access denied']));
        }
        $this->acl = $acl;

        return $this->page('desk/my_dashboard_layout', [
            'title'    => 'My dashboard layout',
            'subtitle' => 'Show, hide, order, and size your widgets',
            'icon'     => 'bi-grid-1x2',
        ]);
    }

    public function myDashboardLayoutData()
    {
        $uid = $this->userId();
        if ($uid < 1) {
            return $this->jsonFail('Not signed in.', 401);
        }
        $role = strtoupper((string) session('user_role'));
        $svc  = new DashWidgetService();

        return $this->jsonOk([
            'cards' => $svc->editableLayoutForUser($uid, $role),
        ]);
    }

    public function saveMyDashboardLayout()
    {
        $uid = $this->userId();
        if ($uid < 1) {
            return $this->jsonFail('Not signed in.', 401);
        }
        $raw    = $this->request->getPost('items');
        $items  = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
        $result = (new DashWidgetService())->saveUserLayout($uid, $items);

        return ($result['ok'] ?? false)
            ? $this->jsonOk(['message' => $result['message']])
            : $this->jsonFail($result['message'] ?? 'Save failed.', 422);
    }
}
