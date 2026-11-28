<?php

namespace App\Controllers;

use App\Services\MenuAclService;

/**
 * Role Menu Groups — ACL packs with View/Add/Edit/Delete per menu.
 */
class RoleGroupsController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW, false, 'roleGroups')) {
            return $deny;
        }

        return $this->page('acl/role_groups', [
            'title'    => 'Role Menu Groups',
            'subtitle' => 'Access packs — checkbox tree + View / Add / Edit / Delete',
            'icon'     => 'bi-shield-lock',
            'canWrite' => $this->can(self::ACL_APPROVE),
        ]);
    }

    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true, 'roleGroups')) {
            return $deny;
        }
        $acl = new MenuAclService();

        return $this->jsonOk([
            'groups'   => $acl->groupListForUi(),
            'menuList' => $acl->menuTreeForGrouping(),
        ]);
    }

    public function detail()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true, 'roleGroups')) {
            return $deny;
        }
        $id     = (int) ($this->request->getPost('group_id') ?: $this->request->getGet('group_id'));
        $detail = (new MenuAclService())->groupDetail($id);
        if ($detail['group'] === null) {
            return $this->jsonFail('Group not found.', 404);
        }
        $g = $detail['group'];

        return $this->jsonOk([
            'group' => [
                'id'        => (int) $g->id,
                'name'      => (string) $g->name,
                'remark'    => (string) ($g->remark ?? ''),
                'role_code' => (string) $g->role_code,
                'is_active' => (int) ($g->is_active ?? 1),
                'protected' => (string) $g->role_code === 'ADMIN',
            ],
            'maps' => $detail['maps'],
        ]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true, 'roleGroups')) {
            return $deny;
        }
        $groupId = (int) $this->request->getPost('group_id');
        $name    = (string) $this->request->getPost('name');
        $remark  = (string) ($this->request->getPost('remark') ?? '');
        $menus   = array_values(array_filter(preg_split('/,/', (string) $this->request->getPost('selected_menu')) ?: [], static fn ($v) => $v !== '' && $v !== null));
        $access  = array_values(array_filter(preg_split('/,/', (string) $this->request->getPost('selected_access')) ?: [], static fn ($v) => $v !== '' && $v !== null));
        $result  = (new MenuAclService())->saveGroup($groupId, $name, $remark, $menus, $access);

        return ($result['ok'] ?? false)
            ? $this->jsonOk(['message' => $result['message'], 'id' => $result['id'] ?? $groupId, 'groups' => (new MenuAclService())->groupListForUi()])
            : $this->jsonFail($result['message'] ?? 'Save failed.', 422);
    }

    public function status()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true, 'roleGroups')) {
            return $deny;
        }
        $result = (new MenuAclService())->setGroupStatus(
            (int) $this->request->getPost('group_id'),
            (int) $this->request->getPost('is_active')
        );

        return ($result['ok'] ?? false)
            ? $this->jsonOk(['message' => $result['message'], 'groups' => (new MenuAclService())->groupListForUi()])
            : $this->jsonFail($result['message'] ?? 'Update failed.', 422);
    }
}
