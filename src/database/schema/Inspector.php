<?php

namespace Arbor\database\schema;

class Inspector
{
    protected array $provide = [];
    protected array $require = [];
    protected array $remove = [];

    public function inspect(Schema $schema): array
    {
        $this->provide = [];
        $this->require = [];
        $this->remove = [];

        foreach ($schema->getOperations() as $operation) {
            $this->inspectOperation($operation);
        }

        return [
            'provide' => $this->unique($this->provide),
            'require' => $this->unique($this->require),
            'remove'  => $this->unique($this->remove),
        ];
    }

    protected function inspectOperation(Operation $operation): void
    {
        match ($operation->type) {
            Action::CREATE,
            Action::CREATE_IF_NOT_EXISTS,
            Action::CREATE_TEMPORARY => $this->inspectCreate($operation),

            Action::ALTER => $this->inspectAlter($operation),

            Action::DROP => $this->inspectDrop($operation, true),

            Action::DROP_IF_EXISTS => $this->inspectDrop($operation, false),

            Action::TRUNCATE => $this->requireTable($operation->table),

            Action::RENAME => $this->inspectRename($operation),
        };
    }

    protected function inspectCreate(Operation $operation): void
    {
        $table = $operation->table;

        $this->provideTable($table);

        $this->inspectDefinition($operation);
    }

    protected function inspectAlter(Operation $operation): void
    {
        $table = $operation->table;

        $this->requireTable($table);

        $this->inspectDefinition($operation);

        $this->inspectChanges($operation);
    }

    protected function inspectDefinition(Operation $operation): void
    {
        if ($operation->definition === null) {
            return;
        }

        $table = $operation->table;

        // Newly defined columns.
        foreach ($operation->definition->getColumns() as $column) {
            $this->provideColumn($table, $column->name);
        }

        // Foreign key dependencies.
        foreach ($operation->definition->getForeignKeys() as $foreignKey) {
            $referencedTable = $foreignKey->referencedTable;

            // Ignore self-referencing foreign keys.
            if ($referencedTable === $table) {
                continue;
            }

            $this->requireTable($referencedTable);

            foreach ($foreignKey->referencedColumns as $column) {
                $this->requireColumn($referencedTable, $column);
            }
        }
    }

    protected function inspectChanges(Operation $operation): void
    {
        if ($operation->definition === null) {
            return;
        }

        $table = $operation->table;

        foreach ($operation->definition->getChanges() as $change) {
            switch ($change['type']) {
                case 'dropColumn':
                    $this->removeColumn(
                        $table,
                        $change['name']
                    );
                    break;

                case 'renameColumn':
                    $this->removeColumn(
                        $table,
                        $change['from']
                    );

                    $this->provideColumn(
                        $table,
                        $change['to']
                    );
                    break;

                case 'modifyColumn':
                    $column = $change['column'];

                    $this->requireColumn(
                        $table,
                        $column->name
                    );

                    $this->provideColumn(
                        $table,
                        $column->name
                    );
                    break;
            }
        }
    }

    protected function inspectDrop(
        Operation $operation,
        bool $requiresExistingTable
    ): void {
        $table = $operation->table;

        if ($requiresExistingTable) {
            $this->requireTable($table);
        }

        $this->removeTable($table);
    }

    protected function inspectRename(Operation $operation): void
    {
        $from = $operation->table;
        $to = $operation->options['renameTo'];

        $this->requireTable($from);

        $this->removeTable($from);
        $this->provideTable($to);
    }

    // ---------------------------------------------------------
    // Resource registration
    // ---------------------------------------------------------

    protected function provideTable(string $table): void
    {
        $this->provide[] = "table:{$table}";
    }

    protected function provideColumn(string $table, string $column): void
    {
        $this->provide[] = "column:{$table}.{$column}";
    }

    protected function requireTable(string $table): void
    {
        $this->require[] = "table:{$table}";
    }

    protected function requireColumn(string $table, string $column): void
    {
        $this->require[] = "column:{$table}.{$column}";
    }

    protected function removeTable(string $table): void
    {
        $this->remove[] = "table:{$table}";
    }

    protected function removeColumn(string $table, string $column): void
    {
        $this->remove[] = "column:{$table}.{$column}";
    }

    protected function unique(array $resources): array
    {
        return array_values(array_unique($resources));
    }
}
