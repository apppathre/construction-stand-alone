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
