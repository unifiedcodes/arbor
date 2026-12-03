<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\schema\Action;
use Arbor\database\schema\Operation;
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
    abstract protected function literal(mixed $value): string;

    // stub for shrotening identifier.
    protected function shortenIdentifier(
        string $name
    ): string {
        return $name;
    }

    public function __construct(protected bool $groupAlterStatements = true) {}

    /**
     * Compile schema operations into SQL statements.
     */
    public function compile(array $operations): array
    {
        $statements = [];

        foreach ($operations as $operation) {

            $compiled = $this->operation($operation);

            array_push($statements, ...$compiled);
        }

        return $statements;
    }

    /**
     * Compile an individual schema operation.
     */
    protected function operation(Operation $operation): array
    {
        return (array) match ($operation->type) {
            Action::CREATE => $this->create($operation),

            Action::ALTER => $this->alter($operation),

            Action::DROP => $this->drop($operation),

            Action::DROP_IF_EXISTS => $this->drop($operation, true),

            Action::TRUNCATE => $this->truncate($operation),

            Action::RENAME => $this->rename($operation),
        };
    }

    /** Compile a CREATE TABLE statement. */
    protected function create(Operation $operation): string
    {
        $tableName = $operation->table;
        $table = $operation->definition;

        $definitions = array_merge(
            $this->columns($table),
            $this->indexes($tableName, $table),
            $this->foreignKeys($tableName, $table)
        );

        $options = $this->tableOptions($table);

        return "CREATE TABLE {$this->wrap($tableName)} (\n    "
            . implode(",\n    ", $definitions)
            . "\n)"
            . ($options ? ' ' . implode(' ', $options) : '')
            . ';';
    }

    /** Compile table options. */
    protected function tableOptions(Table $table): array
    {
        $options = $table->getOptions();

        $compiled = [];

        foreach ($options as $option => $value) {
            $compiled[] = match ($option) {

                'engine' => 'ENGINE=' . $value,

                'charset' => 'DEFAULT CHARSET=' . $value,

                'collation' => 'COLLATE=' . $value,

                'comment' => 'COMMENT=' . $this->literal($value),

                default => throw new InvalidArgumentException(
                    "Unsupported table option: {$option}"
                ),
            };
        }

        return $compiled;
    }


    /** Compile all table columns. */
    protected function columns(Table $table): array
    {
        $definitions = [];

        foreach ($table->getColumns() as $column) {
            $definitions[] = $this->column($column);
        }

        return $definitions;
    }

    /** Compile an individual column definition. */
    protected function column(Column $column): string
    {
        $name = $this->wrap($column->name);
        $type = $this->columnType($column);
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
            $sql .= ' DEFAULT ' . $this->defaultValue($options['default']);
        }

        return $sql;
    }

    /** Map Arbor column types to MySQL types. */
    protected function columnType(Column $column): string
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
    protected function defaultValue(mixed $value): string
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
    protected function indexes(string $tableName, Table $table): array
    {
        $indexes = $table->getIndexes();

        $definitions = [];

        foreach ($indexes as $index) {
            $definitions[] = $this->index($tableName, $index);
        }

        return $definitions;
    }

    /** Compile an index definition. */
    protected function index(string $tableName, Index $index): string
    {
        $columns = implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $index->columns
        ));

        if ($index->type === 'primary') {
            return "PRIMARY KEY ({$columns})";
        }

        $name = $this->wrap($this->resolveIndexName($tableName, $index));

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
    protected function resolveIndexName(string $tableName, Index $index): ?string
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

        $name = $tableName
            . '_' . implode('_', $index->columns)
            . '_' . $suffix;

        return $this->shortenIdentifier($name);
    }


    /** Compile all table foreign keys. */
    protected function foreignKeys(string $tableName, Table $table): array
    {
        $definitions = [];

        foreach ($table->getForeignKeys() as $foreignKey) {
            $definitions[] = $this->foreignKey(
                $tableName,
                $foreignKey
            );
        }

        return $definitions;
    }

    /** Compile an individual foreign key. */
    protected function foreignKey(
        string $tableName,
        ForeignKey $foreignKey
    ): string {
        $columns = implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $foreignKey->columns
        ));

        $referencedColumns = implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $foreignKey->referencedColumns
        ));

        $name = $foreignKey->name;

        if ($name === null) {
            $name = $tableName
                . '_' . implode('_', $foreignKey->columns)
                . '_foreign';

            $name = $this->shortenIdentifier($name);
        }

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

    /** Compile an ALTER TABLE operation. */
    protected function alter(Operation $operation): array|string
    {
        $tableName = $operation->table;
        $table = $operation->definition;

        $clauses = [];

        // Add columns
        foreach ($this->columns($table) as $column) {
            $clauses[] = 'ADD COLUMN ' . $column;
        }

        // Add indexes
        foreach ($this->indexes($tableName, $table) as $index) {
            $clauses[] = 'ADD ' . $index;
        }

        // Add foreign keys
        foreach ($this->foreignKeys($tableName, $table) as $foreignKey) {
            $clauses[] = 'ADD ' . $foreignKey;
        }

        // Other changes
        foreach ($table->getChanges() as $change) {
            $clauses[] = $this->alterClause($change);
        }

        array_push(
            $clauses,
            ...$this->tableOptions($table)
        );

        if (empty($clauses)) {
            return [];
        }

        $alterSql = "ALTER TABLE {$this->wrap($tableName)}";

        if ($this->groupAlterStatements) {
            return $alterSql . ' ' . implode(",\n    ", $clauses) . ';';
        }

        return array_map(
            fn(string $clause) => $alterSql . ' ' . $clause . ';',
            $clauses
        );
    }

    /** Compile an individual alteration. */
    protected function alterClause(array $change): string
    {
        return match ($change['type']) {

            'dropColumn' => 'DROP COLUMN ' . $this->wrap($change['name']),

            'renameColumn' => 'RENAME COLUMN '
                . $this->wrap($change['from'])
                . ' TO '
                . $this->wrap($change['to']),

            'modifyColumn' => 'MODIFY COLUMN '
                . $this->column($change['column']),

            // Index operations
            'dropIndex' => 'DROP INDEX '
                . $this->wrap($change['name']),

            'dropPrimary' => 'DROP PRIMARY KEY',

            'renameIndex' => 'RENAME INDEX '
                . $this->wrap($change['from'])
                . ' TO '
                . $this->wrap($change['to']),

            'dropForeign' => 'DROP FOREIGN KEY '
                . $this->wrap($change['name']),

            default => throw new InvalidArgumentException(
                "Unsupported alter operation: {$change['type']}"
            ),
        };
    }

    /** Compile a DROP TABLE statement. */
    protected function drop(
        Operation $operation,
        bool $ifExists = false
    ): string {

        $tableName = $this->wrap($operation->table);

        return 'DROP TABLE '
            . ($ifExists ? 'IF EXISTS ' : '')
            . $tableName
            . ';';
    }


    protected function truncate(Operation $operation): string
    {
        return 'TRUNCATE TABLE '
            . $this->wrap($operation->table)
            . ';';
    }

    protected function rename(Operation $operation): string
    {
        return 'RENAME TABLE '
            . $this->wrap($operation->table)
            . ' TO '
            . $this->wrap($operation->options['renameTo'])
            . ';';
    }
}
