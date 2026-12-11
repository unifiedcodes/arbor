<?php

namespace Arbor\migration;

use RuntimeException;
use Throwable;

class Runner
{
    /**
     * Execute migrations.
     */
    public function run(array $migrations): void
    {
        foreach ($migrations as $file) {
            $this->runMigration($file, 'up');
        }
    }

    /**
     * Rollback migrations.
     */
    public function rollback(array $migrations): void
    {
        foreach ($migrations as $file) {
            $this->runMigration($file, 'down');
        }
    }

    /**
     * Load and execute a single migration.
     */
    protected function runMigration(string $file, string $direction): void
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new RuntimeException(
                "Invalid migration direction: {$direction}"
            );
        }

        if (!is_file($file)) {
            throw new RuntimeException(
                "Migration file not found: {$file}"
            );
        }

        try {
            $migration = require $file;

            if (!$migration instanceof MigrationInterface) {
                throw new RuntimeException(
                    "Invalid migration file: {$file}. "
                        . "Migration must return an instance of "
                        . MigrationInterface . "."
                );
            }

            $builders = $migration->{$direction}();

            if (!is_array($builders)) {
                throw new RuntimeException(
                    "Migration {$direction} must return an array "
                        . "of SchemaBuilder instances: {$file}"
                );
            }

            foreach ($builders as $builder) {
                if (!$builder instanceof SchemaBuilder) {
                    throw new RuntimeException(
                        "Migration {$direction} returned an invalid "
                            . "schema builder: {$file}"
                    );
                }

                $builder->execute();
            }
        } catch (Throwable $exception) {
            throw new RuntimeException(
                "Migration {$direction} failed: {$file}. "
                    . $exception->getMessage(),
                previous: $exception
            );
        }
    }
}
