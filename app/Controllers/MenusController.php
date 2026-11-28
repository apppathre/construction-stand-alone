<?php

namespace App\Controllers;

use App\Services\MenuPlacementService;

/**
 * Manage Menu — ERP cotton-seed-oil tree UI on construction schema.
 */
class MenusController extends BaseController
{
    /** Menus that must stay active so the administrator cannot lock themselves out. */
    private const PROTECTED = [
        'dashboard', 'users', 'menus', 'roleGroups', 'userMenuAccess', 'widgets', 'myDashboardLayout',
    ];

    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }
        $modules = db_connect()->table('menu_modules')->where('is_active', 1)->orderBy('sort_order', 'asc')->get()->getResult();

        return $this->page('masters/menus', [
            'title'     => 'Menus',
            'subtitle'  => 'Manage Menu — nest groups, drag-reorder siblings. Access packs on Role Menu Groups.',
            'icon'      => 'bi-diagram-3',
            'modules'   => $modules,
            'protected' => self::PROTECTED,
            'canWrite'  => $this->can(self::ACL_APPROVE),
        ]);
    }

    /** Flat list shaped like ERP menuList for the tree UI. */
    public function list()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }

        return $this->jsonOk(['menuList' => $this->menuListPayload()]);
    }

    public function save()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $post = $this->request->getPost() ?? [];
        $id   = (int) ($post['id'] ?? $post['menuId'] ?? 0);

        // Map ERP modal field names → construction placement service.
        $mapped = [
            'label'      => (string) ($post['label'] ?? $post['menuName'] ?? ''),
            'icon'       => (string) ($post['icon'] ?? $post['menuIcon'] ?? 'bi-circle'),
            'parent_id'  => (int) ($post['parent_id'] ?? $post['menuMappedUnder'] ?? 0),
            'sort_order' => (int) ($post['sort_order'] ?? $post['menuPositionTarget'] ?? 0),
            'module_id'  => (int) ($post['module_id'] ?? $post['menuModuleId'] ?? 0),
            'controller' => (string) ($post['controller'] ?? $post['menuController'] ?? ''),
            'menu_key'   => (string) ($post['menu_key'] ?? ''),
            'is_group'   => (string) ($post['is_group'] ?? $post['isDropDownMenu'] ?? '0'),
            'is_active'  => (string) ($post['is_active'] ?? '1'),
        ];

        $place = new MenuPlacementService(db_connect());
        if ($id <= 0) {
            $result = $place->createRow($mapped);
        } else {
            $result = $place->saveRow($id, $mapped, self::PROTECTED);
        }

        if (! ($result['ok'] ?? false)) {
            return $this->jsonFail($result['message'] ?? 'Save failed.', 422);
        }

        return $this->jsonOk([
            'message'  => $result['message'] ?? 'Saved.',
            'id'       => $result['id'] ?? $id,
            'menuList' => $this->menuListPayload(),
        ]);
    }

    public function create()
    {
        return $this->save();
    }

    public function status()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $id     = (int) ($this->request->getPost('id') ?: $this->request->getPost('menuId'));
        $active = (int) ($this->request->getPost('is_active') ?? $this->request->getPost('updatedStatus') ?? 0);
        $active = $active === 1 ? 1 : 0;

        $db   = db_connect();
        $menu = $db->table('menu_main')->where('id', $id)->get()->getRow();
        if ($menu === null) {
            return $this->jsonFail('Menu not found.', 404);
        }
        if ($active === 0 && in_array((string) $menu->menu_key, self::PROTECTED, true)) {
            return $this->jsonFail('This menu is required and cannot be disabled.', 422);
        }
        $db->table('menu_main')->where('id', $id)->update(['is_active' => $active]);

        return $this->jsonOk([
            'message'  => $active ? 'Enabled.' : 'Disabled.',
            'menuList' => $this->menuListPayload(),
        ]);
    }

    public function relocate()
    {
        if ($deny = $this->guard(self::ACL_APPROVE, true)) {
            return $deny;
        }
        $menuId       = (int) ($this->request->getPost('menu_id') ?: $this->request->getPost('menuId'));
        $targetId     = (int) ($this->request->getPost('target_id') ?: $this->request->getPost('targetMenuId'));
        $insertBefore = in_array((string) $this->request->getPost('insert_before'), ['1', 'true', 'on'], true)
            || (string) $this->request->getPost('insertBefore') === '1';
        $result = (new MenuPlacementService(db_connect()))->relocateSibling($menuId, $targetId, $insertBefore);

        if (! ($result['ok'] ?? false)) {
            return $this->jsonFail($result['message'] ?? 'Move failed.', 422);
        }

        return $this->jsonOk([
            'message'  => $result['message'] ?? 'Moved.',
            'menuList' => $this->menuListPayload(),
        ]);
    }

    /**
     * ERP-shaped rows for the manage-menu tree.
     *
     * @return list<array<string,mixed>>
     */
    private function menuListPayload(): array
    {
        $place = new MenuPlacementService(db_connect());
        $rows  = $place->orderedTreeRows();
        $out   = [];
        foreach ($rows as $r) {
            $isGroup = ! empty($r->_isGroup);
            $out[]   = [
                'menuId'         => (int) $r->id,
                'menuName'       => (string) $r->label,
                'menuMappedUnder'=> (int) ($r->parent_id ?? 0),
                'menuLevel'      => (int) ($r->_depth ?? 0),
                'menuIcon'       => (string) ($r->icon ?? 'bi-circle'),
                'menuController' => (string) ($r->controller ?? ''),
                'menuPosition'   => (int) ($r->sort_order ?? 0),
                'menuModuleId'   => (int) ($r->module_id ?? 0),
                'menuRemark'     => '',
                'isDropDownMenu' => $isGroup ? '1' : '0',
                'menuStatus'     => (string) ((int) ($r->is_active ?? 0)),
                'menu_key'       => (string) ($r->menu_key ?? ''),
                'protected'      => in_array((string) ($r->menu_key ?? ''), self::PROTECTED, true),
            ];
        }

        return $out;
    }
}
