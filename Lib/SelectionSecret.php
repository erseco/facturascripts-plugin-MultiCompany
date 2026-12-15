<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;

/** A configured key takes precedence over the private per-installation key. */
final class SelectionSecret
{
    private static ?string $secret = null;

    public static function get(): string
    {
        if (null !== self::$secret) {
            return self::$secret;
        }

        $configured = Tools::config('multicompany_secret');
        if (null !== $configured) {
            return self::$secret = self::validate($configured);
        }

        return self::$secret = self::loadPrivateKey(self::privateDirectory());
    }

    /**
     * Replaces the generated key. Used when migrating from a version whose
     * secret was exposed: old selection tokens must stop being valid.
     */
    public static function rotateGeneratedKey(): void
    {
        if (null !== Tools::config('multicompany_secret')) {
            self::reset();
            return;
        }

        $directory = self::privateDirectory();
        $lock = @fopen($directory . '/selection.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('multicompany-secret-lock-failed');
        }

        try {
            $path = $directory . '/selection.key';
            $tmp = $path . '.rotate';
            $key = bin2hex(random_bytes(32));
            if (64 !== @file_put_contents($tmp, $key) || !chmod($tmp, 0600) || !rename($tmp, $path)) {
                @unlink($tmp);
                throw new \RuntimeException('multicompany-secret-write-failed');
            }
            self::reset();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function privateDirectory(): string
    {
        $base = realpath(sys_get_temp_dir());
        $root = realpath(empty($_SERVER['DOCUMENT_ROOT']) ? FS_FOLDER : $_SERVER['DOCUMENT_ROOT']);
        if (false === $base || false === $root || str_starts_with($base . '/', rtrim($root, '/') . '/')) {
            throw new \RuntimeException('multicompany-secret-unavailable');
        }

        $directory = $base . '/fs-multicompany-' . hash('sha256', realpath(FS_FOLDER));
        if (!@mkdir($directory, 0700) && (!is_dir($directory) || is_link($directory))) {
            throw new \RuntimeException('multicompany-secret-unavailable');
        }
        if (
            (fileperms($directory) & 0777) !== 0700
            || (function_exists('posix_geteuid') && fileowner($directory) !== posix_geteuid())
        ) {
            throw new \RuntimeException('multicompany-secret-permissions');
        }

        return $directory;
    }

    public static function loadPrivateKey(string $directory): string
    {
        $path = $directory . '/selection.key';
        $lock = @fopen($directory . '/selection.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('multicompany-secret-lock-failed');
        }
        try {
            clearstatcache(true, $path);
            if (!file_exists($path)) {
                $tmp = $path . '.new';
                $key = bin2hex(random_bytes(32));
                if (64 !== @file_put_contents($tmp, $key) || !chmod($tmp, 0600) || !rename($tmp, $path)) {
                    @unlink($tmp);
                    throw new \RuntimeException('multicompany-secret-write-failed');
                }
            }

            return self::validate(@file_get_contents($path));
        } finally {
            fclose($lock);
        }
    }

    private static function validate($key): string
    {
        if (!is_string($key) || !preg_match('/^[0-9a-f]{64}$/D', $key)) {
            throw new \RuntimeException('multicompany-secret-invalid');
        }

        return $key;
    }

    public static function reset(): void
    {
        self::$secret = null;
    }

    public static function sign(string $purpose, string $payload): string
    {
        return hash_hmac('sha256', $purpose . '|' . $payload, self::get());
    }

    public static function verify(string $purpose, string $payload, string $signature): bool
    {
        return hash_equals(self::sign($purpose, $payload), $signature);
    }
}
