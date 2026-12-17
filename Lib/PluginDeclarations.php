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
 * Reads the multicompany.json files of the enabled plugins (contract v1,
 * docs/multicompany-json.md and docs/multicompany.schema.json):
 * {
 *   "version": 1,
 *   "models": {"Foo": "company", "FooLine": {"parent": "Foo", "key": "idfoo"}, "Bar": "shared"},
 *   "controllers": {"FooDashboard": "company"},
 *   "actions": {"EditFoo": ["my-action"], "*": ["shared-action"]}
 * }
 * A file without "version" is read as v1, as 0.5 did.
 */
final class PluginDeclarations
{
    public const VERSION = 1;

    private const CONTROLLER_POLICIES = ['admin', 'company', 'public', 'shared', 'unsupported'];

    private const MODEL_OWNERSHIP = ['admin', 'company', 'shared'];

    private const NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

    private const SECTIONS = ['models', 'controllers', 'actions'];

    /** @var array<string, array>|null */
    private static $sections;

    /** @return array<string, mixed> the merged section of every enabled plugin */
    public static function get(string $section): array
    {
        if (null === self::$sections) {
            self::$sections = [];
            foreach (self::files() as $json) {
                $data = json_decode($json, true);
                self::$sections = self::merge(self::$sections, self::trusted(is_array($data) ? $data : []));
            }
        }

        return self::$sections[$section] ?? [];
    }

    /**
     * What is wrong in each enabled plugin's file, for the administrator.
     *
     * @return array<string, string[]> plugin => problems
     */
    public static function report(): array
    {
        $report = [];
        foreach (self::files() as $plugin => $data) {
            $problems = self::problemsInJson($data);
            if (!empty($problems)) {
                $report[$plugin] = $problems;
            }
        }

        return $report;
    }

    /**
     * Checks one file against the contract.
     *
     * @param mixed $data the decoded file
     * @return string[] empty when the file is valid
     */
    public static function problems($data): array
    {
        if (false === is_array($data) || (array_is_list($data) && [] !== $data)) {
            return ['the file must hold a JSON object'];
        }

        $problems = [];
        if (array_key_exists('version', $data) && false === self::supportedVersion($data['version'])) {
            $problems[] = 'unsupported version ' . json_encode($data['version']) . ' (this MultiCompany reads version '
                . self::VERSION . '): every declaration of the file is ignored';
        }
        foreach (array_keys($data) as $key) {
            if ('version' !== $key && false === in_array($key, self::SECTIONS, true)) {
                $problems[] = 'unknown section "' . $key . '"';
            }
        }
        foreach (self::SECTIONS as $section) {
            if (false === array_key_exists($section, $data)) {
                continue;
            }
            if (false === is_array($data[$section]) || (array_is_list($data[$section]) && [] !== $data[$section])) {
                $problems[] = '"' . $section . '" must be a JSON object';
                continue;
            }
            foreach ($data[$section] as $name => $value) {
                $problem = self::entryProblem($section, $name, $value);
                if (null !== $problem) {
                    $problems[] = $section . '.' . $name . ': ' . $problem;
                }
            }
        }

        return $problems;
    }

    /**
     * The declarations a file contributes. An invalid entry, and every entry
     * of an unsupported version, is kept as null: it is not trusted, and it
     * also voids a matching declaration of another plugin.
     *
     * @param array<string, mixed> $data
     * @return array<string, array>
     */
    public static function trusted(array $data): array
    {
        $supported = false === array_key_exists('version', $data) || self::supportedVersion($data['version']);
        $trusted = [];
        foreach (self::SECTIONS as $section) {
            foreach (is_array($data[$section] ?? null) ? $data[$section] : [] as $name => $value) {
                $valid = $supported && null === self::entryProblem($section, $name, $value);
                if ($valid && is_array($value) && false === array_is_list($value)) {
                    // {"parent", "key"} in any property order is the same declaration
                    ksort($value);
                }
                $trusted[$section][$name] = $valid ? $value : null;
            }
        }

        return $trusted;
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

    /**
     * Checks a file as written. Decoded to PHP arrays, an empty object and an
     * empty list look the same; the contract (and the JSON Schema) only take
     * objects for the file and its sections.
     *
     * @return string[] empty when the file is valid
     */
    public static function problemsInJson(string $json): array
    {
        $data = json_decode($json, true);
        if (JSON_ERROR_NONE !== json_last_error()) {
            return ['not valid JSON'];
        }

        $shape = json_decode($json);
        if (false === is_object($shape)) {
            return ['the file must hold a JSON object'];
        }
        $problems = self::problems($data);
        foreach (self::SECTIONS as $section) {
            if (isset($shape->{$section}) && [] === $shape->{$section}) {
                $problems[] = '"' . $section . '" must be a JSON object';
            }
        }

        return $problems;
    }

    /** @param array<string, array>|null $sections null reads the plugins again */
    public static function setForTesting(?array $sections): void
    {
        self::$sections = $sections;
    }

    /** @param mixed $version */
    private static function supportedVersion($version): bool
    {
        return (is_int($version) || is_float($version)) && self::VERSION == $version;
    }

    /**
     * @param int|string $name
     * @param mixed $value
     */
    private static function entryProblem(string $section, $name, $value): ?string
    {
        $wildcard = 'actions' === $section && '*' === $name;
        if (false === is_string($name) || (1 !== preg_match(self::NAME, $name) && false === $wildcard)) {
            return 'invalid name';
        }

        if ('controllers' === $section) {
            return is_string($value) && in_array($value, self::CONTROLLER_POLICIES, true) ? null
                : 'expected one of ' . implode(', ', self::CONTROLLER_POLICIES);
        }

        if ('actions' === $section) {
            $valid = is_array($value) && array_is_list($value);
            $valid = $valid && [] === array_filter($value, static function ($action) {
                return false === is_string($action) || 1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $action);
            });
            return $valid ? null : 'expected a list of action names';
        }

        if (is_string($value) && in_array($value, self::MODEL_OWNERSHIP, true)) {
            return null;
        }
        $keys = is_array($value) ? array_keys($value) : [];
        sort($keys);
        $parent = ['key', 'parent'] === $keys && is_string($value['parent']) && is_string($value['key'])
            && 1 === preg_match(self::NAME, $value['parent']) && 1 === preg_match(self::NAME, $value['key']);

        return $parent ? null : 'expected one of ' . implode(', ', self::MODEL_OWNERSHIP)
            . ' or {"parent": Model, "key": column}';
    }

    /** @return array<string, string> plugin => its multicompany.json as written */
    private static function files(): array
    {
        $files = [];
        foreach (Plugins::enabled() as $pluginName) {
            $file = FS_FOLDER . '/Plugins/' . $pluginName . '/multicompany.json';
            if (is_file($file)) {
                $files[$pluginName] = (string)file_get_contents($file);
            }
        }

        return $files;
    }
}
