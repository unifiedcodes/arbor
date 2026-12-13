<?php

namespace Arbor\migration;

use RuntimeException;
use Throwable;
use Arbor\database\schema\SchemaBuilder;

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
        if (!is_file($file)) {
            throw new RuntimeException(
                "Migration file not found: {$file}"
            );
        }

        try {
            $builders = $this->getBuilders($file, $direction);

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

    protected function getBuilders(string $file, string $direction): array
    {
        $migration = require $file;

        if (!$migration instanceof MigrationInterface) {
            throw new RuntimeException(
                "Invalid migration file: {$file}. "
                    . "Migration must return an instance of "
                    . MigrationInterface::class . "."
            );
        }

        return $migration->{$direction}();
    }
}
