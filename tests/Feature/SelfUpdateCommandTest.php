<?php

declare(strict_types=1);

use App\Support\Home;
use App\Support\UserConfig;
use App\Update\Releases;
use App\Update\SelfUpdater;
use App\Update\UpdateCache;
use PhpBaremetal\Spec\Testing\FakeProcess;
use Tests\Support\FakeReleases;
use Tests\Support\Fixtures;

beforeEach(function () {
    $dir = Fixtures::tempDir();
    $this->home = new Home("{$dir}/home");
    app()->instance(Home::class, $this->home);
    $this->releases = new FakeReleases('1.1.0', "{$dir}/github");
    app()->instance(Releases::class, $this->releases);
    $this->phar = "{$dir}/phpbm.phar";
    file_put_contents($this->phar, 'old phar');
    app()->instance(SelfUpdater::class, new SelfUpdater($this->releases, new FakeProcess(), $this->phar, '/base', '/argv0'));
    config(['app.version' => '1.0.0']);
});

it('turns the update check off and on', function () {
    $config = new UserConfig($this->home->config());

    $this->artisan('self-update --disable-check')->expectsOutput("update check disabled ({$config->path})")->assertExitCode(0);
    expect($config->updateCheck())->toBeFalse();

    $this->artisan('self-update --enable-check')->expectsOutput("update check enabled ({$config->path})")->assertExitCode(0);
    expect($config->updateCheck())->toBeTrue()->and($this->releases->calls)->toBe(0)
        ->and(file_get_contents($this->phar))->toBe('old phar');
});

it('refuses both options', function () {
    $this->artisan('self-update --disable-check --enable-check')
        ->expectsOutput('use --disable-check or --enable-check, not both')
        ->assertExitCode(1);
});

it('updates now without asking, ignoring the cache', function () {
    (new UpdateCache($this->home->updateCheck()))->write(time(), '1.0.0', null);
    $this->releases->publish('1.1.0', 'new phar');

    $this->artisan('self-update')->expectsOutput('updated phpbm from 1.0.0 to 1.1.0')->assertExitCode(0);
    expect(file_get_contents($this->phar))->toBe('new phar')->and($this->releases->calls)->toBe(1);
});

it('says when phpbm is up to date', function () {
    $this->releases->latest = '1.0.0';
    $this->artisan('self-update')->expectsOutput('phpbm 1.0.0 is up to date')->assertExitCode(0);
});

it('fails with the manual command when the update fails', function () {
    $this->releases->publish('1.1.0', 'new phar', str_repeat('0', 64));
    $this->artisan('self-update')
        ->expectsOutputToContain('checksum mismatch')
        ->expectsOutputToContain("update by hand: download {$this->releases->asset('1.1.0', 'phpbm.phar')}")
        ->assertExitCode(1);
    expect(file_get_contents($this->phar))->toBe('old phar');
});

it('fails when GitHub cannot be reached', function () {
    $this->releases->latest = null;
    $this->artisan('self-update')->expectsOutput('cannot read the latest release')->assertExitCode(1);
});

it('does not update a development version', function () {
    config(['app.version' => 'dev-main']);
    $this->artisan('self-update')->expectsOutputToContain('runs from sources')->assertExitCode(1);
    expect($this->releases->calls)->toBe(0);
});
