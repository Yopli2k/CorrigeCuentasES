<?php
/**
 * This file is part of CorrigeCuentasES plugin for FacturaScripts.
 * FacturaScripts     Copyright (C) 2015-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * CorrigeCuentasES   Copyright (C) 2026 Jose Antonio Cuello Principal <yopli2000@gmail.com>
 *
 * This program and its files are under the terms of the license specified in the LICENSE file.
 */
namespace FacturaScripts\Plugins\CorrigeCuentasES\Extension\Controller;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\CorrigeCuentasES\Lib\AccountFixer;

/**
 * Extension of the ListCuenta controller to add account correction functionality.
 *
 * @author Jose Antonio Cuello Principal <yopli2000@gmail.com>
 *
 * @property \FacturaScripts\Core\Model\User $user
 * @property \FacturaScripts\Core\Request $request
 * @method addButton(string $viewName, array $options): void
 */
class ListCuenta
{
    public function createViews(): Closure
    {
        return function () {
            if (false === $this->user->admin) {
                return;
            }

            if (false === isset($this->views['ListCuenta'])) {
                return;
            }

            $this->addButton('ListCuenta', [
                'action' => 'fix-accounts-esp',
                'color' => 'warning',
                'icon' => 'fa-solid fa-wrench',
                'label' => 'fix-accounts-esp',
                'type' => 'modal',
            ]);
        };
    }

    public function execPreviousAction(): Closure
    {
        return function (string $action) {
            if ($action !== 'fix-accounts-esp') {
                return null;
            }

            $codejercicio = $this->request->input('codejercicio', '');
            if (empty($codejercicio)) {
                Tools::log()->error('exercise-not-found');
                return null;
            }

            $fixer = new AccountFixer();
            $fixer->fix($codejercicio);
            return null;
        };
    }
}
