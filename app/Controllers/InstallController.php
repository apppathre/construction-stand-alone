<?php

namespace App\Controllers;

class InstallController extends BaseController
{
    public function index()
    {
        if (service('install')->ready()) {
            return redirect()->to(site_url('login'));
        }

        return view('install/index', [
            'title'   => 'Database Install',
            'appName' => 'Construction ERP',
            'error'   => session()->getFlashdata('error'),
            'status'  => [],
            'changes' => session()->getFlashdata('install_changes') ?? [],
        ]);
    }

    public function run()
    {
        if (service('install')->ready()) {
            return redirect()->to(site_url('login'));
        }

        $result = service('install')->install();
        if (! $result['ok']) {
            return redirect()->to(site_url('install'))->with('error', $result['message']);
        }

        return view('install/index', [
            'title'   => 'Database Install',
            'appName' => 'Construction ERP',
            'error'   => null,
            'status'  => $result['status'] ?? [],
            'changes' => $result['changes'] ?? [],
            'done'    => true,
            'message' => $result['message'] ?? 'Install complete.',
        ]);
    }
}