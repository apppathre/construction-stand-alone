<?php

/**
 * Match ACL row for the current controller.
 *
 * @param list<object> $menu
 */
function find_menu_access(array $menu, string $controller): ?object
{
    $controller = trim($controller);
    if ($controller === '') {
        return null;
    }

    foreach ($menu as $row) {
        if ((string) ($row->controller ?? '') === $controller) {
            return $row;
        }
    }

    return null;
}

/**
 * Nested nav tree from flat menu rows (module + parent_id).
 * Includes ancestor folder rows (CSO pattern) so nested groups stay expandable.
 *
 * @param list<object> $menu
 * @return list<array<string,mixed>>
 */
function build_nav_tree(array $menu, ?string $activeController = null): array
{
    if ($menu === []) {
        return [];
    }

    if ($activeController === null) {
        try {
            $activeController = (string) (service('uri')->getSegment(1) ?: '');
        } catch (Throwable $e) {
            $activeController = '';
        }
    }

    $byId = [];
    foreach ($menu as $row) {
        $id = (int) ($row->id ?? 0);
        if ($id > 0) {
            $byId[$id] = $row;
        }
    }

    // Include ancestor folders even when only leaves are ACL-mapped (CSO).
    try {
        $db = db_connect();
        $guard = 0;
        while ($guard++ < 8) {
            $missing = [];
            foreach ($byId as $row) {
                $parent = (int) ($row->parent_id ?? 0);
                if ($parent > 0 && ! isset($byId[$parent])) {
                    $missing[$parent] = true;
                }
            }
            if ($missing === []) {
                break;
            }
            $parents = $db->table('menu_main')
                ->whereIn('id', array_keys($missing))
                ->where('is_active', 1)
                ->get()->getResult();
            if ($parents === []) {
                break;
            }
            foreach ($parents as $row) {
                $byId[(int) $row->id] = $row;
            }
        }
    } catch (Throwable $e) {
        // Keep whatever we already have.
    }

    $childrenOf = [];
    foreach ($byId as $id => $row) {
        $parent = (int) ($row->parent_id ?? 0);
        if ($parent > 0 && ! isset($byId[$parent])) {
            $parent = 0;
        }
        $childrenOf[$parent][] = $id;
    }

    foreach ($childrenOf as $parent => $ids) {
        usort($ids, static function (int $a, int $b) use ($byId): int {
            $pa = (int) ($byId[$a]->sort_order ?? 0);
            $pb = (int) ($byId[$b]->sort_order ?? 0);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return $a <=> $b;
        });
        $childrenOf[$parent] = $ids;
    }

    $normalizeIcon = static function (string $icon): string {
        $icon = trim($icon);
        if ($icon === '') {
            return 'bi-circle';
        }
        if (strpos($icon, 'bi-') !== 0) {
            $icon = 'bi-' . ltrim($icon, '-');
        }

        return $icon;
    };

    $build = function (int $parentId) use (&$build, $byId, $childrenOf, $normalizeIcon, $activeController): array {
        $nodes = [];
        foreach ($childrenOf[$parentId] ?? [] as $id) {
            $row        = $byId[$id];
            $icon       = $normalizeIcon((string) ($row->icon ?? ''));
            $controller = (string) ($row->controller ?? '');
            $label      = (string) ($row->label ?? $controller);
            $childNodes = $build($id);
            $isActive   = $activeController !== '' && $controller === $activeController;

            if ($childNodes !== []) {
                $childActive = false;
                foreach ($childNodes as $child) {
                    if (! empty($child['active']) || ! empty($child['open'])) {
                        $childActive = true;
                        break;
                    }
                }
                $nodes[] = [
                    'label'      => $label,
                    'icon'       => $icon,
                    'controller' => $controller,
                    'children'   => $childNodes,
                    'active'     => $isActive || $childActive,
                    'open'       => $isActive || $childActive,
                ];
                continue;
            }

            $nodes[] = [
                'label'      => $label,
                'icon'       => $icon,
                'controller' => $controller,
                'url'        => site_url($controller),
                'active'     => $isActive,
            ];
        }

        return $nodes;
    };

    return $build(0);
}
