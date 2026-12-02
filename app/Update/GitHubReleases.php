<?php

declare(strict_types=1);

namespace App\Update;

use App\PhpbmException;

/**
 * The releases of phpbm on GitHub. The latest one is read from the redirect of /releases/latest (its Location
 * header ends with /releases/tag/v<version>): no API call, so no rate limit, and GitHub never marks a prerelease
 * as latest.
 */
final readonly class GitHubReleases implements Releases
{
    public const REPOSITORY = 'https://github.com/php-baremetal/phpbm';

    private const TIMEOUT = 2;

    public function __construct(private string $repository = self::REPOSITORY)
    {
    }

    public function latest(): string
    {
        $url = $this->repository . '/releases/latest';
        $context = stream_context_create(['http' => [
            'method' => 'HEAD',
            'follow_location' => 0,
            'timeout' => self::TIMEOUT,
            'ignore_errors' => true,
            'user_agent' => 'phpbm',
        ]]);
        @file_get_contents($url, false, $context);
        $version = self::versionFromHeaders(http_get_last_response_headers() ?? []);
        if ($version === null) {
            throw new PhpbmException("cannot read the latest release from {$url}");
        }
        return $version;
    }

    public function asset(string $version, string $file): string
    {
        return "{$this->repository}/releases/download/v{$version}/{$file}";
    }

    /**
     * The release version in the Location header of a /releases/latest response, when it is a stable version.
     * @param list<string> $headers
     */
    public static function versionFromHeaders(array $headers): ?string
    {
        foreach ($headers as $header) {
            if (preg_match('#^Location:\s*\S*/releases/tag/v?([^/?\#\s]+)\s*$#i', $header, $m) === 1) {
                $version = rawurldecode($m[1]);
                return Versions::isStable($version) ? $version : null;
            }
        }
        return null;
    }
}
