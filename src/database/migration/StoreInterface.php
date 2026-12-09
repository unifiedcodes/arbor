<?php

namespace Arbor\database\migration;


interface StoreInterface
{
    public function hasRun(string $migration): bool;

    public function log(string $migration, int $batch): void;

    public function delete(string $migration): void;

    public function getRan(): array;

    public function getLastBatch(): int;

    public function getMigrationsByBatch(int $batch): array;
}
