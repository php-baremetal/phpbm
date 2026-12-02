<?php

declare(strict_types=1);

use App\Support\Home;
use App\Support\UserConfig;
use App\Update\Releases;
use App\Update\SelfUpdater;
use App\Update\UpdateCache;
use App\Update\UpdateChecker;
use App\Update\UpdateHook;
use Illuminate\Contracts\Console\Kernel;
use PhpBaremetal\Spec\Testing\FakeProcess;
use Tests\Support\FakeReleases;
use Tests\Support\Fixtures;

const UPDATE_QUESTION = 'phpbm 1.1.0 is available (you have 1.0.0). Update now?';

/**
 * Wires the update check as a real launch does (outside tests Laravel attaches the console events on boot), with
 * a probe command, phpbm 1.0.0 running from a PHAR, and GitHub faked.
 *
 * @param array<string,string> $env
 */
function launch(object $test, array $env = [], bool $tty = true, string $current = '1.0.0'): void
{
    $hook = new UpdateHook(
        new UpdateChecker($test->releases, new UpdateCache($test->home->updateCheck())),
        new SelfUpdater($test->releases, $test->process, $test->phar, '/base', '/argv0'),
        new UserConfig($test->home->config()),
        $current,
        $env,
        $tty,
        ['/argv0', 'probe', '--flag'],
    );
    app()->instance(UpdateHook::class, $hook);

    $kernel = app(Kernel::class);
    $kernel->command('probe {--flag}', function () {
        $this->line('probe ran');
        return 0;
    });
    $kernel->rerouteSymfonyCommandEvents();
    $kernel->setArtisan(null);
}

beforeEach(function () {
    $dir = Fixtures::tempDir();
    $this->home = new Home("{$dir}/home");
    app()->instance(Home::class, $this->home);
    $this->releases = new FakeReleases('1.1.0', "{$dir}/github");
    app()->instance(Releases::class, $this->releases);
    $this->process = (new FakeProcess())->onTty(PHP_BINARY, 7);
    mkdir("{$dir}/bin");
    $this->phar = "{$dir}/bin/phpbm.phar";
    file_put_contents($this->phar, 'old phar');
});

it('offers the update and runs the command on no', function () {
    launch($this);
    $this->artisan('probe')
        ->expectsChoice(UPDATE_QUESTION, 'no', [
            'yes' => 'update, then run the command',
            'no' => 'run the command now, ask again next time',
            'skip' => 'skip 1.1.0, ask again for a newer version',
        ])
        ->expectsOutput('probe ran')
        ->assertExitCode(0);

    // Asked again at the next launch, from the cache.
    launch($this);
    $this->artisan('probe')->expectsQuestion(UPDATE_QUESTION, 'no')->expectsOutput('probe ran')->assertExitCode(0);
    expect($this->releases->calls)->toBe(1);
});

it('updates, runs the command again with the new version and exits with its code', function () {
    $this->releases->publish('1.1.0', 'new phar');
    launch($this);
    $this->artisan('probe')
        ->expectsQuestion(UPDATE_QUESTION, 'yes')
        ->expectsOutput('updated phpbm to 1.1.0')
        ->doesntExpectOutput('probe ran')
        ->assertExitCode(7);

    expect(file_get_contents($this->phar))->toBe('new phar')
        ->and($this->process->calls)->toBe([[PHP_BINARY, $this->phar, 'probe', '--flag']]);
});

it('runs the command with the current version when the update fails', function () {
    $this->releases->publish('1.1.0', 'new phar', str_repeat('0', 64));
    launch($this);
    $this->artisan('probe')
        ->expectsQuestion(UPDATE_QUESTION, 'yes')
        ->expectsOutputToContain('checksum mismatch')
        ->expectsOutputToContain('update by hand: download ')
        ->expectsOutput('running the command with phpbm 1.0.0')
        ->expectsOutput('probe ran')
        ->assertExitCode(0);

    expect(file_get_contents($this->phar))->toBe('old phar')->and($this->process->calls)->toBe([]);
});

it('stops offering a skipped version, until a newer one comes out', function () {
    launch($this);
    $this->artisan('probe')->expectsQuestion(UPDATE_QUESTION, 'skip')->expectsOutput('probe ran')->assertExitCode(0);
    expect((new UpdateCache($this->home->updateCheck()))->read()['skipped'])->toBe('1.1.0');

    launch($this);
    $this->artisan('probe')->expectsOutput('probe ran')->assertExitCode(0);

    // A day later GitHub has 1.2.0.
    $cache = new UpdateCache($this->home->updateCheck());
    $cache->write(time() - UpdateChecker::INTERVAL, '1.1.0', '1.1.0');
    $this->releases->latest = '1.2.0';
    launch($this);
    $this->artisan('probe')->expectsQuestion('phpbm 1.2.0 is available (you have 1.0.0). Update now?', 'no')->assertExitCode(0);
});

it('does not ask when phpbm is up to date or GitHub cannot be reached', function (?string $latest) {
    $this->releases->latest = $latest;
    launch($this);
    $this->artisan('probe')->expectsOutput('probe ran')->assertExitCode(0);
})->with(['same version' => '1.0.0', 'offline' => null]);

it('does not check when turned off', function (string $how) {
    $parameters = [];
    match ($how) {
        '--no-update-check' => $parameters = ['--no-update-check' => true],
        '--no-interaction' => $parameters = ['--no-interaction' => true],
        'config.json' => (new UserConfig($this->home->config()))->setUpdateCheck(false),
        default => null,
    };
    match ($how) {
        'PHPBM_NO_UPDATE_CHECK' => launch($this, ['PHPBM_NO_UPDATE_CHECK' => '1']),
        'CI' => launch($this, ['CI' => 'true']),
        'stdin is not a terminal' => launch($this, tty: false),
        'development version' => launch($this, current: 'dev-main'),
        default => launch($this),
    };

    $this->artisan('probe', $parameters)->expectsOutput('probe ran')->assertExitCode(0);
    expect($this->releases->calls)->toBe(0);
})->with(['--no-update-check', '--no-interaction', 'config.json', 'PHPBM_NO_UPDATE_CHECK', 'CI', 'stdin is not a terminal', 'development version']);

it('checks when PHPBM_NO_UPDATE_CHECK is 0', function () {
    launch($this, ['PHPBM_NO_UPDATE_CHECK' => '0']);
    $this->artisan('probe')->expectsQuestion(UPDATE_QUESTION, 'no')->assertExitCode(0);
});

it('does not check for list, help and self-update', function (string $command) {
    launch($this);
    $this->artisan($command)->assertExitCode(0);
    expect($this->releases->calls)->toBe(0);
})->with(['list', 'help', 'self-update --enable-check']);

it('accepts --no-update-check on every command', function () {
    $this->artisan('cache:clear', ['--no-update-check' => true])->assertExitCode(0);
});
