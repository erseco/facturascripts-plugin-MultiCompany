<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;

/**
 * Server-only installation secret used to sign company selection tokens.
 *
 * It is generated with random_bytes() the first time it is needed and stored
 * in MyFiles with a non-servable extension and 0600 permissions. The file is
 * never part of the plugin package and never leaves the server. Access is
 * serialized with an exclusive lock so concurrent requests cannot generate
 * different secrets.
 */
final class SelectionSecret
{
    public const FILE_NAME = 'multicompany.secret';

    private const MIN_LENGTH = 64;

    /** @var string|null */
    private static $secret;

    public static function get(): string
    {
        if (null !== self::$secret) {
            return self::$secret;
        }

        $path = Tools::folder('MyFiles', self::FILE_NAME);
        Tools::folderCheckOrCreate(dirname($path));

        $handle = @fopen($path, 'c+');
        if (false === $handle) {
            throw new \RuntimeException('multicompany-secret-unavailable');
        }

        try {
            if (false === flock($handle, LOCK_EX)) {
                throw new \RuntimeException('multicompany-secret-lock-failed');
            }

            $content = trim((string)stream_get_contents($handle));
            if (strlen($content) < self::MIN_LENGTH) {
                $content = bin2hex(random_bytes(32));
                ftruncate($handle, 0);
                rewind($handle);
                if (false === fwrite($handle, $content)) {
                    throw new \RuntimeException('multicompany-secret-write-failed');
                }
                fflush($handle);
            }

            @chmod($path, 0600);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        self::$secret = $content;

        return self::$secret;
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
