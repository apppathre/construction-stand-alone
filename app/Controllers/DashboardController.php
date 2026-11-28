<?php

namespace App\Controllers;

use App\Services\DashWidgetService;

class DashboardController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW, false, 'dashboard')) {
            return $deny;
        }

        $uid  = $this->userId();
        $role = strtoupper((string) session('user_role'));
        $svc  = new DashWidgetService();
        $svc->seedCatalog();
        $widgets = $svc->widgetsForDashboard($uid, $role);

        // Preload non-lazy list widgets and KPI values for first paint.
        foreach ($widgets as &$w) {
            $code = (string) ($w['code'] ?? '');
            if (($w['category'] ?? '') === 'kpi' || str_starts_with($code, 'kpi_')) {
                $kpi           = $svc->kpiValue($code);
                $w['value']    = $kpi['value'] ?? '';
                $w['hint']     = $kpi['hint'] ?? '';
                $w['url']      = $kpi['url'] ?? '#';
                $w['lazy']     = false; // paint immediately; AJAX still available
            } elseif (str_starts_with($code, 'list_')) {
                $w['payload'] = $svc->listPayload($code);
            }
        }
        unset($w);

        return $this->page('dashboard/index', [
            'title'    => 'Dashboard',
            'subtitle' => 'Construction ERP overview',
            'icon'     => 'bi-speedometer2',
            'widgets'  => $widgets,
            'userName' => (string) session('user_name'),
        ]);
    }

    public function widgetKpi()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true, 'dashboard')) {
            return $deny;
        }
        $code = (string) ($this->request->getPost('code') ?: $this->request->getGet('code'));
        $kpi  = (new DashWidgetService())->kpiValue($code);

        return $this->jsonOk([
            'code'  => $code,
            'value' => $kpi['value'] ?? '',
            'hint'  => $kpi['hint'] ?? '',
            'url'   => $kpi['url'] ?? '',
        ]);
    }
}
