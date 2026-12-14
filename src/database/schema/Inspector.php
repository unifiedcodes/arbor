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

    // ---------------------------------------------------------
    // Table operations
    // ---------------------------------------------------------

    protected function inspectCreate(Operation $operation): void
    {
        $this->provideTable($operation->table);

        $this->inspectDefinition($operation, true);
    }

    protected function inspectAlter(Operation $operation): void
    {
        $this->requireTable($operation->table);

        $this->inspectDefinition($operation, false);

        $this->inspectChanges($operation);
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
    // Table definition
    // ---------------------------------------------------------

    protected function inspectDefinition(
        Operation $operation,
        bool $creating
    ): void {
        $definition = $operation->definition;

        if ($definition === null) {
            return;
        }

        $table = $operation->table;

        // Columns
        foreach ($definition->getColumns() as $column) {
            $this->provideColumn($table, $column->name);
        }

        // Indexes
        foreach ($definition->getIndexes() as $index) {
            $this->inspectIndex(
                $table,
                $index,
                $creating
            );
        }

        // Foreign keys
        foreach ($definition->getForeignKeys() as $foreignKey) {
            $this->inspectForeignKey(
                $table,
                $foreignKey,
                $creating
            );
        }
    }

    // ---------------------------------------------------------
    // Index operations
    // ---------------------------------------------------------

    protected function inspectIndex(
        string $table,
        Index $index,
        bool $creating
    ): void {
        $type = strtolower($index->type);

        // Primary keys have their own resource identifier.
        if ($type === 'primary') {
            $this->providePrimary($table);

            return;
        }

        $this->provideIndex(
            $table,
            $this->indexName($index)
        );

        // When adding an index to an existing table,
        // the indexed columns must already exist.
        if (!$creating) {
            $this->requireTable($table);

            foreach ($index->columns as $column) {
                $this->requireColumn($table, $column);
            }
        }
    }

    protected function inspectIndexChanges(
        string $table,
        array $change
    ): void {
        switch ($change['type']) {
            case 'dropIndex':
                $name = $change['name'];

                $this->requireIndex($table, $name);
                $this->removeIndex($table, $name);
                break;

            case 'dropPrimary':
                $this->requirePrimary($table);
                $this->removePrimary($table);
                break;

            case 'renameIndex':
                $from = $change['from'];
                $to = $change['to'];

                $this->requireIndex($table, $from);

                $this->removeIndex($table, $from);
                $this->provideIndex($table, $to);
                break;
        }
    }

    protected function indexName(Index $index): string
    {
        if ($index->name !== null) {
            return $index->name;
        }

        // Deterministic identity for unnamed indexes.
        return strtolower($index->type)
            . ':'
            . implode('_', $index->columns);
    }

    // ---------------------------------------------------------
    // Foreign key operations
    // ---------------------------------------------------------

    protected function inspectForeignKey(
        string $table,
        ForeignKey $foreignKey,
        bool $creating
    ): void {
        $name = $this->foreignKeyName($foreignKey);

        $this->provideForeign($table, $name);

        // Foreign key local columns must exist.
        if (!$creating) {
            $this->requireTable($table);

            foreach ($foreignKey->columns as $column) {
                $this->requireColumn($table, $column);
            }
        }

        // Referenced table and columns must exist.
        $referencedTable = $foreignKey->referencedTable;

        if ($referencedTable === $table) {
            return;
        }

        $this->requireTable($referencedTable);

        foreach ($foreignKey->referencedColumns as $column) {
            $this->requireColumn($referencedTable, $column);
        }
    }

    protected function inspectForeignKeyChanges(
        string $table,
        array $change
    ): void {
        if ($change['type'] !== 'dropForeign') {
            return;
        }

        $name = $change['name'];

        $this->requireForeign($table, $name);
        $this->removeForeign($table, $name);
    }

    protected function foreignKeyName(ForeignKey $foreignKey): string
    {
        if ($foreignKey->name !== null) {
            return $foreignKey->name;
        }

        // Deterministic identity for unnamed foreign keys.
        return implode('_', $foreignKey->columns) . '_foreign';
    }

    // ---------------------------------------------------------
    // Column changes
    // ---------------------------------------------------------

    protected function inspectChanges(Operation $operation): void
    {
        $table = $operation->table;

        foreach ($operation->definition->getChanges() as $change) {
            switch ($change['type']) {
                case 'dropColumn':
                    $this->requireColumn($table, $change['name']);
                    $this->removeColumn($table, $change['name']);
                    break;

                case 'renameColumn':
                    $this->requireColumn($table, $change['from']);

                    $this->removeColumn($table, $change['from']);
                    $this->provideColumn($table, $change['to']);
                    break;

                case 'modifyColumn':
                    $column = $change['column'];

                    $this->requireColumn($table, $column->name);
                    $this->provideColumn($table, $column->name);
                    break;
            }
        }

        // Index changes
        foreach ($operation->definition->getChanges() as $change) {
            $this->inspectIndexChanges($table, $change);
        }

        // Foreign key changes
        foreach ($operation->definition->getChanges() as $change) {
            $this->inspectForeignKeyChanges($table, $change);
        }
    }

    // ---------------------------------------------------------
    // Resource registration
    // ---------------------------------------------------------

    protected function provideTable(string $table): void
    {
        $this->provide[] = "table:{$table}";
    }

    protected function requireTable(string $table): void
    {
        $this->require[] = "table:{$table}";
    }

    protected function removeTable(string $table): void
    {
        $this->remove[] = "table:{$table}";
    }

    protected function provideColumn(
        string $table,
        string $column
    ): void {
        $this->provide[] = "column:{$table}.{$column}";
    }

    protected function requireColumn(
        string $table,
        string $column
    ): void {
        $this->require[] = "column:{$table}.{$column}";
    }

    protected function removeColumn(
        string $table,
        string $column
    ): void {
        $this->remove[] = "column:{$table}.{$column}";
    }

    protected function provideIndex(
        string $table,
        string $name
    ): void {
        $this->provide[] = "index:{$table}.{$name}";
    }

    protected function requireIndex(
        string $table,
        string $name
    ): void {
        $this->require[] = "index:{$table}.{$name}";
    }

    protected function removeIndex(
        string $table,
        string $name
    ): void {
        $this->remove[] = "index:{$table}.{$name}";
    }

    protected function providePrimary(string $table): void
    {
        $this->provide[] = "primary:{$table}";
    }

    protected function requirePrimary(string $table): void
    {
        $this->require[] = "primary:{$table}";
    }

    protected function removePrimary(string $table): void
    {
        $this->remove[] = "primary:{$table}";
    }

    protected function provideForeign(
        string $table,
        string $name
    ): void {
        $this->provide[] = "foreign:{$table}.{$name}";
    }

    protected function requireForeign(
        string $table,
        string $name
    ): void {
        $this->require[] = "foreign:{$table}.{$name}";
    }

    protected function removeForeign(
        string $table,
        string $name
    ): void {
        $this->remove[] = "foreign:{$table}.{$name}";
    }

    // ---------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------

    protected function unique(array $resources): array
    {
        return array_values(array_unique($resources));
    }
}
