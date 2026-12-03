<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\Expression;
use Arbor\database\schema\Action;
use Arbor\database\schema\Column;
use Arbor\database\schema\ForeignKey;
use Arbor\database\schema\Index;
use Arbor\database\schema\Operation;
use Arbor\database\schema\Table;
use InvalidArgumentException;

abstract class SchemaGrammar
{
    /** Quote driver-specific identifiers. */
    abstract protected function wrap(string $input): string;

    /** Compile a driver-specific SQL literal. */
    abstract protected function literal(mixed $value): string;

    /** Shorten an identifier when required by the database driver. */
    protected function shortenIdentifier(string $name): string
    {
        return $name;
    }

    public function __construct(
        protected bool $groupAlterStatements = true
    ) {}

    /**
     * Compile schema operations into SQL statements.
     */
    public function compile(array $operations): array
    {
        $statements = [];

        foreach ($operations as $operation) {
            array_push(
                $statements,
                ...$this->operation($operation)
            );
        }

        return $statements;
    }

    /**
     * Compile an individual schema operation.
     */
    protected function operation(Operation $operation): array
    {
        return match ($operation->type) {
            Action::CREATE => $this->create($operation),
            Action::ALTER => $this->alter($operation),
            Action::DROP => $this->drop($operation),
            Action::DROP_IF_EXISTS => $this->drop($operation, true),
            Action::TRUNCATE => $this->truncate($operation),
            Action::RENAME => $this->rename($operation),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE
    |--------------------------------------------------------------------------
    */

    /** Compile a CREATE TABLE operation. */
    protected function create(Operation $operation): array
    {
        $tableName = $operation->table;
        $table = $operation->definition;

        $definitions = $this->tableDefinitions($tableName, $table);
        $options = $this->tableOptions($table);

        $sql = "CREATE TABLE {$this->wrap($tableName)} (\n    "
            . implode(",\n    ", $definitions)
            . "\n)"
            . ($options ? ' ' . implode(' ', $options) : '')
            . ';';

        return [$sql];
    }

    /** Compile all definitions that belong inside a CREATE TABLE statement. */
    protected function tableDefinitions(
        string $tableName,
        Table $table
    ): array {
        return array_merge(
            $this->columns($table),
            $this->indexes($tableName, $table),
            $this->foreignKeys($tableName, $table)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TABLE OPTIONS
    |--------------------------------------------------------------------------
    */

    /** Compile all table options. */
    protected function tableOptions(Table $table): array
    {
        $compiled = [];

        foreach ($table->getOptions() as $option => $value) {
            $compiled[] = $this->tableOption($option, $value);
        }

        return $compiled;
    }

    /** Compile an individual table option. */
    protected function tableOption(string $option, mixed $value): string
    {
        return match ($option) {
            'engine' => 'ENGINE=' . $value,
            'charset' => 'DEFAULT CHARSET=' . $value,
            'collation' => 'COLLATE=' . $value,
            'comment' => 'COMMENT=' . $this->literal($value),

            default => throw new InvalidArgumentException(
                "Unsupported table option: {$option}"
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | COLUMNS
    |--------------------------------------------------------------------------
    */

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

    /** Compile the database-specific type for a column. */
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

    /** Compile a column default value. */
    protected function defaultValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if ($value instanceof Expression) {
            return $value->getValue();
        }

        return $this->literal($value);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | INDEXES
    |--------------------------------------------------------------------------
    */

    /** Compile all table indexes. */
    protected function indexes(string $tableName, Table $table): array
    {
        $definitions = [];

        foreach ($table->getIndexes() as $index) {
            $definitions[] = $this->index($tableName, $index);
        }

        return $definitions;
    }

    /** Compile an individual index definition. */
    protected function index(string $tableName, Index $index): string
    {
        $columns = $this->wrapColumns($index->columns);

        if ($index->type === 'primary') {
            return "PRIMARY KEY ({$columns})";
        }

        $name = $this->wrap(
            $this->resolveIndexName($tableName, $index)
        );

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
    protected function resolveIndexName(
        string $tableName,
        Index $index
    ): ?string {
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

    /*
    |--------------------------------------------------------------------------
    | FOREIGN KEYS
    |--------------------------------------------------------------------------
    */

    /** Compile all table foreign keys. */
    protected function foreignKeys(string $tableName, Table $table): array
    {
        $definitions = [];

        foreach ($table->getForeignKeys() as $foreignKey) {
            $definitions[] = $this->foreignKey($tableName, $foreignKey);
        }

        return $definitions;
    }

    /** Compile an individual foreign key definition. */
    protected function foreignKey(
        string $tableName,
        ForeignKey $foreignKey
    ): string {
        $columns = $this->wrapColumns($foreignKey->columns);
        $referencedColumns = $this->wrapColumns(
            $foreignKey->referencedColumns
        );

        $name = $this->wrap(
            $this->resolveForeignKeyName($tableName, $foreignKey)
        );

        $sql = "CONSTRAINT {$name}"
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

    /** Resolve an explicit or generated foreign key name. */
    protected function resolveForeignKeyName(
        string $tableName,
        ForeignKey $foreignKey
    ): string {
        if ($foreignKey->name !== null) {
            return $foreignKey->name;
        }

        $name = $tableName
            . '_' . implode('_', $foreignKey->columns)
            . '_foreign';

        return $this->shortenIdentifier($name);
    }

    /*
    |--------------------------------------------------------------------------
    | SHARED HELPERS
    |--------------------------------------------------------------------------
    */

    /** Wrap a list of column identifiers. */
    protected function wrapColumns(array $columns): string
    {
        return implode(', ', array_map(
            fn(string $column) => $this->wrap($column),
            $columns
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | ALTER
    |--------------------------------------------------------------------------
    */

    /** Compile an ALTER TABLE operation. */
    protected function alter(Operation $operation): array
    {
        $tableName = $operation->table;
        $table = $operation->definition;

        $clauses = $this->alterDefinitions($tableName, $table);
        $options = $this->tableOptions($table);

        $clauses = array_merge($clauses, $options);

        if (empty($clauses)) {
            return [];
        }

        $prefix = 'ALTER TABLE ' . $this->wrap($tableName);

        if ($this->groupAlterStatements) {
            return [
                $prefix . ' ' . implode(",\n    ", $clauses) . ';'
            ];
        }

        return array_map(
            fn(string $clause) => $prefix . ' ' . $clause . ';',
            $clauses
        );
    }

    /**
     * Compile all definitions and changes into ALTER TABLE clauses.
     */
    protected function alterDefinitions(
        string $tableName,
        Table $table
    ): array {
        $clauses = [];

        foreach ($this->columns($table) as $column) {
            $clauses[] = $this->addColumnClause($column);
        }

        foreach ($this->indexes($tableName, $table) as $index) {
            $clauses[] = $this->addIndexClause($index);
        }

        foreach ($this->foreignKeys($tableName, $table) as $foreignKey) {
            $clauses[] = $this->addForeignKeyClause($foreignKey);
        }

        foreach ($table->getChanges() as $change) {
            $clauses[] = $this->alterClause($change);
        }

        return $clauses;
    }

    /** Compile an ADD COLUMN clause. */
    protected function addColumnClause(string $column): string
    {
        return 'ADD COLUMN ' . $column;
    }

    /** Compile an ADD INDEX clause. */
    protected function addIndexClause(string $index): string
    {
        return 'ADD ' . $index;
    }

    /** Compile an ADD FOREIGN KEY clause. */
    protected function addForeignKeyClause(string $foreignKey): string
    {
        return 'ADD ' . $foreignKey;
    }

    /** Compile an individual alteration. */
    protected function alterClause(array $change): string
    {
        return match ($change['type']) {
            'dropColumn' => $this->dropColumnClause($change),
            'renameColumn' => $this->renameColumnClause($change),
            'modifyColumn' => $this->modifyColumnClause($change),

            'dropIndex' => $this->dropIndexClause($change),
            'dropPrimary' => $this->dropPrimaryClause($change),
            'renameIndex' => $this->renameIndexClause($change),

            'dropForeign' => $this->dropForeignClause($change),

            default => throw new InvalidArgumentException(
                "Unsupported alter operation: {$change['type']}"
            ),
        };
    }

    /** Compile a DROP COLUMN clause. */
    protected function dropColumnClause(array $change): string
    {
        return 'DROP COLUMN ' . $this->wrap($change['name']);
    }

    /** Compile a RENAME COLUMN clause. */
    protected function renameColumnClause(array $change): string
    {
        return 'RENAME COLUMN '
            . $this->wrap($change['from'])
            . ' TO '
            . $this->wrap($change['to']);
    }

    /** Compile a MODIFY COLUMN clause. */
    protected function modifyColumnClause(array $change): string
    {
        return 'MODIFY COLUMN ' . $this->column($change['column']);
    }

    /** Compile a DROP INDEX clause. */
    protected function dropIndexClause(array $change): string
    {
        return 'DROP INDEX ' . $this->wrap($change['name']);
    }

    /** Compile a DROP PRIMARY KEY clause. */
    protected function dropPrimaryClause(array $change): string
    {
        return 'DROP PRIMARY KEY';
    }

    /** Compile a RENAME INDEX clause. */
    protected function renameIndexClause(array $change): string
    {
        return 'RENAME INDEX '
            . $this->wrap($change['from'])
            . ' TO '
            . $this->wrap($change['to']);
    }

    /** Compile a DROP FOREIGN KEY clause. */
    protected function dropForeignClause(array $change): string
    {
        return 'DROP FOREIGN KEY ' . $this->wrap($change['name']);
    }

    /*
    |--------------------------------------------------------------------------
    | OTHER OPERATIONS
    |--------------------------------------------------------------------------
    */

    /** Compile a DROP TABLE operation. */
    protected function drop(
        Operation $operation,
        bool $ifExists = false
    ): array {
        $tableName = $this->wrap($operation->table);

        return [
            'DROP TABLE '
                . ($ifExists ? 'IF EXISTS ' : '')
                . $tableName
                . ';'
        ];
    }

    /** Compile a TRUNCATE TABLE operation. */
    protected function truncate(Operation $operation): array
    {
        return [
            'TRUNCATE TABLE '
                . $this->wrap($operation->table)
                . ';'
        ];
    }

    /** Compile a RENAME TABLE operation. */
    protected function rename(Operation $operation): array
    {
        return [
            'RENAME TABLE '
                . $this->wrap($operation->table)
                . ' TO '
                . $this->wrap($operation->options['renameTo'])
                . ';'
        ];
    }
}
