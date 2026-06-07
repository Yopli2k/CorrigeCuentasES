<?php
/**
 * This file is part of CorrigeCuentasES plugin for FacturaScripts.
 * FacturaScripts     Copyright (C) 2015-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * CorrigeCuentasES   Copyright (C) 2026 Jose Antonio Cuello Principal <yopli2000@gmail.com>
 *
 * This program and its files are under the terms of the license specified in the LICENSE file.
 */
namespace FacturaScripts\Plugins\CorrigeCuentasES;

use FacturaScripts\Core\Template\InitClass;

/**
 * @author Jose Antonio Cuello Principal <yopli2000@gmail.com>
 */
class Init extends InitClass
{
    public function init(): void
    {
        $this->loadExtension(new Extension\Controller\ListCuenta());
    }

    public function uninstall(): void
    {
    }

    public function update(): void
    {
    }
}
