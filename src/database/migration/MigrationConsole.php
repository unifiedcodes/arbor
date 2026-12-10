<?php

namespace Arbor\database\migration;

use Arbor\console\Cli;
use Arbor\console\ConsoleContext;
use Arbor\scope\Scope;

class MigrationConsole
{
    public function __invoke()
    {
        $context = Scope::get(ConsoleContext::class);

        $database = Cli::ask('Enter database name');

        Cli::line("Database name: {$database}");

        if (!Cli::confirm('Do you want to continue?')) {
            Cli::line('Migration cancelled.');
            return 1;
        }

        Cli::line('Starting migration...');

        sleep(5);

        Cli::line('migration completed...');

        return 0;
    }

    public function confirm(
        string $question,
        bool $default = false
    ): bool {
        $hint = $default ? '[Y/n]' : '[y/N]';

        $answer = strtolower(
            $this->readLine("{$question} {$hint}: ")
        );

        if ($answer === '') {
            return $default;
        }

        return in_array($answer, ['y', 'yes'], true);
    }
}
