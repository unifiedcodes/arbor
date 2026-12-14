<?php

namespace Arbor\migration;

use Arbor\database\DB;
use Arbor\database\schema\Table;
use Arbor\migration\StoreInterface;


class Store implements StoreInterface
{
    protected string $table = 'migrations';

    /**
     * Create migration repository if it doesn't exist.
     */
    public function createRepository(): void
    {
        DB::schema()
            ->createIfNotExists($this->table, function (Table $table) {

                $table->id();

                $table->string('migration')->unique();

                $table->string('module');

                $table->integer('batch')->unsigned();

                $table->timestamp('executed_at')->nullable();
            })
            ->execute();
    }

    /**
     * Get all executed migration identifiers.
     */
    public function getRan(): array
    {
        return DB::table($this->table)
            ->pluck('migration');
    }

    /**
     * Get the latest batch number.
     */
    public function getLastBatchNumber(): int
    {
        return (int) DB::table($this->table)
            ->max('batch');
    }

    /**
     * Record a successfully executed migration.
     */
    public function log(
        string $migration,
        string $module,
        int $batch
    ): void {

        DB::table($this->table)->insert([
            'migration' => $migration,
            'module' => $module,
            'batch' => $batch,
            'executed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Delete a migration record.
     */
    public function delete(string $migration): void
    {
        DB::table($this->table)
            ->where('migration', $migration)
            ->delete();
    }

    /**
     * Get migrations belonging to a specific batch.
     *
     * Returns them in reverse execution order.
     */
    public function getMigrationsByBatch(int $batch): array
    {
        return DB::table($this->table)
            ->where('batch', $batch)
            ->orderBy('id', 'desc')
            ->pluck('migration');
    }

    /**
     * Get migrations belonging to the latest batch.
     */
    public function getLastBatch(): array
    {
        $batch = $this->getLastBatchNumber();

        if ($batch === 0) {
            return [];
        }

        return $this->getMigrationsByBatch($batch);
    }
}
