<?php

namespace Arbor\database\schema\grammar;

class SchemaGrammar
{
    /**
     * Compile a CREATE TABLE statement.
     */
    protected function compileCreate(Table $table): string
    {
        $table = $this->quoteIdentifier($table->getTable());

        $definitions = [];

        foreach ($table->getColumns() as $column) {
            $definitions[] = $this->compileColumn($column);
        }

        if (empty($definitions)) {
            throw new InvalidArgumentException(
                'A table must contain at least one column.'
            );
        }

        return "CREATE TABLE {$table} (\n    "
            . implode(",\n    ", $definitions)
            . "\n);";
    }

    /**
     * Compile an individual column.
     */
    protected function compileColumn(ColumnDefinition $column): string
    {
        $name = $this->quoteIdentifier($column->name);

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
            $sql .= ' DEFAULT ' . $this->compileDefault(
                $options['default']
            );
        }

        if (!empty($options['primary'])) {
            $sql .= ' PRIMARY KEY';
        }

        return $sql;
    }

    /**
     * Compile the SQL data type.
     */
    protected function compileType(ColumnDefinition $column): string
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
                . $this->validateLength($options['scale'] ?? 2)
                . ')',

            default => throw new InvalidArgumentException(
                "Unsupported column type: {$column->type}"
            ),
        };
    }

    /**
     * Compile a default value.
     */
    protected function compileDefault(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException(
                    'Invalid numeric default value.'
                );
            }

            return (string) $value;
        }

        if (is_string($value)) {
            return "'" . str_replace("'", "''", $value) . "'";
        }

        throw new InvalidArgumentException(
            'Unsupported default value type.'
        );
    }

    /**
     * Validate numeric type lengths.
     */
    protected function validateLength(int $value): int
    {
        if ($value < 1) {
            throw new InvalidArgumentException(
                'Column length and precision must be positive.'
            );
        }

        return $value;
    }

    /**
     * Quote MySQL identifiers.
     */
    protected function quoteIdentifier(string $identifier): string
    {
        if ($identifier === '') {
            throw new InvalidArgumentException(
                'Identifier cannot be empty.'
            );
        }

        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
