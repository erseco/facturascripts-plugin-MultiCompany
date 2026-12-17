<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 *
 * Checks multicompany.json files against the integration contract, without
 * FacturaScripts: php bin/check-declarations.php multicompany.json [...]
 * Exit status 1 when any file has problems. The model, column and controller
 * names themselves can only be checked by MultiCompany at runtime.
 */

require __DIR__ . '/../Lib/PluginDeclarations.php';

use FacturaScripts\Plugins\MultiCompany\Lib\PluginDeclarations;

$status = count($argv) > 1 ? 0 : 2;
foreach (array_slice($argv, 1) as $file) {
    $problems = is_file($file)
        ? PluginDeclarations::problemsInJson((string)file_get_contents($file)) : ['not a readable file'];
    foreach ($problems as $problem) {
        fwrite(STDERR, $file . ': ' . $problem . PHP_EOL);
    }
    echo $file . ': ' . (empty($problems) ? 'ok' : count($problems) . ' problem(s)') . PHP_EOL;
    $status = empty($problems) ? $status : 1;
}

exit($status);
