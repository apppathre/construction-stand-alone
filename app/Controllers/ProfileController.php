<?php

namespace App\Controllers;

use App\Models\LoginModel;
use App\Services\DocumentAttachService;
use App\Services\ImageResizeService;

class ProfileController extends BaseController
{
    /** CSO-style Change Password menu → Profile password tab. */
    public function changePassword()
    {
        return redirect()->to(site_url('profile') . '#change-password');
    }

    public function index()
    {
        // Every signed-in user may open their own profile, even without a menu mapping.
        $this->acl = $this->requireMenuAccess('profile', 1);
        if (($this->acl['have'] ?? 0) < 1) {
            // Allow via changePassword ACL alias when profile row is missing.
            $this->acl = $this->requireMenuAccess('changePassword', 1);
        }
        $userId    = $this->userId();
        $user      = db_connect()->table('users')->where('id', $userId)->get()->getRow();
        if ($user === null) {
            return redirect()->to(site_url('login'));
        }

        $login    = new LoginModel();
        $sessions = $login->listSessionsForUser($userId, 15);
        $active   = 0;
        foreach ($sessions as $s) {
            if ((int) ($s->logged_status ?? 0) === 1) {
                $active++;
            }
        }

        return view('masters/profile', $this->portalData([
            'title'          => 'My Profile',
            'subtitle'       => 'Name, password, photo, and signed-in devices',
            'icon'           => 'bi-person-circle',
            'menu'           => $this->acl['menu'],
            'userData'       => $this->acl['userData'],
            'user'           => $user,
            'avatar'         => $user->avatar_path ? base_url('uploads/' . $user->avatar_path) : null,
            'sessions'       => $sessions,
            'activeSessions' => $active,
            'currentSession' => (string) ($_COOKIE['sessionId'] ?? ''),
        ]));
    }

    public function save()
    {
        $userId = $this->userId();
        $db     = db_connect();
        $user   = $db->table('users')->where('id', $userId)->get()->getRow();
        if ($user === null) {
            return $this->jsonFail('Not signed in.', 401);
        }

        $name = trim((string) $this->request->getPost('name'));
        if ($name === '' || mb_strlen($name) > 120) {
            return $this->jsonFail('Name is required (max 120 characters).', 422);
        }
        $update = ['name' => $name, 'updated_at' => date('Y-m-d H:i:s')];

        $new = (string) $this->request->getPost('new_password');
        if ($new !== '') {
            $current = (string) $this->request->getPost('current_password');
            if (! password_verify($current, (string) $user->password_hash)) {
                return $this->jsonFail('Current password is incorrect.', 422);
            }
            if (strlen($new) < 6) {
                return $this->jsonFail('New password must be at least 6 characters.', 422);
            }
            if ($new !== (string) $this->request->getPost('confirm_password')) {
                return $this->jsonFail('New password and confirmation do not match.', 422);
            }
            $update['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            // Sign out other devices after password change (CSO pattern).
            (new LoginModel())->revokeOtherSessionsForUser($userId, (string) ($_COOKIE['sessionId'] ?? ''));
        }

        $file = $this->request->getFile('avatar');
        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            $dir = DocumentAttachService::uploadRoot() . 'avatars' . DIRECTORY_SEPARATOR;
            $res = (new ImageResizeService())->saveResized($file, $dir, 'u' . $userId, 256);
            if (! $res['ok']) {
                return $this->jsonFail($res['message'], 422);
            }
            if ($user->avatar_path && is_file(DocumentAttachService::uploadRoot() . $user->avatar_path)) {
                @unlink(DocumentAttachService::uploadRoot() . $user->avatar_path);
            }
            $update['avatar_path'] = 'avatars/' . $res['file'];
        }

        $db->table('users')->where('id', $userId)->update($update);
        session()->set('user_name', $name);

        return $this->jsonOk(['message' => 'Profile updated.']);
    }

    public function revokeSession()
    {
        $userId = $this->userId();
        if ($userId <= 0) {
            return $this->jsonFail('Not signed in.', 401);
        }
        $token = trim((string) $this->request->getPost('session_token'));
        if ($token === '') {
            return $this->jsonFail('Invalid session.', 422);
        }
        if ($token === (string) ($_COOKIE['sessionId'] ?? '')) {
            return $this->jsonFail('Use Logout to end this device session.', 422);
        }
        if (! (new LoginModel())->revokeSessionForUser($userId, $token)) {
            return $this->jsonFail('Session not found or already ended.', 404);
        }

        return $this->jsonOk(['message' => 'Session ended.']);
    }

    public function revokeOtherSessions()
    {
        $userId = $this->userId();
        if ($userId <= 0) {
            return $this->jsonFail('Not signed in.', 401);
        }
        $n = (new LoginModel())->revokeOtherSessionsForUser(
            $userId,
            (string) ($_COOKIE['sessionId'] ?? '')
        );

        return $this->jsonOk(['message' => $n > 0 ? 'Other sessions signed out.' : 'No other active sessions.']);
    }
}
