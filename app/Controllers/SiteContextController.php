<?php

namespace App\Controllers;

use App\Services\SiteContextService;

/** Switch the signed-in user's working site (stock store context). */
class SiteContextController extends BaseController
{
    public function switch()
    {
        $user = $this->checkUserValidity();
        if ($user === null) {
            return $this->jsonFail('Please sign in again.', 401);
        }
        $siteId = (int) ($this->request->getPost('site_id') ?: $this->request->getPost('location_id'));
        if ($siteId <= 0) {
            return $this->jsonFail('Choose a site.', 422);
        }
        $res = (new SiteContextService())->switchSite((int) $user->id, $siteId);

        return $res['ok'] ? $this->jsonOk($res) : $this->jsonFail($res['message'], 403);
    }
}
