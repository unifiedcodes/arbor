<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\Expression;
use Arbor\database\schema\Column;
use Arbor\database\schema\Index;
use Arbor\database\schema\Table;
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
        $this->validateTableStructure($table);

        $definitions = array_merge(
            $this->compileTableColumns($table),
            $this->compileTableIndexes($table)
        );

        $tableName = $this->wrap($table->getTable());

        return "CREATE TABLE {$tableName} (\n    "
            . implode(",\n    ", $definitions)
            . "\n);";
    }

    /** Validate only Arbor-level structural consistency. */
    protected function validateTableStructure(Table $table): void
    {
        $columns = $table->getColumns();

        if ($columns === []) {
            throw new InvalidArgumentException(
                'A table must contain at least one column.'
            );
        }

        $names = [];

        foreach ($columns as $column) {
            if (!$column instanceof Column) {
                throw new InvalidArgumentException(
                    'Table columns must be Column definitions.'
                );
            }

            // wrap() performs the common empty-identifier check.
            $this->wrap($column->name);

            if (isset($names[$column->name])) {
                throw new InvalidArgumentException(
                    "Duplicate column name [{$column->name}]."
                );
            }

            $names[$column->name] = true;
        }

        $this->wrap($table->getTable());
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
        $this->validateColumnDefinition($column);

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

    /** Validate Arbor's option representation, not database compatibility. */
    protected function validateColumnDefinition(Column $column): void
    {
        $supportedOptions = [
            'length',
            'precision',
            'scale',
            'autoIncrement',
            'unsigned',
            'nullable',
            'default',
        ];

        foreach (array_keys($column->options) as $option) {
            if (!in_array($option, $supportedOptions, true)) {
                throw new InvalidArgumentException(
                    "Unsupported column option [{$option}]."
                );
            }
        }

        foreach (['autoIncrement', 'unsigned', 'nullable'] as $option) {
            if (
                array_key_exists($option, $column->options)
                && !is_bool($column->options[$option])
            ) {
                throw new InvalidArgumentException(
                    "Column option [{$option}] must be a boolean."
                );
            }
        }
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
        $this->validateIndexes($table, $indexes);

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

    /** Validate index definitions against the Arbor table definition. */
    protected function validateIndexes(Table $table, array $indexes): void
    {
        $availableColumns = array_map(
            fn(Column $column) => $column->name,
            $table->getColumns()
        );

        $primaryCount = 0;
        $definitions = [];
        $names = [];

        foreach ($indexes as $index) {
            if (!$index instanceof Index) {
                throw new InvalidArgumentException(
                    'Table indexes must be Index definitions.'
                );
            }

            $this->validateIndex($index, $availableColumns);

            if ($index->type === 'primary' && ++$primaryCount > 1) {
                throw new InvalidArgumentException(
                    'A table can have only one primary key.'
                );
            }

            $definition = serialize([$index->type, $index->columns]);

            if (isset($definitions[$definition])) {
                throw new InvalidArgumentException(
                    'Duplicate index definition.'
                );
            }

            $definitions[$definition] = true;

            $name = $this->resolveIndexName($table, $index);

            if ($name === null) {
                continue;
            }

            $this->wrap($name);

            if (isset($names[$name])) {
                throw new InvalidArgumentException(
                    "Duplicate index name [{$name}]."
                );
            }

            $names[$name] = true;
        }
    }

    /** Validate the shape and references of one index. */
    protected function validateIndex(Index $index, array $availableColumns): void
    {
        if (!in_array($index->type, ['index', 'unique', 'primary', 'fullText'], true)) {
            throw new InvalidArgumentException(
                "Unsupported index type: {$index->type}"
            );
        }

        if ($index->columns === []) {
            throw new InvalidArgumentException(
                'An index must contain at least one column.'
            );
        }

        foreach ($index->columns as $column) {
            if (!is_string($column) || $column === '') {
                throw new InvalidArgumentException(
                    'Invalid index column name.'
                );
            }

            if (!in_array($column, $availableColumns, true)) {
                throw new InvalidArgumentException(
                    "Index references unknown column [{$column}]."
                );
            }
        }

        if (count($index->columns) !== count(array_unique($index->columns))) {
            throw new InvalidArgumentException(
                'An index cannot contain duplicate columns.'
            );
        }

        if ($index->type === 'primary' && $index->name !== null) {
            throw new InvalidArgumentException(
                'A primary key cannot have a custom name.'
            );
        }

        if ($index->name !== null && $index->name === '') {
            throw new InvalidArgumentException(
                'Index name cannot be empty.'
            );
        }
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
}
