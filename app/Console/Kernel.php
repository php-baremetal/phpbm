<?php

declare(strict_types=1);

namespace App\Console;

use App\Update\UpdateHook;
use LaravelZero\Framework\Kernel as BaseKernel;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** Adds the update check to the console events, so it runs before every command. */
final class Kernel extends BaseKernel
{
    private bool $updateHook = false;

    public function rerouteSymfonyCommandEvents()
    {
        parent::rerouteSymfonyCommandEvents();

        if (!$this->updateHook && $this->symfonyDispatcher instanceof EventDispatcher) {
            $this->updateHook = true;
            $this->symfonyDispatcher->addListener(ConsoleEvents::COMMAND, function (ConsoleCommandEvent $event): void {
                $this->updateHook()?->onCommand($event);
            }, 100);
            $this->symfonyDispatcher->addListener(ConsoleEvents::TERMINATE, function (ConsoleTerminateEvent $event): void {
                $this->updateHook()?->onTerminate($event);
            }, 100);
        }

        return $this;
    }

    /** Null when it cannot be set up (no home folder, …): the command then runs without the check. */
    private function updateHook(): ?UpdateHook
    {
        try {
            return $this->app->make(UpdateHook::class);
        } catch (\Exception) {
            return null;
        }
    }
}
