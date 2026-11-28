<?php

namespace Config;

/**
 * Construction dashboard widget catalog. Soft-seeded into dash_widget.
 */
class DashWidgets
{
    /**
     * @return list<array{
     *   code:string,title:string,description:string,category:string,view:string,
     *   icon:string,data_endpoint:string,default_width:int,default_height:int,
     *   min_width:int,sort:int
     * }>
     */
    public static function catalog(): array
    {
        return [
            // —— Inventory KPIs ——
            [
                'code'           => 'kpi_pending_pos',
                'title'          => 'Pending POs',
                'description'    => 'Open purchase orders awaiting progress',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-cart-plus',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 10,
            ],
            [
                'code'           => 'kpi_in_transit',
                'title'          => 'In-transit transfers',
                'description'    => 'Stock transfers dispatched but not received',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-arrow-left-right',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 20,
            ],
            [
                'code'           => 'kpi_low_stock',
                'title'          => 'Low stock',
                'description'    => 'Item+unit buckets below reorder level',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-exclamation-triangle',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 25,
            ],
            [
                'code'           => 'kpi_stock_movements',
                'title'          => 'Stock movements',
                'description'    => 'Total stock movement rows',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-journal-text',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 30,
            ],
            // —— Labor / projects KPIs ——
            [
                'code'           => 'kpi_open_wos',
                'title'          => 'Open work orders',
                'description'    => 'Contractor WOs still open or in progress',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-hammer',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 40,
            ],
            [
                'code'           => 'kpi_labor_due',
                'title'          => 'Labor balance due',
                'description'    => 'Unpaid contractor payment balance',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-cash-coin',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 50,
            ],
            [
                'code'           => 'kpi_labor_pending',
                'title'          => 'Labor awaiting approval',
                'description'    => 'Submitted khata + muster rows pending approve',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-hourglass-split',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 52,
            ],
            [
                'code'           => 'kpi_labor_today',
                'title'          => 'On-site today',
                'description'    => 'Labour attendance rows for today',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-people',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 54,
            ],
            [
                'code'           => 'kpi_active_projects',
                'title'          => 'Active projects',
                'description'    => 'Projects marked ACTIVE',
                'category'       => 'kpi',
                'view'           => 'dashboard/widgets/kpi_card',
                'icon'           => 'bi-building',
                'data_endpoint'  => 'dashboardWidgetKpi',
                'default_width'  => 3,
                'default_height' => 1,
                'min_width'      => 3,
                'sort'           => 55,
            ],
            // —— Inventory lists ——
            [
                'code'           => 'list_inventory_pipeline',
                'title'          => 'Inventory pipeline',
                'description'    => 'Open POs, in-transit, issues and returns this week',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/inventory_pipeline',
                'icon'           => 'bi-diagram-3',
                'data_endpoint'  => '',
                'default_width'  => 4,
                'default_height' => 3,
                'min_width'      => 3,
                'sort'           => 58,
            ],
            [
                'code'           => 'list_low_stock',
                'title'          => 'Low stock alerts',
                'description'    => 'Items below reorder level',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/low_stock',
                'icon'           => 'bi-box-seam',
                'data_endpoint'  => '',
                'default_width'  => 4,
                'default_height' => 3,
                'min_width'      => 3,
                'sort'           => 59,
            ],
            [
                'code'           => 'list_recent_pos',
                'title'          => 'Open purchase orders',
                'description'    => 'Recent open POs',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/recent_pos',
                'icon'           => 'bi-cart',
                'data_endpoint'  => '',
                'default_width'  => 6,
                'default_height' => 3,
                'min_width'      => 4,
                'sort'           => 60,
            ],
            // —— Labor / project lists ——
            [
                'code'           => 'list_labor_queue',
                'title'          => 'Labor approval queue',
                'description'    => 'Recent submitted khata and muster rows',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/labor_queue',
                'icon'           => 'bi-clipboard-check',
                'data_endpoint'  => '',
                'default_width'  => 4,
                'default_height' => 3,
                'min_width'      => 3,
                'sort'           => 65,
            ],
            [
                'code'           => 'list_project_pipeline',
                'title'          => 'Project status',
                'description'    => 'Projects by PLANNING / ACTIVE / ON_HOLD / COMPLETED',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/project_pipeline',
                'icon'           => 'bi-kanban',
                'data_endpoint'  => '',
                'default_width'  => 4,
                'default_height' => 3,
                'min_width'      => 3,
                'sort'           => 68,
            ],
            [
                'code'           => 'list_running_projects',
                'title'          => 'Running projects',
                'description'    => 'ACTIVE and ON_HOLD projects with WO progress',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/running_projects',
                'icon'           => 'bi-building-gear',
                'data_endpoint'  => '',
                'default_width'  => 8,
                'default_height' => 3,
                'min_width'      => 4,
                'sort'           => 69,
            ],
            [
                'code'           => 'list_wo_progress',
                'title'          => 'Work order progress',
                'description'    => 'Open WOs with progress bars',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/wo_progress',
                'icon'           => 'bi-bar-chart-steps',
                'data_endpoint'  => '',
                'default_width'  => 6,
                'default_height' => 3,
                'min_width'      => 4,
                'sort'           => 70,
            ],
            [
                'code'           => 'list_recent_moves',
                'title'          => 'Latest stock movements',
                'description'    => 'Recent stock ledger rows',
                'category'       => 'list',
                'view'           => 'dashboard/widgets/recent_moves',
                'icon'           => 'bi-clock-history',
                'data_endpoint'  => '',
                'default_width'  => 12,
                'default_height' => 3,
                'min_width'      => 6,
                'sort'           => 80,
            ],
        ];
    }

    /** @return array<string, array<string,mixed>> */
    public static function byCode(): array
    {
        $out = [];
        foreach (self::catalog() as $row) {
            $out[$row['code']] = $row;
        }

        return $out;
    }
}
