<?php

namespace Arbor\migration;

use RuntimeException;
use Throwable;
use Arbor\database\schema\SchemaBuilder;

class Runner
{
    public function __construct(
        protected StoreInterface $store = new Store()
    ) {}

    /**
     * Execute all pending migrations.
     */
    public function run(array $migrations): void
    {
        $this->store->createRepository();

        $ran = $this->store->getRan();
        $ran = array_flip($ran);

        $pending = [];

        foreach ($migrations as $migration) {
            $identifier = $this->identifier(
                $migration['module'],
                $migration['file']
            );

            if (isset($ran[$identifier])) {
                continue;
            }

            $pending[] = [
                ...$migration,
                'identifier' => $identifier,
            ];
        }

        if (empty($pending)) {
            return;
        }

        $batch = $this->store->getLastBatchNumber() + 1;

        foreach ($pending as $migration) {
            $this->runMigration($migration['file'], 'up');

            $this->store->log(
                $migration['identifier'],
                $migration['module'],
                $batch
            );
        }
    }

    /**
     * Roll back the latest migration batch.
     */
    public function rollback(array $migrations): void
    {
        $this->store->createRepository();

        $lastBatch = $this->store->getLastBatch();

        if (empty($lastBatch)) {
            return;
        }

        $available = [];

        foreach ($migrations as $migration) {
            $identifier = $this->identifier(
                $migration['module'],
                $migration['file']
            );

            $available[$identifier] = $migration['file'];
        }

        foreach ($lastBatch as $identifier) {
            if (!isset($available[$identifier])) {
                throw new RuntimeException(
                    "Migration file not found for rollback: {$identifier}"
                );
            }

            $this->runMigration(
                $available[$identifier],
                'down'
            );

            $this->store->delete($identifier);
        }
    }

    /**
     * Generate a stable migration identifier.
     */
    protected function identifier(
        string $module,
        string $file
    ): string {
        return $module . '/' . pathinfo($file, PATHINFO_FILENAME);
    }

    /**
     * Load and execute a single migration.
     */
    protected function runMigration(
        string $file,
        string $direction
    ): void {
        if (!is_file($file)) {
            throw new RuntimeException(
                "Migration file not found: {$file}"
            );
        }

        try {
            $migration = require $file;

            if (!$migration instanceof MigrationInterface) {
                throw new RuntimeException(
                    "Invalid migration file: {$file}"
                );
            }

            $migration->{$direction}();
        } catch (Throwable $exception) {
            throw new RuntimeException(
                "Migration {$direction} failed: {$file}. "
                    . $exception->getMessage(),
                previous: $exception
            );
        }
    }

    /**
     * Load and invoke a migration method.
     *
     * Migrations may execute operations internally and return [],
     * or return SchemaBuilder instances for the Runner to execute.
     */
    protected function getOperations(
        string $file,
        string $direction
    ): array {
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
