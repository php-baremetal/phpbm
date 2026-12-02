<?php

declare(strict_types=1);

namespace App\Providers;

use App\Sdk\SdkIndex;
use App\Support\Home;
use App\Support\SymfonyProcess;
use App\Support\UserConfig;
use App\Update\GitHubReleases;
use App\Update\Releases;
use App\Update\SelfUpdater;
use App\Update\UpdateCache;
use App\Update\UpdateChecker;
use App\Update\UpdateHook;
use Illuminate\Console\Application as Artisan;
use Illuminate\Support\ServiceProvider;
use PhpBaremetal\Spec\Sdk\Process;
use Symfony\Component\Console\Input\InputOption;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Home::class, static fn () => Home::fromEnvironment());
        $this->app->singleton(Process::class, SymfonyProcess::class);
        $this->app->singleton(SdkIndex::class, static fn () => SdkIndex::fromEnvironment());

        $this->app->singleton(Releases::class, static fn () => new GitHubReleases());
        $this->app->singleton(UserConfig::class, fn () => new UserConfig($this->app->make(Home::class)->config()));
        $this->app->singleton(UpdateChecker::class, fn () => new UpdateChecker(
            $this->app->make(Releases::class),
            new UpdateCache($this->app->make(Home::class)->updateCheck()),
        ));
        $this->app->singleton(SelfUpdater::class, fn () => new SelfUpdater(
            $this->app->make(Releases::class),
            $this->app->make(Process::class),
            \Phar::running(false),
            base_path(),
            (string) ($_SERVER['argv'][0] ?? 'phpbm'),
        ));
        $this->app->singleton(UpdateHook::class, fn () => new UpdateHook(
            $this->app->make(UpdateChecker::class),
            $this->app->make(SelfUpdater::class),
            $this->app->make(UserConfig::class),
            (string) config('app.version'),
            getenv(),
            defined('STDIN') && @stream_isatty(STDIN),
            array_values(array_map(strval(...), $_SERVER['argv'] ?? [])),
        ));
    }

    public function boot(): void
    {
        // Accepted by every command, like --no-interaction.
        Artisan::starting(static function (Artisan $artisan): void {
            $definition = $artisan->getDefinition();
            if (!$definition->hasOption(UpdateHook::OPTION)) {
                $definition->addOption(new InputOption(UpdateHook::OPTION, null, InputOption::VALUE_NONE, 'Do not look for a newer phpbm'));
            }
        });
    }
}
