<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Init;
use PHPUnit\Framework\TestCase;

final class InitLifecycleTest extends TestCase
{
    public function testLifecycleMethodsAreIdempotentAndSilent(): void
    {
        $this->expectOutputString('');

        $init = new Init();
        $init->init();
        $init->init();
        $init->update();
        $init->update();
        $init->uninstall();
    }
}
