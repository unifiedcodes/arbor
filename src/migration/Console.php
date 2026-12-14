<?php

namespace Arbor\migration;

use Arbor\console\Cli;
use Arbor\console\ConsoleContext;
use Arbor\scope\Scope;
use Throwable;
use RuntimeException;

class Console
{
    /**
     * Run database migrations.
     */
    public function run(): int
    {
        $context = Scope::get(ConsoleContext::class);
        $force = $context->isForced();

        Cli::line('Starting migrations...');

        if (!$force && !Cli::confirm('Do you want to continue?')) {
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
     * Roll back the latest migration batch.
     */
    public function rollback(): int
    {
        $context = Scope::get(ConsoleContext::class);
        $force = $context->isForced();

        Cli::line('Starting migration rollback...');

        if (!$force && !Cli::confirm('Do you want to continue?')) {
            Cli::line('Rollback cancelled.');
            return 1;
        }

        try {
            Migrate::rollback();
            Cli::line('Migration rollback completed successfully.');
            return 0;
        } catch (Throwable $exception) {
            Cli::error('Migration rollback failed: ' . $exception->getMessage());
            return 1;
        }
    }

    /**
     * Create a new migration file.
     */
    public function make(): int
    {
        $context = Scope::get(ConsoleContext::class);
        $module = $context->argument(0);

        if (!$module) {
            Cli::error('Please provide a module name.');
            Cli::line('Usage: php arbor migrate:make {modulename}');
            return 1;
        }

        try {
            $modulePath = Migrate::getLocation($module);

            if (!$modulePath) {
                throw new RuntimeException(
                    "Unknown migration module: {$module}"
                );
            }

            if (
                !is_dir($modulePath) &&
                !mkdir($modulePath, 0755, true) &&
                !is_dir($modulePath)
            ) {
                throw new RuntimeException(
                    "Unable to create migrations directory: {$modulePath}"
                );
            }

            $stubPath = __DIR__ . '/migration.stub';

            if (!is_file($stubPath)) {
                throw new RuntimeException(
                    "Migration stub not found: {$stubPath}"
                );
            }

            $stub = file_get_contents($stubPath);

            if ($stub === false) {
                throw new RuntimeException('Unable to read migration stub.');
            }

            $filename = date('YmdHis') . '_migration.php';
            $filepath = $modulePath . DIRECTORY_SEPARATOR . $filename;

            if (file_put_contents($filepath, $stub, LOCK_EX) === false) {
                throw new RuntimeException(
                    "Unable to create migration file: {$filepath}"
                );
            }

            Cli::line("Migration created: {$filepath}");

            return 0;
        } catch (Throwable $exception) {
            Cli::error('Migration creation failed: ' . $exception->getMessage());
            return 1;
        }
    }
}
