<?php

namespace Arbor\database\schema;

use Arbor\database\schema\grammar\SchemaGrammar;

class Schema
{
    protected array $create = [];

    public function create(string $tableName, callable $callback): static
    {
        $table = new Table($tableName);

        $callback($table);

        $this->create[] = $table;

        return $this;
    }

    public function getProperties(): array
    {
        return [
            'create' => $this->create,
        ];
    }
}
