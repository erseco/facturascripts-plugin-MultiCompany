<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Plugins;

/**
 * Reads the multicompany.json files of the enabled plugins:
 * {
 *   "controllers": {"Foo": "company"},
 *   "actions": {"EditFoo": ["my-action"], "*": ["shared-action"]},
 *   "models": {"Foo": "company", "FooLine": {"parent": "Foo", "key": "idfoo"}, "Bar": "shared"}
 * }
 */
final class PluginDeclarations
{
    /** @var array<string, array>|null */
    private static $sections;

    /** @return array<string, mixed> the merged section of every enabled plugin */
    public static function get(string $section): array
    {
        if (null === self::$sections) {
            self::$sections = [];
            foreach (Plugins::enabled() as $pluginName) {
                $file = FS_FOLDER . '/Plugins/' . $pluginName . '/multicompany.json';
                $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
                foreach (is_array($data) ? $data : [] as $name => $entries) {
                    if (is_array($entries)) {
                        self::$sections[$name] = array_merge_recursive(self::$sections[$name] ?? [], $entries);
                    }
                }
            }
        }

        return self::$sections[$section] ?? [];
    }

    /** @param array<string, array>|null $sections null reads the plugins again */
    public static function setForTesting(?array $sections): void
    {
        self::$sections = $sections;
    }
}
