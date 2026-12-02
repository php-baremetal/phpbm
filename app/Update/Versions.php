<?php

declare(strict_types=1);

namespace App\Update;

use Composer\Semver\Comparator;
use Composer\Semver\VersionParser;

/** Version rules of the update check. */
final class Versions
{
    /** A release version like 1.2.0 (no prerelease, no dev branch). */
    public static function isStable(string $version): bool
    {
        return self::stability($version) === 'stable';
    }

    /** A version that comes from sources (`dev`, `dev-main`, `1.0.x-dev`, unparseable): no update check for it. */
    public static function isDevelopment(string $version): bool
    {
        $stability = self::stability($version);
        return $stability === null || $stability === 'dev';
    }

    public static function isNewer(string $candidate, string $current): bool
    {
        if (self::stability($candidate) === null || self::stability($current) === null) {
            return false;
        }
        return Comparator::greaterThan($candidate, $current);
    }

    /** The Composer constraint that installs this version and its later patches: ^<major>.<minor>. */
    public static function constraint(string $version): string
    {
        return preg_match('/^v?(\d+)\.(\d+)/', $version, $m) === 1 ? "^{$m[1]}.{$m[2]}" : $version;
    }

    private static function stability(string $version): ?string
    {
        try {
            (new VersionParser())->normalize($version);
        } catch (\UnexpectedValueException) {
            return null;
        }
        return VersionParser::parseStability($version);
    }
}
