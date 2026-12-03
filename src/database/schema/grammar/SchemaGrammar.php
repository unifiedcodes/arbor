<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\Expression;
use Arbor\database\schema\Column;
use Arbor\database\schema\Index;
use Arbor\database\schema\Table;
use Arbor\database\schema\ForeignKey;
use InvalidArgumentException;

abstract class SchemaGrammar
{
    /** Quote driver-specific identifiers. */
    abstract protected function wrap(string $input): string;

    /** Compile a driver-specific SQL literal. */
    abstract protected function compileLiteral(mixed $value): string;


    /**
     * Compile schema operations into SQL statements.
     *
     * The input shape is intentionally kept compatible with the existing
     * grammar: ['create' => [Table, ...]].
     */
    public function compile(array $properties): array
    {
        $statements = [];

        foreach ($properties['create'] ?? [] as $table) {
            if (!$table instanceof Table) {
                throw new InvalidArgumentException(
                    'Create operations must contain Table definitions.'
                );
            }

            $statements[] = $this->compileCreate($table);
        }

        return $statements;
    }

    /** Compile a CREATE TABLE statement. */
    protected function compileCreate(Table $table): string
    {
        $definitions = array_merge(
            $this->compileTableColumns($table),
            $this->compileTableIndexes($table),
            $this->compileTableForeignKeys($table)
        );

        $tableName = $this->wrap($table->getTable());

        return "CREATE TABLE {$tableName} (\n    "
            . implode(",\n    ", $definitions)
            . "\n);";
    }


    /** Compile all table columns. */
    protected function compileTableColumns(Table $table): array
    {
        $definitions = [];

        foreach ($table->getColumns() as $column) {
            $definitions[] = $this->compileColumn($column);
        }

        return $definitions;
    }

    /** Compile an individual column definition. */
    protected function compileColumn(Column $column): string
    {
        $name = $this->wrap($column->name);
        $type = $this->compileType($column);
        $options = $column->options;

        $sql = "{$name} {$type}";

        if (!empty($options['unsigned'])) {
            $sql .= ' UNSIGNED';
        }

        if (!empty($options['autoIncrement'])) {
            $sql .= ' AUTO_INCREMENT';
        }

        if (array_key_exists('nullable', $options)) {
            $sql .= $options['nullable'] ? ' NULL' : ' NOT NULL';
        } else {
            $sql .= ' NOT NULL';
        }

        if (array_key_exists('default', $options)) {
            $sql .= ' DEFAULT ' . $this->compileDefault($options['default']);
        }

        return $sql;
    }

    /** Map Arbor column types to MySQL types. */
    protected function compileType(Column $column): string
    {
        $options = $column->options;

        return match ($column->type) {
            'integer' => 'INT',
            'bigInteger' => 'BIGINT',
            'boolean' => 'TINYINT(1)',
            'text' => 'TEXT',
            'timestamp' => 'TIMESTAMP',

            'string' => 'VARCHAR(' . $this->validateLength(
                $options['length'] ?? 255
            ) . ')',

            'char' => 'CHAR(' . $this->validateLength(
                $options['length'] ?? 1
            ) . ')',

            'decimal' => 'DECIMAL('
                . $this->validateLength($options['precision'] ?? 8)
                . ','
                . $this->validateScale($options['scale'] ?? 2)
                . ')',

            default => throw new InvalidArgumentException(
                "Unsupported column type: {$column->type}"
            ),
        };
    }



    /** Compile a default value. */
    protected function compileDefault(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if ($value instanceof Expression) {
            return $value->getValue();
        }

        return $this->compileLiteral($value);
    }

    /** Validate a positive integer schema argument. */
    protected function validateLength(mixed $value): int
    {
        if (!is_int($value) || $value < 1) {
            throw new InvalidArgumentException(
                'Length and precision must be positive integers.'
            );
        }

        return $value;
    }

    /** Validate a non-negative integer schema argument. */
    protected function validateScale(mixed $value): int
    {
        if (!is_int($value) || $value < 0) {
            throw new InvalidArgumentException(
                'Scale must be a non-negative integer.'
            );
        }

        return $value;
    }

    /** Compile all table indexes. */
    protected function compileTableIndexes(Table $table): array
    {
        $indexes = $table->getIndexes();

        $definitions = [];

        foreach ($indexes as $index) {
            $definitions[] = $this->compileIndex($table, $index);
        }

        return $definitions;
    }

    /** Compile an index definition. */
    protected function compileIndex(Table $table, Index $index): string
    {
        $columns = implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $index->columns
        ));

        if ($index->type === 'primary') {
            return "PRIMARY KEY ({$columns})";
        }

        $name = $this->wrap($this->resolveIndexName($table, $index));

        return match ($index->type) {
            'index' => "INDEX {$name} ({$columns})",
            'unique' => "UNIQUE INDEX {$name} ({$columns})",
            'fullText' => "FULLTEXT INDEX {$name} ({$columns})",
            default => throw new InvalidArgumentException(
                "Unsupported index type: {$index->type}"
            ),
        };
    }


    /** Resolve an explicit or generated index name. */
    protected function resolveIndexName(Table $table, Index $index): ?string
    {
        if ($index->type === 'primary') {
            return null;
        }

        if ($index->name !== null) {
            return $index->name;
        }

        $suffix = match ($index->type) {
            'index' => 'index',
            'unique' => 'unique',
            'fullText' => 'fulltext',
            default => throw new InvalidArgumentException(
                "Unsupported index type: {$index->type}"
            ),
        };

        return $table->getTable()
            . '_' . implode('_', $index->columns)
            . '_' . $suffix;
    }


    /** Compile all table foreign keys. */
    protected function compileTableForeignKeys(Table $table): array
    {
        $foreignKeys = $table->getForeignKeys();

        $definitions = [];

        foreach ($foreignKeys as $foreignKey) {
            $definitions[] = $this->compileForeignKey(
                $foreignKey
            );
        }

        return $definitions;
    }

    /** Compile an individual foreign key. */
    protected function compileForeignKey(ForeignKey $foreignKey): string
    {
        $columns = implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $foreignKey->columns
        ));

        $referencedColumns = implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $foreignKey->referencedColumns
        ));

        $name = $foreignKey->name
            ?? 'fk_' . implode('_', $foreignKey->columns);

        $sql = 'CONSTRAINT ' . $this->wrap($name)
            . " FOREIGN KEY ({$columns})"
            . ' REFERENCES ' . $this->wrap($foreignKey->referencedTable)
            . " ({$referencedColumns})";

        if ($foreignKey->onDelete !== null) {
            $sql .= ' ON DELETE ' . $foreignKey->onDelete;
        }

        if ($foreignKey->onUpdate !== null) {
            $sql .= ' ON UPDATE ' . $foreignKey->onUpdate;
        }

        return $sql;
    }
}
