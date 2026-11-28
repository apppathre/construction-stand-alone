<?php

namespace App\Controllers;

/**
 * Legacy Roles matrix — redirects to Role Menu Groups.
 */
class RolesController extends BaseController
{
    public function index()
    {
        return redirect()->to(site_url('roleGroups'));
    }

    public function list()
    {
        return redirect()->to(site_url('roleGroups/list'));
    }

    public function save()
    {
        return $this->jsonFail('Use Role Menu Groups to manage access packs.', 410);
    }
}
