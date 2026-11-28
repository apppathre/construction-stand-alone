<?php

namespace App\Controllers;

/**
 * Cascade JSON for state → district pickers on forms.
 */
class GeographyController extends BaseController
{
    public function states()
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $rows = db_connect()->table('states')
            ->select('id, name, code, alpha')
            ->where('is_active', 1)
            ->orderBy('name')
            ->get()->getResultArray();

        return $this->jsonOk(['rows' => $rows]);
    }

    public function districts($stateId = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $stateId = (int) $stateId;
        $rows    = db_connect()->table('districts')
            ->select('id, name, code, state_id')
            ->where('state_id', $stateId)
            ->where('is_active', 1)
            ->orderBy('name')
            ->get()->getResultArray();

        return $this->jsonOk(['rows' => $rows]);
    }
}
