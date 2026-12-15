<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerAccessTrait;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;

/**
 * Demo-only account switcher.
 *
 * It verifies the real password with User::verifyPassword() and creates a
 * normal FacturaScripts session (same cookies and logkey rotation as Login).
 * It only accepts registered demo accounts and accounts without 2FA.
 * This controller is excluded from production packages.
 */
class DemoLogin extends Controller
{
    use ControllerAccessTrait;

    public function getPageData(): array
    {
        return [
            'name' => 'DemoLogin',
            'title' => 'demo-login',
            'icon' => 'fa-solid fa-users',
            'menu' => 'admin',
            'submenu' => null,
            'showonmenu' => false,
            'ordernum' => 100,
        ];
    }

    public function privateCore(&$response, $user, $permissions)
    {
        $this->prepareCore($response, $user, $permissions);
        $this->setTemplate(false);

        if (
            false === (bool)Tools::settings('MultiCompany', 'demo_enabled', false)
            || false === class_exists(DemoData::class)
        ) {
            $this->redirectToSelection();
        }

        if (false === $this->validateFormToken()) {
            $this->redirectToSelection();
        }

        $nick = (string)$this->request->input('nick', '');
        $password = (string)$this->request->input('password', '');
        $target = new User();
        if (
            false === DemoData::isDemoAccount($nick)
            || false === $target->load($nick)
            || false === (bool)$target->enabled
            || (bool)$target->two_factor_enabled
            || false === $target->verifyPassword($password)
        ) {
            Tools::log()->warning('login-password-fail');
            $this->redirectToSelection();
        }

        Session::set('user', $target);
        $target->newLogkey(Session::getClientIp(), $this->request->userAgent());
        if (false === $target->save()) {
            Tools::log()->warning('login-user-not-saved');
            $this->redirectToSelection();
        }

        $options = [
            'expires' => time() + (int)Tools::config('cookies_expire', 31536000),
            'path' => Tools::config('route', '/'),
            'domain' => '',
            'secure' => $this->request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        setcookie('fsNick', $target->nick, $options);
        setcookie('fsLogkey', $target->logkey, $options);
        setcookie('fsLang', $target->langcode, $options);
        CompanyContext::clearCookie($this->request->isSecure());

        header('Location: ' . CompanyGate::url('SelectCompany'));
        exit;
    }

    public function publicCore(&$response)
    {
        parent::publicCore($response);
        $response->header('Location', CompanyGate::url('login'));
        $this->setTemplate(false);
    }

    private function redirectToSelection(): void
    {
        header('Location: ' . CompanyGate::url('SelectCompany'));
        exit;
    }
}
