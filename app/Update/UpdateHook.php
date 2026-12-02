<?php

declare(strict_types=1);

namespace App\Update;

use App\Support\ConsoleOutput;
use App\Support\UserConfig;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;

/**
 * Before a command runs: offers the latest phpbm release when it is newer than this one. On yes phpbm updates,
 * runs the same command again with the new version and exits with its code; on no the command runs; on skip that
 * version is not offered again.
 */
final class UpdateHook
{
    public const OPTION = 'no-update-check';
    public const ENV = 'PHPBM_NO_UPDATE_CHECK';

    /** Commands that never check: they print help, complete the shell, or update phpbm themselves. */
    public const QUIET_COMMANDS = ['list', 'help', 'completion', '_complete', 'self-update'];

    private ?int $exitCode = null;

    /**
     * @param array<string,string> $env  the environment (PHPBM_NO_UPDATE_CHECK, CI)
     * @param bool                 $tty  stdin is a terminal
     * @param list<string>         $argv the command line, $argv[0] first
     */
    public function __construct(
        private readonly UpdateChecker $checker,
        private readonly SelfUpdater $updater,
        private readonly UserConfig $config,
        private readonly string $current,
        private readonly array $env,
        private readonly bool $tty,
        private readonly array $argv,
    ) {
    }

    public function onCommand(ConsoleCommandEvent $event): void
    {
        $input = $event->getInput();
        if (!$this->enabled($event->getCommand()?->getName() ?? '', $input)) {
            return;
        }
        $latest = $this->checker->latest();
        if ($latest === null || !Versions::isNewer($latest, $this->current) || $latest === $this->checker->skipped()) {
            return;
        }

        $output = $event->getOutput();
        $style = $output instanceof OutputStyle ? $output : new OutputStyle($input, $output);
        $answer = $style->askQuestion(new ChoiceQuestion(
            "phpbm {$latest} is available (you have {$this->current}). Update now?",
            [
                'yes' => 'update, then run the command',
                'no' => 'run the command now, ask again next time',
                'skip' => "skip {$latest}, ask again for a newer version",
            ],
            'yes',
        ));

        if ($answer === 'skip') {
            $this->checker->skip($latest);
            return;
        }
        if ($answer !== 'yes') {
            return;
        }

        try {
            $this->updater->update($latest, new ConsoleOutput($style));
        } catch (\Exception $e) {
            $style->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            $style->writeln('update by hand: ' . OutputFormatter::escape($this->updater->manual($latest)));
            $style->writeln("running the command with phpbm {$this->current}");
            return;
        }

        $style->writeln("<info>updated phpbm to {$latest}</info>");
        $this->exitCode = $this->updater->relaunch(array_slice($this->argv, 1));
        $event->disableCommand();
    }

    /** The exit code of the command run again by the new version replaces the one of the skipped command. */
    public function onTerminate(ConsoleTerminateEvent $event): void
    {
        if ($this->exitCode !== null) {
            $event->setExitCode($this->exitCode);
            $this->exitCode = null;
        }
    }

    public function enabled(string $command, InputInterface $input): bool
    {
        return !in_array($command, self::QUIET_COMMANDS, true)
            && !$input->hasParameterOption('--' . self::OPTION, true)
            && !self::disabledByEnv($this->env)
            && $input->isInteractive()
            && $this->tty
            && ($this->env['CI'] ?? '') === ''
            && !Versions::isDevelopment($this->current)
            && $this->config->updateCheck();
    }

    /** @param array<string,string> $env */
    public static function disabledByEnv(array $env): bool
    {
        $value = $env[self::ENV] ?? '';
        return $value !== '' && $value !== '0';
    }
}
