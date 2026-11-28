<?php

namespace App\Controllers;

use App\Services\MenuAclService;
use App\Services\RoleAclService;

/**
 * User ↔ ACL pack assignment + job-role auto allocation.
 */
class UserMenuAccessController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW, false, 'userMenuAccess')) {
            return $deny;
        }

        return $this->page('acl/user_menu_access', [
            'title'    => 'User Menu Access',
            'subtitle' => 'Assign role packs to users · auto-allocate by job role',
            'icon'     => 'bi-person-check',
            'canWrite' => $this->can(self::ACL_APPROVE),
            'jobRoles' => RoleAclService::ROLES,
        ]);
    }

    public function data()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true, 'userMenuAccess')) {
            return $deny;
        }
        $acl = new MenuAclService();

        return $this->jsonOk([
            'users'      => $acl->userAccessBoard(),
            'groups'     => $acl->groupListForUi(),
            'auto'       => $acl->autoAllocBoard(),
            'job_roles'  => RoleAclService::ROLES,
            'group_opts' => array_map(static fn ($g) => [
                'id'   => (int) $g->id,
                'name' => (string) $g->name,
            ], $acl->activeGroupOptions()),
        ]);
    }

    public function saveUser()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true, 'userMenuAccess')) {
            return $deny;
        }
        $userId   = (int) $this->request->getPost('user_id');
        $groupIds = $this->request->getPost('group_ids');
        if (! is_array($groupIds)) {
            $raw      = (string) ($this->request->getPost('group_ids') ?? '');
            $groupIds = $raw === '' ? [] : preg_split('/,/', $raw);
        }
        $result = (new MenuAclService())->saveUserGroups($userId, $groupIds ?: []);

        return ($result['ok'] ?? false)
            ? $this->jsonOk(['message' => $result['message'], 'users' => (new MenuAclService())->userAccessBoard()])
            : $this->jsonFail($result['message'] ?? 'Save failed.', 422);
    }

    public function saveAuto()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true, 'userMenuAccess')) {
            return $deny;
        }
        $roleCode = (string) $this->request->getPost('role_code');
        $groupIds = $this->request->getPost('group_ids');
        if (! is_array($groupIds)) {
            $raw      = (string) ($this->request->getPost('group_ids') ?? '');
            $groupIds = $raw === '' ? [] : preg_split('/,/', $raw);
        }
        $result = (new MenuAclService())->saveAutoAlloc($roleCode, $groupIds ?: []);

        return ($result['ok'] ?? false)
            ? $this->jsonOk(['message' => $result['message'], 'auto' => (new MenuAclService())->autoAllocBoard()])
            : $this->jsonFail($result['message'] ?? 'Save failed.', 422);
    }
}
