<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * CSO-style menu placement for construction schema (parent_id + sort_order).
 * Children stay attached via parent_id when a parent is moved; siblings are renumbered carefully.
 */
class MenuPlacementService
{
    private const MAX_DEPTH = 4;

    public function __construct(private BaseConnection $db)
    {
    }

    public function isFolder(object $m): bool
    {
        $key  = (string) ($m->menu_key ?? '');
        $ctrl = (string) ($m->controller ?? '');

        return str_starts_with($key, 'grp_') || str_ends_with($ctrl, 'Folder');
    }

    /** @return list<object> */
    public function allMenus(): array
    {
        return $this->db->table('menu_main m')
            ->select('m.*, mm.name AS module_name')
            ->join('menu_modules mm', 'mm.id = m.module_id', 'left')
            ->orderBy('COALESCE(m.parent_id, 0)', 'asc', false)
            ->orderBy('m.sort_order', 'asc')
            ->orderBy('m.id', 'asc')
            ->get()->getResult();
    }

    /**
     * Depth-first rows with _depth / _isGroup for the admin tree.
     *
     * @param list<object>|null $menus
     * @return list<object>
     */
    public function orderedTreeRows(?array $menus = null): array
    {
        $menus    = $menus ?? $this->allMenus();
        $byParent = [];
        foreach ($menus as $m) {
            $byParent[(int) ($m->parent_id ?? 0)][] = $m;
        }
        foreach ($byParent as $pid => $list) {
            usort($list, static function ($a, $b) {
                $sa = (int) ($a->sort_order ?? 0);
                $sb = (int) ($b->sort_order ?? 0);

                return $sa === $sb ? ((int) $a->id <=> (int) $b->id) : ($sa <=> $sb);
            });
            $byParent[$pid] = $list;
        }

        $out    = [];
        $walk   = function (int $parentId, int $depth) use (&$walk, &$out, $byParent): void {
            foreach ($byParent[$parentId] ?? [] as $row) {
                $row->_depth   = $depth;
                $row->_isGroup = $this->isFolder($row);
                $out[]         = $row;
                $walk((int) $row->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** @return array<int,string> */
    public function folderOptions(?array $menus = null): array
    {
        $out = [];
        foreach ($menus ?? $this->allMenus() as $m) {
            if ($this->isFolder($m)) {
                $indent = '';
                // Mild indent hint via depth walk would need map; keep flat labels + id.
                $out[(int) $m->id] = (string) $m->label;
            }
        }

        return $out;
    }

    /**
     * Create a leaf or group under a parent.
     *
     * @return array{ok:bool,message:string,id?:int}
     */
    public function createRow(array $input): array
    {
        $label = trim((string) ($input['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 120) {
            return ['ok' => false, 'message' => 'Label is required (max 120 characters).'];
        }
        $isGroup = in_array((string) ($input['is_group'] ?? '0'), ['1', 'on', 'true'], true);
        $icon    = trim((string) ($input['icon'] ?? '')) ?: ($isGroup ? 'bi-folder2' : 'bi-circle');
        if (! preg_match('/^bi-[a-z0-9-]+$/', $icon)) {
            return ['ok' => false, 'message' => 'Icon must be a Bootstrap icon class such as bi-box-seam.'];
        }
        $parentId = (int) ($input['parent_id'] ?? 0);
        $moduleId = (int) ($input['module_id'] ?? 0);
        $keyRaw   = trim((string) ($input['menu_key'] ?? $input['controller'] ?? ''));
        $ctrlRaw  = trim((string) ($input['controller'] ?? $keyRaw));

        if ($isGroup) {
            $key  = $keyRaw !== '' ? $keyRaw : ('grp_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label) ?? 'menu'));
            if (! str_starts_with($key, 'grp_')) {
                $key = 'grp_' . $key;
            }
            $ctrl = $ctrlRaw !== '' ? $ctrlRaw : (rtrim($key, '_') . 'Folder');
            if (! str_ends_with($ctrl, 'Folder')) {
                $ctrl .= 'Folder';
            }
        } else {
            $key  = $keyRaw !== '' ? $keyRaw : strtolower(preg_replace('/[^a-z0-9]+/i', '', $label) ?: 'menu');
            $ctrl = $ctrlRaw !== '' ? $ctrlRaw : $key;
            if ($key === '' || $ctrl === '') {
                return ['ok' => false, 'message' => 'Route / menu key is required for a link.'];
            }
        }
        $key  = substr($key, 0, 50);
        $ctrl = substr($ctrl, 0, 80);

        if ($this->db->table('menu_main')->where('menu_key', $key)->countAllResults() > 0) {
            return ['ok' => false, 'message' => 'Menu key already exists.'];
        }

        if ($parentId > 0) {
            $parent = $this->db->table('menu_main')->where('id', $parentId)->get()->getRow();
            if ($parent === null || ! $this->isFolder($parent)) {
                return ['ok' => false, 'message' => 'Parent must be an existing menu group.'];
            }
            if ($this->depthOf($parentId) + 1 > self::MAX_DEPTH) {
                return ['ok' => false, 'message' => 'Nesting would exceed maximum depth (' . self::MAX_DEPTH . ').'];
            }
            if ($moduleId < 1) {
                $moduleId = (int) ($parent->module_id ?? 0);
            }
        }
        if ($moduleId < 1) {
            $mod = $this->db->table('menu_modules')->orderBy('sort_order', 'asc')->get()->getRow();
            $moduleId = $mod ? (int) $mod->id : 1;
        }

        $this->db->transStart();
        try {
            $this->db->table('menu_main')->insert([
                'module_id'  => $moduleId,
                'menu_key'   => $key,
                'label'      => $label,
                'controller' => $ctrl,
                'icon'       => $icon,
                'sort_order' => 9999,
                'parent_id'  => $parentId > 0 ? $parentId : null,
                'is_active'  => 1,
            ]);
            $id = (int) $this->db->insertID();
            $posTarget = (int) ($input['sort_order'] ?? 0);
            $this->placeAmongSiblings($id, 0, $parentId, $posTarget);
            (new MenuAclService($this->db))->grantNewMenuToPacks($id);
            $this->db->transComplete();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        if ($this->db->transStatus() === false) {
            return ['ok' => false, 'message' => 'Could not create menu.'];
        }

        return ['ok' => true, 'message' => 'Menu created.', 'id' => $id];
    }

    /**
     * Save label/icon/active + place under parent at sibling index (1-based; 0 = append).
     *
     * @return array{ok:bool,message:string}
     */
    public function saveRow(int $id, array $input, array $protectedKeys = []): array
    {
        $menu = $this->db->table('menu_main')->where('id', $id)->get()->getRow();
        if ($menu === null) {
            return ['ok' => false, 'message' => 'Menu not found.'];
        }

        $label = trim((string) ($input['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 120) {
            return ['ok' => false, 'message' => 'Label is required (max 120 characters).'];
        }
        $icon = trim((string) ($input['icon'] ?? '')) ?: 'bi-circle';
        if (! preg_match('/^bi-[a-z0-9-]+$/', $icon)) {
            return ['ok' => false, 'message' => 'Icon must be a Bootstrap icon class such as bi-box-seam.'];
        }
        $active = in_array((string) ($input['is_active'] ?? '0'), ['1', 'on', 'true'], true) ? 1 : 0;
        if ($active === 0 && in_array((string) $menu->menu_key, $protectedKeys, true)) {
            return ['ok' => false, 'message' => 'This menu is required and cannot be disabled.'];
        }

        $oldParent = (int) ($menu->parent_id ?? 0);
        $newParent = (int) ($input['parent_id'] ?? 0);
        $posTarget = (int) ($input['sort_order'] ?? 0); // 1-based among siblings; 0 = append

        $check = $this->validateParent($id, $newParent, $menu);
        if ($check !== null) {
            return ['ok' => false, 'message' => $check];
        }

        $this->db->transStart();
        try {
            $payload = [
                'label'     => $label,
                'icon'      => $icon,
                'is_active' => $active,
                'parent_id' => $newParent > 0 ? $newParent : null,
            ];
            $moduleId = (int) ($input['module_id'] ?? 0);
            if ($moduleId > 0) {
                $payload['module_id'] = $moduleId;
            } elseif ($newParent > 0) {
                $parent = $this->db->table('menu_main')->where('id', $newParent)->get()->getRow();
                if ($parent && ! empty($parent->module_id)) {
                    $payload['module_id'] = (int) $parent->module_id;
                }
            }
            // Allow route rename on non-protected leaves (folders keep synthetic controllers).
            $ctrl = trim((string) ($input['controller'] ?? ''));
            if ($ctrl !== '' && ! in_array((string) $menu->menu_key, $protectedKeys, true) && ! $this->isFolder($menu)) {
                if (preg_match('/^[A-Za-z0-9_\\/-]+$/', $ctrl)) {
                    $payload['controller'] = substr($ctrl, 0, 80);
                }
            }
            $this->db->table('menu_main')->where('id', $id)->update($payload);
            $this->placeAmongSiblings($id, $oldParent, $newParent, $posTarget);
            $this->db->transComplete();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        if ($this->db->transStatus() === false) {
            return ['ok' => false, 'message' => 'Could not save menu placement.'];
        }

        return ['ok' => true, 'message' => 'Menu updated. Children stay under this group when it moves.'];
    }

    /**
     * Move menu as sibling of target (before/after). Entire subtree follows via parent_id.
     *
     * @return array{ok:bool,message:string}
     */
    public function relocateSibling(int $menuId, int $targetId, bool $insertBefore): array
    {
        if ($menuId <= 0 || $targetId <= 0 || $menuId === $targetId) {
            return ['ok' => false, 'message' => 'Invalid menu selection for move.'];
        }

        $moving = $this->db->table('menu_main')->where('id', $menuId)->get()->getRow();
        $target = $this->db->table('menu_main')->where('id', $targetId)->get()->getRow();
        if ($moving === null || $target === null) {
            return ['ok' => false, 'message' => 'Selected menu or target was not found.'];
        }

        $desc = $this->descendantIds($menuId);
        if (in_array($targetId, $desc, true)) {
            return ['ok' => false, 'message' => 'Cannot move a menu inside its own child tree.'];
        }

        $oldParent = (int) ($moving->parent_id ?? 0);
        $newParent = (int) ($target->parent_id ?? 0);
        $siblings  = $this->siblingRows($newParent, $menuId);
        $targetIndex = null;
        foreach ($siblings as $i => $s) {
            if ((int) $s->id === $targetId) {
                $targetIndex = $i;
                break;
            }
        }
        if ($targetIndex === null) {
            return ['ok' => false, 'message' => 'Could not resolve sibling position.'];
        }

        $check = $this->validateParent($menuId, $newParent, $moving);
        if ($check !== null) {
            return ['ok' => false, 'message' => $check];
        }

        $positionTarget = $insertBefore ? ($targetIndex + 1) : ($targetIndex + 2);

        $this->db->transStart();
        try {
            $payload = ['parent_id' => $newParent > 0 ? $newParent : null];
            if ($newParent > 0) {
                $parent = $this->db->table('menu_main')->where('id', $newParent)->get()->getRow();
                if ($parent && ! empty($parent->module_id)) {
                    $payload['module_id'] = (int) $parent->module_id;
                }
            }
            $this->db->table('menu_main')->where('id', $menuId)->update($payload);
            $this->placeAmongSiblings($menuId, $oldParent, $newParent, $positionTarget);
            $this->db->transComplete();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        if ($this->db->transStatus() === false) {
            return ['ok' => false, 'message' => 'Transaction failed while relocating menu.'];
        }

        return ['ok' => true, 'message' => 'Menu moved. Nested children kept their parent link.'];
    }

    /**
     * Renumber siblings under old and new parents. positionTarget: 1-based index among new siblings (0 = last).
     */
    public function placeAmongSiblings(int $menuId, int $oldParentId, int $newParentId, int $positionTarget = 0): void
    {
        $moving = $this->db->table('menu_main')->where('id', $menuId)->get()->getRow();
        if ($moving === null) {
            throw new \RuntimeException('Menu not found for placement.');
        }

        // New sibling list without mover, then splice.
        $siblings = $this->siblingRows($newParentId, $menuId);
        $count    = count($siblings);
        $index    = $positionTarget <= 0 ? ($count + 1) : max(1, min($positionTarget, $count + 1));
        array_splice($siblings, $index - 1, 0, [$moving]);

        $order = 1;
        foreach ($siblings as $row) {
            $this->db->table('menu_main')->where('id', (int) $row->id)->update(['sort_order' => $order]);
            $order++;
        }

        // Compact old parent's remaining children when parent changed.
        if ($oldParentId !== $newParentId) {
            $oldSiblings = $this->siblingRows($oldParentId, 0);
            $order = 1;
            foreach ($oldSiblings as $row) {
                if ((int) $row->id === $menuId) {
                    continue;
                }
                $this->db->table('menu_main')->where('id', (int) $row->id)->update(['sort_order' => $order]);
                $order++;
            }
        }
    }

    private function validateParent(int $menuId, int $newParentId, object $menu): ?string
    {
        if ($newParentId <= 0) {
            return null;
        }
        if ($newParentId === $menuId) {
            return 'A menu cannot be its own group.';
        }
        $parent = $this->db->table('menu_main')->where('id', $newParentId)->get()->getRow();
        if ($parent === null) {
            return 'Menu group not found.';
        }
        if (! $this->isFolder($parent)) {
            return 'Parent must be a menu group (dropdown folder).';
        }
        $desc = $this->descendantIds($menuId);
        if (in_array($newParentId, $desc, true)) {
            return 'Cannot nest a menu under its own child.';
        }

        $parentDepth = $this->depthOf($newParentId);
        $subDepth    = $this->maxDescendantDepth($menuId);
        if (($parentDepth + 1 + $subDepth) > self::MAX_DEPTH) {
            return 'Nesting here would exceed the maximum menu depth (' . self::MAX_DEPTH . ').';
        }

        return null;
    }

    /** @return list<object> */
    private function siblingRows(int $parentId, int $excludeId): array
    {
        $b = $this->db->table('menu_main')->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
        if ($parentId > 0) {
            $b->where('parent_id', $parentId);
        } else {
            $b->groupStart()->where('parent_id', null)->orWhere('parent_id', 0)->groupEnd();
        }
        if ($excludeId > 0) {
            $b->where('id !=', $excludeId);
        }

        return $b->get()->getResult();
    }

    /** @return list<int> */
    private function descendantIds(int $menuId): array
    {
        $all = $this->db->table('menu_main')->select('id, parent_id')->get()->getResult();
        $byParent = [];
        foreach ($all as $r) {
            $byParent[(int) ($r->parent_id ?? 0)][] = (int) $r->id;
        }
        $out = [];
        $walk = function (int $pid) use (&$walk, &$out, $byParent): void {
            foreach ($byParent[$pid] ?? [] as $cid) {
                $out[] = $cid;
                $walk($cid);
            }
        };
        $walk($menuId);

        return $out;
    }

    private function depthOf(int $menuId): int
    {
        $byId = [];
        foreach ($this->db->table('menu_main')->select('id, parent_id')->get()->getResult() as $r) {
            $byId[(int) $r->id] = (int) ($r->parent_id ?? 0);
        }
        $depth = 0;
        $cur   = $menuId;
        $guard = 0;
        while ($cur > 0 && isset($byId[$cur]) && $guard++ < 20) {
            $depth++;
            $cur = $byId[$cur];
        }

        return max(0, $depth - 1); // roots = 0
    }

    /** Extra depth below this node (0 if leaf). */
    private function maxDescendantDepth(int $menuId): int
    {
        $all = $this->db->table('menu_main')->select('id, parent_id')->get()->getResult();
        $byParent = [];
        foreach ($all as $r) {
            $byParent[(int) ($r->parent_id ?? 0)][] = (int) $r->id;
        }
        $max = 0;
        $walk = function (int $pid, int $d) use (&$walk, &$max, $byParent): void {
            foreach ($byParent[$pid] ?? [] as $cid) {
                $max = max($max, $d);
                $walk($cid, $d + 1);
            }
        };
        $walk($menuId, 1);

        return $max;
    }
}
