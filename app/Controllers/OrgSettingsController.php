<?php

namespace App\Controllers;

use App\Services\DocumentAttachService;
use App\Services\ImageResizeService;
use App\Services\OrgSpecService;

/**
 * Organisation settings — TMS store-settings pattern: clubs → sections, each form saves alone.
 */
class OrgSettingsController extends BaseController
{
    public function index()
    {
        if ($deny = $this->guard(self::ACL_VIEW)) {
            return $deny;
        }

        $specs    = new OrgSpecService();
        $specs->ensureDefaults();
        $catalog  = $specs->catalog();
        $settings = $specs->all();
        $openClub = (string) ($this->request->getGet('club') ?: array_key_first($catalog['clubs']));
        if (! isset($catalog['clubs'][$openClub])) {
            $openClub = (string) array_key_first($catalog['clubs']);
        }

        $states = [];
        if (db_connect()->tableExists('states')) {
            foreach (db_connect()->table('states')->where('is_active', 1)->orderBy('name')->get()->getResult() as $s) {
                $states[(int) $s->id] = (string) $s->name;
            }
        }

        return $this->page('masters/org_settings', [
            'title'    => 'Org Settings',
            'subtitle' => 'Company identity and construction business rules for this organisation',
            'icon'     => 'bi-gear',
            'catalog'  => $catalog,
            'settings' => $settings,
            'openClub' => $openClub,
            'states'   => $states,
            'logoUrl'  => ! empty($settings['org_logo'] ?? '')
                ? base_url('uploads/org/' . $settings['org_logo'])
                : null,
            'canWrite' => $this->can(self::ACL_WRITE),
        ]);
    }

    public function saveSection()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $section = trim((string) $this->request->getPost('section'));
        $specs   = new OrgSpecService();
        $result  = $specs->saveSection($section, $this->request->getPost());
        if (! ($result['ok'] ?? false)) {
            return $this->jsonFail($result['message'] ?? 'Could not save.', 422);
        }

        return $this->jsonOk(['message' => $result['message'] ?? 'Saved.']);
    }

    public function saveLogo()
    {
        if ($deny = $this->guard(self::ACL_WRITE, true)) {
            return $deny;
        }
        $file = $this->request->getFile('logo');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->jsonFail('Choose a logo image.', 422);
        }
        $dir = DocumentAttachService::uploadRoot() . 'org' . DIRECTORY_SEPARATOR;
        $res = (new ImageResizeService())->saveResized($file, $dir, 'logo', 320);
        if (! $res['ok']) {
            return $this->jsonFail($res['message'], 422);
        }

        $specs = new OrgSpecService();
        $old   = $specs->get('org_logo');
        if ($old !== '' && is_file($dir . $old)) {
            @unlink($dir . $old);
        }
        $this->putSetting('org_logo', $res['file']);

        return $this->jsonOk([
            'message' => 'Logo saved.',
            'logoUrl' => base_url('uploads/org/' . $res['file']),
        ]);
    }

    /** @deprecated Prefer saveSection; kept for older forms. */
    public function save()
    {
        return $this->saveSection();
    }

    private function putSetting(string $key, string $value): void
    {
        $db  = db_connect();
        $row = $db->table('app_settings')->where('setting_key', $key)->get()->getRow();
        if ($row) {
            $db->table('app_settings')->where('id', (int) $row->id)->update(['setting_value' => $value]);
        } else {
            $db->table('app_settings')->insert(['setting_key' => $key, 'setting_value' => $value]);
        }
    }
}
