<?php

declare(strict_types=1);

namespace App\Project;

use App\PhpbmException;
use App\Support\Paths;
use PhpBaremetal\Spec\Manifest\Manifest;
use PhpBaremetal\Spec\Manifest\ManifestValidator;

final readonly class Project
{
    public function __construct(public string $dir, public Manifest $manifest)
    {
    }

    public static function load(string $dir, ?ConductorCheck $conductor = null): self
    {
        $dir = Paths::real($dir) ?? Paths::normalize($dir);
        if (!is_file("{$dir}/composer.json")) {
            throw new PhpbmException("{$dir} is not a phpbm project (no composer.json)");
        }
        $file = "{$dir}/" . Manifest::PATH;
        if (!is_file($file)) {
            $problem = $conductor?->problem();
            if ($problem !== null) {
                throw new PhpbmException('no ' . Manifest::PATH . ": {$problem}, then run `composer install`");
            }
            throw new PhpbmException('no ' . Manifest::PATH . ': run `composer install`; if it already ran, `composer conductor:generate` shows why the manifest was not written');
        }
        $lock = "{$dir}/composer.lock";
        $lockHash = is_file($lock) ? self::lockHash($lock) : null;
        // With a lock, compare contents: `composer require` rewrites composer.json (the constraints it picked) after
        // the install that wrote the manifest, so a newer composer.json alone does not make the manifest stale.
        $stale = $lockHash !== null
            ? $lockHash !== self::contentHash("{$dir}/composer.json")
            : filemtime($file) < filemtime("{$dir}/composer.json");
        if ($stale) {
            // extra is part of composer.lock's content-hash: after changing only extra (the board, an option),
            // `composer install` warns that the lock file is not up to date; `composer update --lock` refreshes the hash only.
            throw new PhpbmException(Manifest::PATH . ' is older than composer.json: run `composer install` '
                . '(or `composer update --lock` if only extra.baremetal changed, e.g. the board: it refreshes the lock hash without updating packages)');
        }
        if (is_file($lock) && filemtime($file) < filemtime($lock)) {
            throw new PhpbmException(Manifest::PATH . ' is older than composer.lock: run `composer install`');
        }

        $manifest = Manifest::fromFile($file);
        $problems = (new ManifestValidator())->validate($manifest);
        if ($problems !== []) {
            throw new PhpbmException("the package graph has problems:\n  - " . implode("\n  - ", $problems));
        }

        return new self($dir, $manifest);
    }

    /** The content-hash composer.lock records, or null when it has none (or cannot be read). */
    private static function lockHash(string $lock): ?string
    {
        $data = json_decode((string) @file_get_contents($lock), true);
        $hash = is_array($data) ? ($data['content-hash'] ?? null) : null;
        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    /** composer.json's content-hash as Composer computes it (Composer\Package\Locker::getContentHash()). */
    public static function contentHash(string $composerJson): ?string
    {
        $content = json_decode((string) @file_get_contents($composerJson), true);
        if (!is_array($content)) {
            return null;
        }
        $relevant = [];
        foreach (['name', 'version', 'require', 'require-dev', 'conflict', 'replace', 'provide', 'minimum-stability', 'prefer-stable', 'repositories', 'extra'] as $key) {
            if (array_key_exists($key, $content)) {
                $relevant[$key] = $content[$key];
            }
        }
        if (isset($content['config']['platform'])) {
            $relevant['config']['platform'] = $content['config']['platform'];
        }
        ksort($relevant);
        return md5((string) json_encode($relevant, 0));
    }

    public function path(string $relative): string
    {
        return Paths::resolve($this->dir, $relative);
    }

    public function buildDir(): string
    {
        return $this->dir . '/.phpbm/build';
    }
}
