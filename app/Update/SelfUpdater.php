<?php

declare(strict_types=1);

namespace App\Update;

use App\PhpbmException;
use App\Support\Composer;
use App\Support\Downloader;
use App\Support\Paths;
use PhpBaremetal\Spec\Sdk\Output;
use PhpBaremetal\Spec\Sdk\Process;

/**
 * Replaces the running phpbm with a newer release: the PHAR file itself, or the global Composer install. Any other
 * install (a project dependency, a source checkout) is updated by hand.
 */
final class SelfUpdater
{
    public const PACKAGE = 'php-baremetal/phpbm';
    public const PHAR = 'phpbm.phar';
    public const SUMS = 'SHA256SUMS';

    public const METHOD_PHAR = 'phar';
    public const METHOD_COMPOSER = 'composer';
    public const METHOD_OTHER = 'other';

    private const DOWNLOAD_TIMEOUT = 30;

    private ?string $method = null;

    /**
     * @param string $phar   the running PHAR (Phar::running(false)), '' when phpbm does not run from a PHAR
     * @param string $base   the phpbm package folder (base_path())
     * @param string $script the PHP script that started phpbm ($argv[0])
     */
    public function __construct(
        private readonly Releases $releases,
        private readonly Process $process,
        private readonly string $phar,
        private readonly string $base,
        private readonly string $script,
        private readonly Downloader $downloader = new Downloader(),
        private ?Composer $composer = null,
    ) {
    }

    /** How phpbm was installed: METHOD_PHAR, METHOD_COMPOSER (composer global) or METHOD_OTHER. */
    public function method(): string
    {
        return $this->method ??= match (true) {
            $this->phar !== '' => self::METHOD_PHAR,
            $this->composerGlobal() => self::METHOD_COMPOSER,
            default => self::METHOD_OTHER,
        };
    }

    /** @throws PhpbmException when the update fails; the running phpbm is left as it was */
    public function update(string $version, Output $out): void
    {
        match ($this->method()) {
            self::METHOD_PHAR => $this->updatePhar($version, $out),
            self::METHOD_COMPOSER => $this->composer()->run(
                getcwd() ?: $this->base,
                ['global', 'require', self::PACKAGE . ':' . Versions::constraint($version)],
                $out,
            ),
            default => throw new PhpbmException('phpbm was not installed as a PHAR or with `composer global`, so it cannot update itself'),
        };
    }

    /** The command (or steps) that updates by hand. */
    public function manual(string $version): string
    {
        $constraint = self::PACKAGE . ':' . Versions::constraint($version);
        return match ($this->method()) {
            self::METHOD_PHAR => 'download ' . $this->releases->asset($version, self::PHAR) . " and put it in place of {$this->phar}",
            self::METHOD_COMPOSER => "composer global require {$constraint}",
            default => "composer require {$constraint} (in the project that installs phpbm)",
        };
    }

    /**
     * Runs phpbm again with these arguments, in a new process that shares this terminal, and returns its exit code.
     * @param list<string> $args
     */
    public function relaunch(array $args): int
    {
        $script = $this->phar !== '' ? $this->phar : $this->script;
        return $this->process->tty([PHP_BINARY, $script, ...$args], null, ['PHPBM_NO_UPDATE_CHECK' => '1']);
    }

    private function updatePhar(string $version, Output $out): void
    {
        $phar = $this->phar;
        $dir = dirname($phar);
        if (!is_writable($dir) || !is_writable($phar)) {
            throw new PhpbmException("cannot write {$phar}: run phpbm self-update with permission to write there (for example `sudo phpbm self-update`)");
        }

        $out->step("downloading phpbm {$version}");
        $sha256 = $this->checksum($version);
        $temp = $dir . '/.' . basename($phar) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        try {
            $this->downloader->fetch($this->releases->asset($version, self::PHAR), $sha256, $temp);
            $mode = @fileperms($phar);
            if ($mode !== false) {
                @chmod($temp, $mode & 0777);
            }
            if (!@rename($temp, $phar)) {
                throw new PhpbmException("cannot replace {$phar}");
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    /** The sha256 of phpbm.phar listed in the release's SHA256SUMS. */
    private function checksum(string $version): string
    {
        $url = $this->releases->asset($version, self::SUMS);
        $context = stream_context_create(['http' => ['timeout' => self::DOWNLOAD_TIMEOUT, 'user_agent' => 'phpbm']]);
        $sums = @file_get_contents(Paths::local($url), false, $context);
        if ($sums === false) {
            throw new PhpbmException("download failed: {$url}");
        }
        foreach (preg_split('/\R/', $sums) ?: [] as $line) {
            if (preg_match('/^([0-9a-fA-F]{64})\s+\*?(\S+)\s*$/', $line, $m) === 1 && basename($m[2]) === self::PHAR) {
                return strtolower($m[1]);
            }
        }
        throw new PhpbmException("{$url} has no checksum for " . self::PHAR);
    }

    /** phpbm lives in the vendor folder of the global Composer home. */
    private function composerGlobal(): bool
    {
        $base = str_replace('\\', '/', $this->base);
        if (!str_ends_with(rtrim($base, '/'), '/' . self::PACKAGE)) {
            return false;
        }
        try {
            $output = $this->composer()->output(getcwd() ?: $this->base, ['global', 'config', 'vendor-dir', '--absolute']);
        } catch (PhpbmException) {
            return false;
        }
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R/', $output) ?: []), static fn (string $l): bool => $l !== ''));
        $vendor = $lines === [] ? false : realpath(end($lines));
        $installed = realpath(dirname(rtrim($this->base, '/\\'), 2));
        return $vendor !== false && $installed !== false && $vendor === $installed;
    }

    private function composer(): Composer
    {
        return $this->composer ??= new Composer($this->process);
    }
}
