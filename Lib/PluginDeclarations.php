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
                self::$sections = self::merge(self::$sections, is_array($data) ? $data : []);
            }
        }

        return self::$sections[$section] ?? [];
    }

    /**
     * Adds one plugin's declarations: action lists are joined, the same
     * declaration twice stands, and contradicting declarations become null, so
     * that neither plugin wins and the entry is ignored.
     *
     * @param array<string, array> $sections
     * @param array<string, mixed> $data
     * @return array<string, array>
     */
    public static function merge(array $sections, array $data): array
    {
        foreach ($data as $name => $entries) {
            foreach (is_array($entries) ? $entries : [] as $key => $value) {
                $current = $sections[$name][$key] ?? null;
                if (false === array_key_exists($key, $sections[$name] ?? [])) {
                    $sections[$name][$key] = $value;
                } elseif (is_array($current) && array_is_list($current) && is_array($value) && array_is_list($value)) {
                    $sections[$name][$key] = array_values(array_unique(array_merge($current, $value), SORT_REGULAR));
                } elseif ($current !== $value) {
                    $sections[$name][$key] = null;
                }
            }
        }

        return $sections;
    }

    /** @param array<string, array>|null $sections null reads the plugins again */
    public static function setForTesting(?array $sections): void
    {
        self::$sections = $sections;
    }
}
