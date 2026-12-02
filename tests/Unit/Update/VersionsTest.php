<?php

declare(strict_types=1);

use App\Update\GitHubReleases;
use App\Update\Versions;

it('tells stable versions from prereleases and sources', function () {
    expect(Versions::isStable('1.1.0'))->toBeTrue()
        ->and(Versions::isStable('1.1.0-RC1'))->toBeFalse()
        ->and(Versions::isStable('dev-main'))->toBeFalse()
        ->and(Versions::isStable('nonsense'))->toBeFalse();
});

it('treats source versions as development', function (string $version, bool $dev) {
    expect(Versions::isDevelopment($version))->toBe($dev);
})->with([
    ['dev', true],
    ['dev-master', true],
    ['1.0.x-dev', true],
    ['', true],
    ['1.0.0', false],
    ['1.0.0-RC1', false],
]);

it('compares versions', function () {
    expect(Versions::isNewer('1.1.0', '1.0.0'))->toBeTrue()
        ->and(Versions::isNewer('1.0.0', '1.0.0'))->toBeFalse()
        ->and(Versions::isNewer('1.0.0', '1.0.1'))->toBeFalse()
        ->and(Versions::isNewer('1.0.0', '1.0.0-RC2'))->toBeTrue()
        ->and(Versions::isNewer('1.10.0', '1.9.0'))->toBeTrue()
        ->and(Versions::isNewer('garbage', '1.0.0'))->toBeFalse();
});

it('builds the Composer constraint of a version', function () {
    expect(Versions::constraint('1.1.0'))->toBe('^1.1')->and(Versions::constraint('2.10.3'))->toBe('^2.10');
});

it('reads the latest version from the redirect of /releases/latest', function () {
    $headers = ['HTTP/1.1 302 Found', 'Content-Type: text/html', 'location: https://github.com/php-baremetal/phpbm/releases/tag/v1.1.0'];
    expect(GitHubReleases::versionFromHeaders($headers))->toBe('1.1.0');
});

it('ignores a redirect without a stable release tag', function (array $headers) {
    expect(GitHubReleases::versionFromHeaders($headers))->toBeNull();
})->with([
    'no location' => [['HTTP/1.1 200 OK']],
    'no releases' => [['HTTP/1.1 302 Found', 'Location: https://github.com/php-baremetal/phpbm/releases']],
    'prerelease' => [['HTTP/1.1 302 Found', 'Location: https://github.com/php-baremetal/phpbm/releases/tag/v2.0.0-RC1']],
    'not a version' => [['HTTP/1.1 302 Found', 'Location: https://github.com/php-baremetal/phpbm/releases/tag/nightly']],
]);

it('points release assets at the download folder of the tag', function () {
    expect((new GitHubReleases())->asset('1.1.0', 'SHA256SUMS'))
        ->toBe('https://github.com/php-baremetal/phpbm/releases/download/v1.1.0/SHA256SUMS');
});
