<?php

declare(strict_types=1);

use App\PhpbmException;
use App\Support\Composer;
use App\Update\SelfUpdater;
use PhpBaremetal\Spec\Sdk\ProcessResult;
use PhpBaremetal\Spec\Testing\BufferedOutput;
use PhpBaremetal\Spec\Testing\FakeProcess;
use Tests\Support\FakeReleases;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->dir = Fixtures::tempDir();
    $this->releases = new FakeReleases('1.1.0', "{$this->dir}/github");
    mkdir("{$this->dir}/bin");
    $this->phar = "{$this->dir}/bin/phpbm.phar";
    file_put_contents($this->phar, 'old phar');
    chmod($this->phar, 0751);
});

it('replaces the PHAR with the verified release and keeps its permissions', function () {
    $this->releases->publish('1.1.0', 'new phar');
    $updater = new SelfUpdater($this->releases, new FakeProcess(), $this->phar, '/base', '/argv0');

    expect($updater->method())->toBe(SelfUpdater::METHOD_PHAR);
    $updater->update('1.1.0', new BufferedOutput());

    clearstatcache();
    expect(file_get_contents($this->phar))->toBe('new phar')
        ->and(glob("{$this->dir}/bin/.*.tmp"))->toBe([]);
    if (PHP_OS_FAMILY !== 'Windows') {
        expect(fileperms($this->phar) & 0777)->toBe(0751);
    }
});

it('keeps the PHAR when the checksum does not match', function () {
    $this->releases->publish('1.1.0', 'new phar', str_repeat('0', 64));
    $updater = new SelfUpdater($this->releases, new FakeProcess(), $this->phar, '/base', '/argv0');

    expect(fn () => $updater->update('1.1.0', new BufferedOutput()))->toThrow(PhpbmException::class, 'checksum mismatch');
    expect(file_get_contents($this->phar))->toBe('old phar')->and(scandir("{$this->dir}/bin"))->toBe(['.', '..', 'phpbm.phar']);
});

it('fails when the release has no checksum for the PHAR', function () {
    $this->releases->publish('1.1.0', 'new phar');
    file_put_contents("{$this->dir}/github/releases/download/v1.1.0/SHA256SUMS", str_repeat('a', 64) . "  other.phar\n");
    $updater = new SelfUpdater($this->releases, new FakeProcess(), $this->phar, '/base', '/argv0');

    expect(fn () => $updater->update('1.1.0', new BufferedOutput()))->toThrow(PhpbmException::class, 'has no checksum for phpbm.phar');
});

it('asks for permissions when the PHAR folder is not writable', function () {
    if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
        $this->markTestSkipped('needs a folder the user cannot write');
    }
    $this->releases->publish('1.1.0', 'new phar');
    chmod("{$this->dir}/bin", 0555);
    try {
        $updater = new SelfUpdater($this->releases, new FakeProcess(), $this->phar, '/base', '/argv0');
        expect(fn () => $updater->update('1.1.0', new BufferedOutput()))->toThrow(PhpbmException::class, 'sudo phpbm self-update');
    } finally {
        chmod("{$this->dir}/bin", 0755);
    }
});

it('tells how to update the PHAR by hand', function () {
    $updater = new SelfUpdater($this->releases, new FakeProcess(), $this->phar, '/base', '/argv0');
    expect($updater->manual('1.1.0'))->toBe("download {$this->dir}/github/releases/download/v1.1.0/phpbm.phar and put it in place of {$this->phar}");
});

it('updates a global Composer install with composer global require', function () {
    $vendor = "{$this->dir}/composer-home/vendor";
    mkdir("{$vendor}/php-baremetal/phpbm", 0777, true);
    $process = (new FakeProcess())
        ->on('/bin/composer global config vendor-dir', new ProcessResult(0, "{$vendor}\n"))
        ->on('/bin/composer global require', new ProcessResult(0, "updated\n"));
    $updater = new SelfUpdater($this->releases, $process, '', "{$vendor}/php-baremetal/phpbm", '/argv0', composer: new Composer($process, '/bin/composer'));

    expect($updater->method())->toBe(SelfUpdater::METHOD_COMPOSER)
        ->and($updater->manual('1.1.0'))->toBe('composer global require php-baremetal/phpbm:^1.1');
    $updater->update('1.1.0', new BufferedOutput());
    expect($process->calls[1])->toBe(['/bin/composer', 'global', 'require', 'php-baremetal/phpbm:^1.1']);
});

it('does not update a project dependency itself', function () {
    $vendor = "{$this->dir}/project/vendor";
    mkdir("{$vendor}/php-baremetal/phpbm", 0777, true);
    mkdir("{$this->dir}/composer-home/vendor", 0777, true);
    $process = (new FakeProcess())->on('/bin/composer global config', new ProcessResult(0, "{$this->dir}/composer-home/vendor\n"));
    $updater = new SelfUpdater($this->releases, $process, '', "{$vendor}/php-baremetal/phpbm", '/argv0', composer: new Composer($process, '/bin/composer'));

    expect($updater->method())->toBe(SelfUpdater::METHOD_OTHER)
        ->and($updater->manual('1.1.0'))->toBe('composer require php-baremetal/phpbm:^1.1 (in the project that installs phpbm)')
        ->and(fn () => $updater->update('1.1.0', new BufferedOutput()))->toThrow(PhpbmException::class, 'cannot update itself');
});

it('does not ask Composer about a source checkout', function () {
    $process = new FakeProcess();
    $updater = new SelfUpdater($this->releases, $process, '', '/src/phpbm', '/argv0', composer: new Composer($process, '/bin/composer'));
    expect($updater->method())->toBe(SelfUpdater::METHOD_OTHER)->and($process->calls)->toBe([]);
});

it('runs the command again with the new PHAR, or with the same script', function () {
    $process = (new FakeProcess())->onTty(PHP_BINARY, 3);
    expect((new SelfUpdater($this->releases, $process, $this->phar, '/base', '/argv0'))->relaunch(['build', '--port', 'x']))->toBe(3)
        ->and((new SelfUpdater($this->releases, $process, '', '/base', '/bin/phpbm'))->relaunch(['flash']))->toBe(3)
        ->and($process->calls)->toBe([[PHP_BINARY, $this->phar, 'build', '--port', 'x'], [PHP_BINARY, '/bin/phpbm', 'flash']]);
});
