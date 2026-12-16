<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;

/**
 * Signed token that records the company explicitly selected in a browser session.
 *
 * The signature uses a server-only installation secret, never a credential
 * that the browser also knows. The payload binds the token to the
 * user nick and to a hash of the current logkey, so a new login/logout (which
 * rotates the logkey) invalidates previous selections.
 */
final class SelectionToken
{
    public const DEFAULT_TTL = 2592000;
    public const PURPOSE = 'multicompany-selection';
    public const VERSION = 'v2';

    /** @return array{company: int, generation: string}|null */
    public static function validate(string $token, string $nick, string $logKey, ?int $now = null): ?array
    {
        $parts = explode('|', $token);
        if (count($parts) !== 7 || $parts[0] !== self::VERSION) {
            return null;
        }

        [$version, $companyId, $expires, $nonce, $nickHash, $logKeyHash, $signature] = $parts;
        if ('' === $nick || '' === $logKey || (int)$expires < ($now ?? time())) {
            return null;
        }

        $payload = implode('|', [$version, $companyId, $expires, $nonce, $nickHash, $logKeyHash]);
        if (false === SelectionSecret::verify(self::PURPOSE, $payload, $signature)) {
            return null;
        }

        if (
            false === hash_equals(self::nickHash($nick), $nickHash)
            || false === hash_equals(self::logKeyHash($logKey), $logKeyHash)
        ) {
            return null;
        }

        if ((int)$companyId <= 0 || '' === $nonce) {
            return null;
        }

        return ['company' => (int)$companyId, 'generation' => $nonce];
    }

    public static function create(int $companyId, string $nick, string $logKey, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::ttl();
        $nonce = bin2hex(random_bytes(8));
        $payload = implode('|', [
            self::VERSION,
            $companyId,
            $expires,
            $nonce,
            self::nickHash($nick),
            self::logKeyHash($logKey),
        ]);

        return $payload . '|' . SelectionSecret::sign(self::PURPOSE, $payload);
    }

    /** Returns the selection generation (nonce) of an already validated token. */
    public static function generation(string $token): string
    {
        $parts = explode('|', $token);

        return $parts[3] ?? '';
    }

    public static function ttl(): int
    {
        $ttl = (int)Tools::config('multicompany_selection_ttl', self::DEFAULT_TTL);

        return $ttl > 0 ? $ttl : self::DEFAULT_TTL;
    }

    private static function logKeyHash(string $logKey): string
    {
        return hash('sha256', 'logkey|' . $logKey);
    }

    private static function nickHash(string $nick): string
    {
        return hash('sha256', 'nick|' . $nick);
    }
}
