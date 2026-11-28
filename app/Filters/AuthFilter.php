<?php

namespace App\Filters;

use App\Models\LoginModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $loginModel = new LoginModel();
        $uri        = service('uri');
        $url        = $uri->getSegment(1);
        $urlToLand  = ! empty($url) ? site_url('login?redirect=' . rawurlencode($url)) : site_url('login');

        if (
            empty($_COOKIE['_HEID'])
            || empty($_COOKIE['hashTag'])
            || empty($_COOKIE['secCheck'])
            || empty($_COOKIE['sessionId'])
        ) {
            return redirect()->to($urlToLand);
        }

        $user = $loginModel->checkValidity();
        if ($user === null) {
            $this->clearLoginCookies($loginModel);

            return redirect()->to($urlToLand);
        }

        $session = session();
        if ((int) $session->get('user_id') !== (int) $user->id) {
            $session->set([
                'user_id'   => (int) $user->id,
                'user_name' => (string) $user->name,
                'user_role' => (string) $user->role,
            ]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function clearLoginCookies(LoginModel $loginModel): void
    {
        $past = ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax'];
        $sessionId = $_COOKIE['sessionId'] ?? null;
        foreach (['_HEID', 'hashTag', 'secCheck', 'sessionId'] as $name) {
            setcookie($name, '', $past);
        }
        if (! empty($sessionId)) {
            $loginModel->invalidateSession((string) $sessionId);
        }
        session()->destroy();
    }
}