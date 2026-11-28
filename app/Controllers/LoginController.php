<?php

namespace App\Controllers;

use App\Models\LoginModel;

class LoginController extends BaseController
{
    private const REMEMBER_SECONDS = 86400 * 365;

    private const SESSION_SECONDS = 21600;

    /** Password reset link / OTP validity. */
    private const RESET_TTL_SECONDS = 600;

    public function index()
    {
        return $this->loginPage();
    }

    public function loginPage()
    {
        $redirect = $this->safeRedirectTarget($this->request->getGet('redirect'));

        if (! empty($_COOKIE['_HEID'])) {
            $check = $this->checkUserValidity();
            if ($check !== null) {
                return redirect()->to(site_url($redirect ?: 'dashboard'));
            }
        }

        return view('auth/login', [
            'appName'  => 'Construction ERP',
            'appShort' => 'Construction',
            'title'    => 'Login',
            'redirect' => $redirect,
        ]);
    }

    public function loginme()
    {
        $email    = trim((string) $this->request->getPost('userid'));
        $password = (string) $this->request->getPost('password');
        $remember = $this->request->getPost('remember');

        $session = session();
        $cnt     = (int) ($session->getTempdata('login_attempt') ?? 0);
        if ($cnt >= 3) {
            return $this->response->setJSON([
                'status'   => 3,
                'msg'      => 'Too many attempts. Try again in a few minutes.',
                'redirect' => '',
            ]);
        }
        $session->setTempdata('login_attempt', $cnt + 1, 360);

        $loginModel = new LoginModel();
        $user       = $loginModel->checkLogin($email, $password);
        if ($user === null) {
            return $this->response->setJSON([
                'status'   => 2,
                'msg'      => 'Invalid email or password.',
                'redirect' => '',
            ]);
        }

        $rememberOn = ((string) $remember === '1' || $remember === 'on' || $remember === true);
        $ttl        = $rememberOn ? self::REMEMBER_SECONDS : self::SESSION_SECONDS;
        $clientIP   = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        $auth       = $loginModel->createSession((int) $user->id, $clientIP, $ttl);

        $this->setAuthCookies(
            convert_uuencode((string) $user->id),
            $auth['hash_tag'],
            $auth['sec_check'],
            $auth['session_token'],
            $auth['expiry']
        );

        $session->removeTempdata('login_attempt');
        $session->set([
            'user_id'   => (int) $user->id,
            'user_name' => (string) $user->name,
            'user_role' => (string) $user->role,
        ]);
        (new \App\Services\SiteContextService())->workingSiteId((int) $user->id);

        $redirect = $this->safeRedirectTarget(
            $this->request->getPost('redirect') ?: $this->request->getGet('redirect')
        ) ?: 'dashboard';

        return $this->response->setJSON([
            'status'   => 1,
            'msg'      => 'Login success',
            'redirect' => $redirect,
        ]);
    }

    public function logout()
    {
        return $this->userLogout();
    }

    public function forgotPassword()
    {
        if (! empty($_COOKIE['_HEID'])) {
            $check = $this->checkUserValidity();
            if ($check !== null) {
                return redirect()->to(site_url('dashboard'));
            }
        }

        return view('auth/forgot', [
            'appName'  => 'Construction ERP',
            'appShort' => 'Construction',
            'title'    => 'Forgot password',
        ]);
    }

