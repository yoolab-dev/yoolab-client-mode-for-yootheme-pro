<?php

declare(strict_types=1);

namespace ClientMode;

/**
 * Minimum YOOtheme Pro version: 5.0.60 fixes an unauthenticated remote code execution through
 * GraphQL directives (CVE-2026-154967, 5.0.0–5.0.59). It also excludes 5.0.0–5.0.52, with another
 * one in the image handler (CVE-2026-102785). Below it a client gets no access to the builder.
 * An unknown or malformed version fails closed.
 */
final class ThemeVersion
{
    public const MINIMUM = '5.0.60';

    public static function supported(mixed $version): bool
    {
        if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+(?:[.-][0-9A-Za-z.-]+)?$/', $version) !== 1) {
            return false;
        }

        // A pre-release of the minimum itself (5.0.60-beta) predates the release.
        return version_compare($version, self::MINIMUM, '>=');
    }
}
