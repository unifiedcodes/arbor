<?php

namespace Arbor\database\schema;

use Arbor\database\schema\grammar\SchemaGrammar;

class Schema
{
    protected array $operations = [];

    protected function addOperation(
        Action $action,
        string $tableName,
        ?callable $callback = null,
        array $options = []
    ): static {
        $definition = null;

        if ($callback !== null) {
            $definition = new Table();

            $callback($definition);
        }

        $this->operations[] = new Operation(
            $action,
            $tableName,
            $definition,
            $options
        );

        return $this;
    }

    public function create(string $tableName, callable $callback): static
    {
        return $this->addOperation(
            Action::CREATE,
            $tableName,
            $callback
        );
    }

    public function createIfNotExists(
        string $tableName,
        callable $callback
    ): static {
        return $this->addOperation(
            Action::CREATE_IF_NOT_EXISTS,
            $tableName,
            $callback
        );
    }

    public function createTemporary(
        string $tableName,
        callable $callback
    ): static {
        return $this->addOperation(
            Action::CREATE_TEMPORARY,
            $tableName,
            $callback
        );
    }

    public function alter(string $tableName, callable $callback): static
    {
        return $this->addOperation(
            Action::ALTER,
            $tableName,
            $callback
        );
    }

    public function drop(string $tableName): static
    {
        return $this->addOperation(Action::DROP, $tableName);
    }

    public function dropIfExists(string $tableName): static
    {
        return $this->addOperation(Action::DROP_IF_EXISTS, $tableName);
    }

    public function truncate(string $tableName): static
    {
        return $this->addOperation(Action::TRUNCATE, $tableName);
    }

    public function rename(string $from, string $to): static
    {
        return $this->addOperation(
            Action::RENAME,
            $from,
            null,
            ['renameTo' => $to]
        );
    }

    public function getOperations(): array
    {
        return $this->operations;
    }
}
