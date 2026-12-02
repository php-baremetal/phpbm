<?php

declare(strict_types=1);

namespace App\Update;

use App\PhpbmException;
use Closure;

/** Finds the latest phpbm release, asking GitHub at most once a day. */
final class UpdateChecker
{
    public const INTERVAL = 86400;

    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock the current Unix time */
    public function __construct(private readonly Releases $releases, private readonly UpdateCache $cache, ?Closure $clock = null)
    {
        $this->clock = $clock ?? time(...);
    }

    /**
     * The latest release: the cached one when GitHub was asked less than a day ago, otherwise asked now. A network
     * error is silent (null, or the last version found) and still counts as a check, so offline launches do not wait
     * for the timeout every time.
     */
    public function latest(): ?string
    {
        $state = $this->cache->read();
        $now = ($this->clock)();
        $checkedAt = $state['checked-at'];
        if ($checkedAt !== null && $checkedAt <= $now && $now - $checkedAt < self::INTERVAL) {
            return $state['latest'];
        }

        try {
            $latest = $this->releases->latest();
        } catch (PhpbmException) {
            $latest = $state['latest'];
        }
        $this->cache->write($now, $latest, $state['skipped']);
        return $latest;
    }

    /**
     * Asks GitHub now, ignoring the cache.
     * @throws PhpbmException when GitHub cannot be reached
     */
    public function refresh(): string
    {
        $state = $this->cache->read();
        $latest = $this->releases->latest();
        $this->cache->write(($this->clock)(), $latest, $state['skipped']);
        return $latest;
    }

    public function skipped(): ?string
    {
        return $this->cache->read()['skipped'];
    }

    /** Do not offer this version again; a newer one is offered. */
    public function skip(string $version): void
    {
        $state = $this->cache->read();
        $this->cache->write($state['checked-at'], $state['latest'], $version);
    }
}