    public function forgotPasswordAjax()
    {
        $email = trim((string) $this->request->getPost('email'));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'Enter a valid email address.']);
        }

        $loginModel = new LoginModel();
        $user       = $loginModel->findActiveByEmail($email);
        if ($user === null) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'No active account found for ' . $email]);
        }

        $tokenData = $loginModel->generatePasswordResetToken((int) $user->id);
        $resetUrl  = site_url('passwordResetMailBased')
            . '?tokenno=' . rawurlencode((string) $tokenData->token_no)
            . '&userid=' . rawurlencode((string) $user->id);

        // Local/dev: no SMTP required — return link + OTP so reset still works.
        $payload = [
            'status'    => 1,
            'msg'       => 'Reset code created. It expires in 10 minutes.',
            'reset_url' => $resetUrl,
            'dev_otp'   => (string) $tokenData->token_otp,
        ];

        try {
            $line = date('c') . ' reset for ' . $email . ' otp=' . $tokenData->token_otp . ' url=' . $resetUrl . PHP_EOL;
            file_put_contents(WRITEPATH . 'logs/password_reset.log', $line, FILE_APPEND);
        } catch (\Throwable $e) {
            // ignore log failures
        }

        return $this->response->setJSON($payload);
    }

    public function passwordResetMailBased()
    {
        $tokenno = trim((string) $this->request->getGet('tokenno'));
        $userid  = trim((string) $this->request->getGet('userid'));

        $loginModel    = new LoginModel();
        $validUserData = $loginModel->getValidUserDataForToken($tokenno, $userid);

        if ($validUserData === null) {
            return view('auth/reset_error', [
                'appName' => 'Construction ERP',
                'title'   => 'Invalid link',
                'message' => 'This reset link is invalid.',
            ]);
        }

        $age = time() - strtotime((string) $validUserData->token_time);
        if ($age >= self::RESET_TTL_SECONDS) {
            return view('auth/reset_error', [
                'appName' => 'Construction ERP',
                'title'   => 'Link expired',
                'message' => 'This reset link has expired (10 minutes). Request a new one.',
            ]);
        }

        return view('auth/reset_password', [
            'appName'  => 'Construction ERP',
            'appShort' => 'Construction',
            'title'    => 'Reset password',
            'tokenno'  => $tokenno,
            'userid'   => $userid,
            'userName' => (string) ($validUserData->name ?? ''),
        ]);
    }

    public function resetPasswordWithToken()
    {
        $tokenno     = trim((string) $this->request->getPost('tokenNo'));
        $userid      = trim((string) $this->request->getPost('userid'));
        $otp         = trim((string) $this->request->getPost('otp'));
        $pass        = (string) $this->request->getPost('pass');
        $confirmPass = (string) $this->request->getPost('confirmPass');

        if ($pass === '' || strlen($pass) < 6) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'Password must be at least 6 characters.']);
        }
        if ($pass !== $confirmPass) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'Password and confirm password do not match.']);
        }

        $loginModel = new LoginModel();
        $verify     = $loginModel->verifyTokenAndOtp($tokenno, $otp);
        if ($verify === null) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'Invalid reset code.']);
        }

        $validUserData = $loginModel->getValidUserDataForToken($tokenno, $userid);
        if ($validUserData === null) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'Invalid reset details.']);
        }

        $age = time() - strtotime((string) $validUserData->token_time);
        if ($age >= self::RESET_TTL_SECONDS) {
            return $this->response->setJSON(['status' => 2, 'msg' => 'Link expired. Request a new reset.']);
        }

        $loginModel->updatePassword((int) $validUserData->user_id, $pass);
        $loginModel->deleteResetToken((int) $verify->token_id);

        session()->setFlashdata('status', 'Password changed. You can sign in now.');

        return $this->response->setJSON([
            'status'   => 1,
            'msg'      => 'Password changed. You can sign in now.',
            'redirect' => 'login',
        ]);
    }

    private function safeRedirectTarget(?string $target): string
    {
        $target = trim((string) $target);
        if ($target === '' || strpos($target, '://') !== false || strncmp($target, '//', 2) === 0) {
            return '';
        }

        return preg_replace('/[^a-zA-Z0-9_-]/', '', explode('/', $target, 2)[0]) ?? '';
    }

    private function setAuthCookies(string $heid, string $hashTag, string $secCheck, string $sessionId, int $expiry): void
    {
        $opts = ['expires' => $expiry, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax'];
        setcookie('_HEID', $heid, $opts);
        setcookie('hashTag', $hashTag, $opts);
        setcookie('secCheck', $secCheck, $opts);
        setcookie('sessionId', $sessionId, $opts);
    }
}
