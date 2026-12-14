<?php

namespace Arbor\migration;

interface StoreInterface
{
    /**
     * Create the migration repository if it doesn't exist.
     */
    public function createRepository(): void;

    /**
     * Get all executed migrations.
     */
    public function getRan(): array;

    /**
     * Get the latest batch number.
     */
    public function getLastBatchNumber(): int;

    /**
     * Record a successfully executed migration.
     */
    public function log(
        string $migration,
        string $module,
        int $batch
    ): void;

    /**
     * Delete a migration record.
     */
    public function delete(string $migration): void;

    /**
     * Get migrations belonging to a specific batch.
     */
    public function getMigrationsByBatch(int $batch): array;

    /**
     * Get the latest batch of migrations.
     */
    public function getLastBatch(): array;
}
