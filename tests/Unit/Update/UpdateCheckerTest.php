<?php

declare(strict_types=1);

use App\PhpbmException;
use App\Update\UpdateCache;
use App\Update\UpdateChecker;
use Tests\Support\FakeReleases;
use Tests\Support\Fixtures;

function checker(FakeReleases $releases, UpdateCache $cache, int &$now): UpdateChecker
{
    return new UpdateChecker($releases, $cache, static function () use (&$now): int {
        return $now;
    });
}

beforeEach(function () {
    $this->cache = new UpdateCache(Fixtures::tempDir() . '/cache/update-check.json');
});

it('asks GitHub on the first launch and caches the answer', function () {
    $now = 1_000_000;
    $releases = new FakeReleases('1.1.0');
    expect(checker($releases, $this->cache, $now)->latest())->toBe('1.1.0')
        ->and($releases->calls)->toBe(1)
        ->and($this->cache->read())->toBe(['checked-at' => 1_000_000, 'latest' => '1.1.0', 'skipped' => null]);

    $json = json_decode((string) file_get_contents($this->cache->path), true);
    expect($json)->toBe(['checked-at' => '1970-01-12T13:46:40Z', 'latest' => '1.1.0', 'skipped' => null]);
});

it('uses the cache for a day, then asks again', function () {
    $now = 1_000_000;
    $releases = new FakeReleases('1.1.0');
    $checker = checker($releases, $this->cache, $now);
    $checker->latest();

    $releases->latest = '1.2.0';
    $now += UpdateChecker::INTERVAL - 1;
    expect($checker->latest())->toBe('1.1.0')->and($releases->calls)->toBe(1);

    $now += 1;
    expect($checker->latest())->toBe('1.2.0')->and($releases->calls)->toBe(2);
});

it('asks again when the last check is in the future', function () {
    $now = 1_000_000;
    $this->cache->write($now + 3600, '1.1.0', null);
    $releases = new FakeReleases('1.2.0');
    expect(checker($releases, $this->cache, $now)->latest())->toBe('1.2.0');
});

it('is silent offline, keeps the last version found, and waits a day before trying again', function () {
    $now = 1_000_000;
    $this->cache->write($now - UpdateChecker::INTERVAL, '1.1.0', '1.0.5');
    $releases = new FakeReleases(null);
    $checker = checker($releases, $this->cache, $now);

    expect($checker->latest())->toBe('1.1.0')
        ->and($this->cache->read())->toBe(['checked-at' => $now, 'latest' => '1.1.0', 'skipped' => '1.0.5']);
    expect($checker->latest())->toBe('1.1.0')->and($releases->calls)->toBe(1);
});

it('returns null offline with nothing cached', function () {
    $now = 1_000_000;
    expect(checker(new FakeReleases(null), $this->cache, $now)->latest())->toBeNull();
});

it('refreshes now, ignoring the cache, and fails when offline', function () {
    $now = 1_000_000;
    $this->cache->write($now, '1.1.0', null);
    $releases = new FakeReleases('1.2.0');
    $checker = checker($releases, $this->cache, $now);
    expect($checker->refresh())->toBe('1.2.0')->and($this->cache->read()['latest'])->toBe('1.2.0');

    $releases->latest = null;
    expect(fn () => $checker->refresh())->toThrow(PhpbmException::class);
});

it('remembers the skipped version', function () {
    $now = 1_000_000;
    $checker = checker(new FakeReleases('1.1.0'), $this->cache, $now);
    $checker->latest();
    $checker->skip('1.1.0');
    expect($checker->skipped())->toBe('1.1.0')->and($this->cache->read()['latest'])->toBe('1.1.0');

    $now += UpdateChecker::INTERVAL;
    $checker->latest();
    expect($checker->skipped())->toBe('1.1.0');
});

it('reads a broken cache as empty', function () {
    @mkdir(dirname($this->cache->path), 0777, true);
    file_put_contents($this->cache->path, '{nope');
    expect($this->cache->read())->toBe(['checked-at' => null, 'latest' => null, 'skipped' => null]);
});
