<?php

namespace App\Controllers;

use App\Models\LoginModel;
use App\Models\MenuModel;
use App\Services\SiteContextService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * @property CLIRequest|IncomingRequest $request
 */
abstract class BaseController extends Controller
{
    protected $helpers = ['menu', 'form', 'url'];

    /** @var list<object>|null */
    private ?array $cachedUserMenu = null;

    private $cachedValidity = null;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
    }

    protected function userLogout(): ResponseInterface
    {
        $past = ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax'];
        foreach (['_HEID', 'hashTag', 'secCheck', 'sessionId'] as $name) {
            setcookie($name, '', $past);
        }
        $sessionId = $_COOKIE['sessionId'] ?? null;
        if (! empty($sessionId)) {
            (new LoginModel())->invalidateSession((string) $sessionId);
        }
        session()->destroy();
        $this->cachedUserMenu = null;
        $this->cachedValidity = null;

        return redirect()->to(site_url('login'));
    }

    protected function checkUserValidity(): ?object
    {
        if ($this->cachedValidity !== null) {
            return $this->cachedValidity ?: null;
        }

        if (
            empty($_COOKIE['_HEID'])
            || empty($_COOKIE['hashTag'])
            || empty($_COOKIE['secCheck'])
            || empty($_COOKIE['sessionId'])
        ) {
            $this->cachedValidity = false;

            return null;
        }

        $loginModel = new LoginModel();
        $user       = $loginModel->checkValidity();
        if ($user !== null) {
            $this->cachedValidity = $user;

            return $user;
        }

        $this->cachedValidity = false;
        $this->userLogout();

        return null;
    }

    /**
     * @return list<object>
     */
    protected function getUserMenuData(): array
    {
        if ($this->cachedUserMenu !== null) {
            return $this->cachedUserMenu;
        }

        $rows = (new MenuModel())->getUserMenuDetailData();
        $this->cachedUserMenu = is_array($rows) ? $rows : [];

        return $this->cachedUserMenu;
    }

    /**
     * @return array{ok:bool,menu:list<object>,userData:?object,controller:string,needed:int,have:int}
     */
    protected function requireMenuAccess(?string $controller = null, int $minExcess = 1): array
    {
        helper('menu');
        $menu = $this->getUserMenuData();
        $url  = $controller ?? service('uri')->getSegment(1);
        $url  = (string) $url;
        $hit  = find_menu_access($menu, $url);
        $have = (int) ($hit->mapped_excess ?? 0);
        $ok   = $hit !== null && $have >= max(1, $minExcess);

        return [
            'ok'         => $ok,
            'menu'       => $menu,
            'userData'   => $hit,
            'controller' => $url,
            'needed'     => max(1, $minExcess),
            'have'       => $have,
        ];
    }

    protected function portalData(array $extra = []): array
    {
        helper('menu');
        $menu             = array_key_exists('menu', $extra) ? $extra['menu'] : $this->getUserMenuData();
        $activeController = service('uri')->getSegment(1) ?: 'dashboard';
        $userData         = $extra['userData'] ?? ($menu[0] ?? $this->checkUserValidity());

        $orgName = 'Construction ERP';
        try {
            $row = db_connect()->table('app_settings')->where('setting_key', 'org_name')->get()->getRow();
            if ($row !== null && trim((string) $row->setting_value) !== '') {
                $orgName = trim((string) $row->setting_value);
            }
        } catch (\Throwable) {
        }

        $profileUser = [
            'name'   => (string) session('user_name'),
            'role'   => (string) session('user_role'),
            'email'  => '',
            'avatar' => '',
        ];
        try {
            $uid = (int) session('user_id');
            if ($uid > 0) {
                $urow = db_connect()->table('users')->select('name, email, role, avatar_path')->where('id', $uid)->get()->getRow();
                if ($urow !== null) {
                    $profileUser['name']  = (string) ($urow->name ?? $profileUser['name']);
                    $profileUser['email'] = (string) ($urow->email ?? '');
                    $profileUser['role']  = (string) ($urow->role ?? $profileUser['role']);
                    if (! empty($urow->avatar_path)) {
                        $profileUser['avatar'] = base_url('uploads/' . $urow->avatar_path);
                    }
                }
            }
        } catch (\Throwable) {
        }

        $uid     = (int) session('user_id') ?: $this->userId();
        $siteCtx = (new SiteContextService())->portalContext($uid);

        $payload = [
            'appName'          => $orgName,
            'appShort'         => 'Construction',
            'menu'             => $menu,
            'userData'         => $userData,
            'profileUser'      => $profileUser,
            'portalNavTree'    => build_nav_tree(is_array($menu) ? $menu : [], $activeController),
            'activeController' => $activeController,
            'pageHeading'      => $extra['title'] ?? 'Dashboard',
            'pageSubheading'   => $extra['subtitle'] ?? 'Construction management',
            'pageIcon'         => $extra['icon'] ?? 'bi-building',
            'workingSite'      => $siteCtx['workingSite'],
            'allowedSites'     => $siteCtx['allowedSites'],
            'canSwitchSite'    => $siteCtx['canSwitchSite'],
        ];

        if (isset($extra['title'])) {
            $payload['title']       = $extra['title'];
            $payload['pageHeading'] = $extra['title'];
        }

        return array_merge($payload, $extra);
    }

    /** ACL levels stored in menu_role_maps.excess */
    public const ACL_VIEW    = 1;
    public const ACL_WRITE   = 2;
    public const ACL_APPROVE = 3;

    /** @var array{ok:bool,menu:list<object>,userData:?object,controller:string,needed:int,have:int}|null */
    protected ?array $acl = null;

    /**
     * Checks menu ACL for the current first URI segment.
     * Returns null when allowed, otherwise a ready-to-send 403 response (HTML or JSON).
     */
    protected function guard(int $min = self::ACL_VIEW, bool $json = false, ?string $controller = null): ?ResponseInterface
    {
        $this->acl = $this->requireMenuAccess($controller, $min);
        if ($this->acl['ok']) {
            return null;
        }
        if ($json) {
            return $this->jsonFail('Access denied for this action.', 403);
        }

        return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', ['message' => 'Access denied']));
    }

    /**
     * Render a portal page. Call guard() first so menu/ACL data is available.
     */
    protected function page(string $view, array $data = []): string
    {
        $extra = $data;
        if ($this->acl !== null) {
            $extra['menu']     = $this->acl['menu'];
            $extra['userData'] = $this->acl['userData'];
            $extra['icon']     = $extra['icon'] ?? (string) ($this->acl['userData']->icon ?? 'bi-building');
            $extra['title']    = $extra['title'] ?? (string) ($this->acl['userData']->label ?? 'Portal');
        }
        $extra['aclLevel'] = (int) ($this->acl['have'] ?? 0);

        return view($view, $this->portalData($extra));
    }

    protected function userId(): int
    {
        $sessionId = (int) session()->get('user_id');
        if ($sessionId > 0) {
            return $sessionId;
        }
        $user = $this->checkUserValidity();

        return $user ? (int) $user->id : 0;
    }

    /** True when the current menu entry grants at least $level. */
    protected function can(int $level): bool
    {
        return (int) ($this->acl['have'] ?? 0) >= $level;
    }

    protected function jsonOk(array $body = [], int $code = 200): ResponseInterface
    {
        $body = array_merge(['ok' => true, 'status' => 1], $body);

        return $this->response->setStatusCode($code)->setJSON($body);
    }

    protected function jsonFail(string $message, int $code = 400, array $extra = []): ResponseInterface
    {
        return $this->response->setStatusCode($code)->setJSON(array_merge([
            'ok'      => false,
            'status'  => 0,
            'message' => $message,
            'msg'     => $message,
        ], $extra));
    }
}