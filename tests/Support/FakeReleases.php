<?php

declare(strict_types=1);

namespace Tests\Support;

use App\PhpbmException;
use App\Update\Releases;

/** Releases with a fixed latest version (null: unreachable) and assets in a local folder. */
final class FakeReleases implements Releases
{
    public int $calls = 0;

    public function __construct(public ?string $latest, private readonly string $dir = '/nonexistent')
    {
    }

    public function latest(): string
    {
        $this->calls++;
        return $this->latest ?? throw new PhpbmException('cannot read the latest release');
    }

    public function asset(string $version, string $file): string
    {
        return "{$this->dir}/releases/download/v{$version}/{$file}";
    }

    /** Publishes a phpbm.phar with these contents, and its SHA256SUMS (with a wrong sum when $sum is given). */
    public function publish(string $version, string $contents, ?string $sum = null): void
    {
        $dir = "{$this->dir}/releases/download/v{$version}";
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/phpbm.phar", $contents);
        file_put_contents("{$dir}/SHA256SUMS", ($sum ?? hash('sha256', $contents)) . "  phpbm.phar\n");
    }
}
