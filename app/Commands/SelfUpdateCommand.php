<?php

declare(strict_types=1);

namespace App\Commands;

use App\PhpbmException;
use App\Support\UserConfig;
use App\Update\SelfUpdater;
use App\Update\UpdateChecker;
use App\Update\Versions;

final class SelfUpdateCommand extends PhpbmCommand
{
    protected $signature = 'self-update
        {--disable-check : Stop looking for a newer phpbm at every launch}
        {--enable-check : Look again for a newer phpbm at every launch}';

    protected $description = 'Update phpbm to the latest release';

    protected function perform(): int
    {
        $disable = (bool) $this->option('disable-check');
        $enable = (bool) $this->option('enable-check');
        if ($disable && $enable) {
            throw new PhpbmException('use --disable-check or --enable-check, not both');
        }
        if ($disable || $enable) {
            $config = app(UserConfig::class);
            $config->setUpdateCheck($enable);
            $this->info(($enable ? 'update check enabled' : 'update check disabled') . " ({$config->path})");
            return self::SUCCESS;
        }

        $current = (string) config('app.version');
        if (Versions::isDevelopment($current)) {
            throw new PhpbmException("phpbm {$current} runs from sources: update it with git or Composer");
        }

        $latest = app(UpdateChecker::class)->refresh();
        if (!Versions::isNewer($latest, $current)) {
            $this->info("phpbm {$current} is up to date");
            return self::SUCCESS;
        }

        $updater = app(SelfUpdater::class);
        try {
            $updater->update($latest, $this->out());
        } catch (PhpbmException $e) {
            $this->error($e->getMessage());
            $this->line('update by hand: ' . $updater->manual($latest));
            return self::FAILURE;
        }
        $this->info("updated phpbm from {$current} to {$latest}");
        return self::SUCCESS;
    }
}
