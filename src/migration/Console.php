<?php

namespace Arbor\migration;

use Arbor\console\Cli;
use Throwable;

class Console
{
    /**
     * Run database migrations.
     */
    public function __invoke(): int
    {
        Cli::line('Starting migrations...');

        if (!Cli::confirm('Do you want to continue?')) {
            Cli::line('Migration cancelled.');
            return 1;
        }

        try {
            Migrate::migrate();

            Cli::line('Migrations completed successfully.');

            return 0;
        } catch (Throwable $exception) {
            Cli::error('Migration failed: ' . $exception->getMessage());

            return 1;
        }
    }

    /**
     * Create a new migration file.
     */
    public function make(): int
    {
        // Create a migration file in the configured destination directory.

        return 0;
    }
}
