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
use FacturaScripts\Core\Lib\ExtendedController\BaseView;
use FacturaScripts\Core\Request;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\CorrigeCuentasES\Lib\AccountFixer;

/**
 * Extension of the ListCuenta controller to add account correction functionality.
 *
 * @author Jose Antonio Cuello Principal <yopli2000@gmail.com>
 *
 * @property User    $user
 * @property Request $request
 * @method   BaseView tab(string $viewName)
 */
class ListCuenta
{
    /**
     * Adds the "Corregir cuentas ES" button to the ListCuenta view toolbar.
     * The button opens the fix-accounts-esp modal and is only shown to admins.
     */
    public function createViews(): Closure
    {
        return function () {
            if (false === $this->user->admin
                || false === isset($this->views['ListCuenta'])
            ) {
                return;
            }

            $this->tab('ListCuenta')->addButton([
                'action' => 'fix-accounts-esp',
                'color' => 'warning',
                'icon' => 'fa-solid fa-wrench',
                'label' => 'fix-accounts-esp',
                'type' => 'modal',
            ]);
        };
    }

    /**
     * Intercepts the fix-accounts-esp action submitted by the modal form.
     * Loads and validates the selected exercise (must exist and be open),
     * then delegates to AccountFixer::exec(). Returns null for any other
     * action so the controller pipeline continues normally.
     */
    public function execPreviousAction(): Closure
    {
        return function (string $action): ?bool {
            if ($action !== 'fix-accounts-esp') {
                return null;
            }

            $code = $this->request->input('codejercicio', '');
            $exercise = Ejercicio::find($code);
            if (is_null($exercise) || false === $exercise->isOpened()) {
                Tools::log()->error('exercise-selected-error');
                return true;
            }

            AccountFixer::exec($exercise);
            return true;
        };
    }
}
