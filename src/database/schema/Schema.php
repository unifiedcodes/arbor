<?php

namespace Arbor\schema;

class Schema
{
    public function create(string $table, Closure $callback): void {}

    // public function table(string $table, Closure $callback): void;

    // public function drop(string $table): void;

    // public function dropIfExists(string $table): void;

    // public function rename(string $from, string $to): void;

    // public function hasTable(string $table): bool;

    // public function hasColumn(string $table, string $column): bool;
}
