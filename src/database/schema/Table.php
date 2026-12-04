<?php

namespace Arbor\database\schema;

use InvalidArgumentException;

class Table
{
    protected array $columns = [];
    protected array $indexes = [];
    protected array $foreignKeys = [];
    protected array $changes = [];
    protected array $options = [];

    public function getOptions(): array
    {
        return $this->options;
    }

    public function getChanges(): array
    {
        return $this->changes;
    }

    public function getColumns(): array
    {
        return $this->columns;
    }

    public function getIndexes(): array
    {
        return $this->indexes;
    }

    public function getForeignKeys(): array
    {
        return $this->foreignKeys;
    }

    protected function addColumn(
        string $type,
        string $name,
        array $options = []
    ): Column {
        $column = new Column(
            $name,
            $type,
            $options,
            fn(string $indexType, array $columns, ?string $indexName)
            => $this->addIndex($indexType, $columns, $indexName)
        );

        $this->columns[] = $column;

        return $column;
    }

    public function id(string $name = 'id'): Column
    {
        $column = $this->addColumn('bigInteger', $name, [
            'unsigned' => true,
            'autoIncrement' => true,
        ]);

        $this->primary($name);

        return $column;
    }

    public function integer(string $name): Column
    {
        return $this->addColumn('integer', $name);
    }

    public function bigInteger(string $name): Column
    {
        return $this->addColumn('bigInteger', $name);
    }

    public function string(string $name, int $length = 255): Column
    {
        return $this->addColumn('string', $name, [
            'length' => $length,
        ]);
    }

    public function char(string $name, int $length = 1): Column
    {
        return $this->addColumn('char', $name, [
            'length' => $length,
        ]);
    }

    public function text(string $name): Column
    {
        return $this->addColumn('text', $name);
    }

    public function boolean(string $name): Column
    {
        return $this->addColumn('boolean', $name);
    }

    public function decimal(
        string $name,
        int $precision = 8,
        int $scale = 2
    ): Column {
        return $this->addColumn('decimal', $name, [
            'precision' => $precision,
            'scale' => $scale,
        ]);
    }

    public function timestamp(
        string $name,
        bool $nullable = false,
        ?int $precision = null
    ): Column {
        return $this->addColumn('timestamp', $name, [
            'nullable' => $nullable,
            'precision' => $precision,
        ]);
    }

    // index methods
    protected function addIndex(
        string $type,
        string|array $columns,
        ?string $name = null,
        ?string $algorithm = null,
        array $prefixLengths = [],
        array $orders = []
    ): static {
        $columns = (array) $columns;

        if (empty($columns)) {
            throw new InvalidArgumentException(
                'An index must contain at least one column.'
            );
        }

        foreach ($columns as $column) {
            if (!is_string($column) || $column === '') {
                throw new InvalidArgumentException(
                    'Invalid index column name.'
                );
            }
        }

        $this->indexes[] = new Index(
            $type,
            $columns,
            $name,
            $algorithm,
            $prefixLengths,
            $orders
        );

        return $this;
    }

    public function index(
        string|array $columns,
        ?string $name = null,
        ?string $algorithm = null,
        array $prefixLengths = [],
        array $orders = []
    ): static {
        return $this->addIndex(
            'index',
            $columns,
            $name,
            $algorithm,
            $prefixLengths,
            $orders
        );
    }

    public function unique(
        string|array $columns,
        ?string $name = null,
        ?string $algorithm = null,
        array $prefixLengths = [],
        array $orders = []
    ): static {
        return $this->addIndex(
            'unique',
            $columns,
            $name,
            $algorithm,
            $prefixLengths,
            $orders
        );
    }

    public function primary(
        string|array $columns,
        ?string $name = null
    ): static {
        return $this->addIndex('primary', $columns, $name);
    }

    public function fullText(
        string|array $columns,
        ?string $name = null
    ): static {
        return $this->addIndex('fullText', $columns, $name);
    }

    public function spatial(
        string|array $columns,
        ?string $name = null
    ): static {
        return $this->addIndex('spatial', $columns, $name);
    }

    public function foreign(
        string|array $columns,
        string $referencedTable,
        string|array $referencedColumns = 'id',
        ?string $name = null
    ): ForeignKey {
        $foreignKey = new ForeignKey(
            (array) $columns,
            $referencedTable,
            (array) $referencedColumns,
            $name
        );

        $this->foreignKeys[] = $foreignKey;

        return $foreignKey;
    }


    public function engine(string $engine): static
    {
        $this->options['engine'] = $engine;
        return $this;
    }

    public function charset(string $charset): static
    {
        $this->options['charset'] = $charset;
        return $this;
    }

    public function collation(string $collation): static
    {
        $this->options['collation'] = $collation;
        return $this;
    }

    public function comment(string $comment): static
    {
        $this->options['comment'] = $comment;
        return $this;
    }

    // alteration

    public function dropColumn(string|array $columns): static
    {
        foreach ((array) $columns as $column) {
            $this->changes[] = [
                'type' => 'dropColumn',
                'name' => $column,
            ];
        }

        return $this;
    }

    public function renameColumn(
        string $from,
        string $to
    ): static {
        $this->changes[] = [
            'type' => 'renameColumn',
            'from' => $from,
            'to' => $to,
        ];

        return $this;
    }

    public function modifyColumn(
        string $name,
        callable $callback
    ): static {
        $column = new Column($name, '');

        $callback($column);

        $this->changes[] = [
            'type' => 'modifyColumn',
            'column' => $column,
        ];

        return $this;
    }


    // Drop index
    public function dropIndex(string $name): static
    {
        $this->changes[] = [
            'type' => 'dropIndex',
            'name' => $name,
        ];

        return $this;
    }

    // Drop primary key
    public function dropPrimary(): static
    {
        $this->changes[] = [
            'type' => 'dropPrimary',
        ];

        return $this;
    }

    // Rename index
    public function renameIndex(
        string $from,
        string $to
    ): static {
        $this->changes[] = [
            'type' => 'renameIndex',
            'from' => $from,
            'to' => $to,
        ];

        return $this;
    }

    public function dropForeign(string $name): static
    {
        $this->changes[] = [
            'type' => 'dropForeign',
            'name' => $name,
        ];

        return $this;
    }

    public function tinyInteger(string $name): Column
    {
        return $this->addColumn('tinyInteger', $name);
    }

    public function smallInteger(string $name): Column
    {
        return $this->addColumn('smallInteger', $name);
    }

    public function mediumInteger(string $name): Column
    {
        return $this->addColumn('mediumInteger', $name);
    }

    public function float(
        string $name,
        ?int $precision = null
    ): Column {
        return $this->addColumn('float', $name, [
            'precision' => $precision,
        ]);
    }

    public function double(
        string $name,
        ?int $precision = null
    ): Column {
        return $this->addColumn('double', $name, [
            'precision' => $precision,
        ]);
    }

    public function date(string $name): Column
    {
        return $this->addColumn('date', $name);
    }

    public function time(string $name): Column
    {
        return $this->addColumn('time', $name);
    }

    public function dateTime(
        string $name,
        ?int $precision = null
    ): Column {
        return $this->addColumn('dateTime', $name, [
            'precision' => $precision,
        ]);
    }

    public function json(string $name): Column
    {
        return $this->addColumn('json', $name);
    }

    public function uuid(string $name): Column
    {
        return $this->addColumn('uuid', $name);
    }

    public function binary(
        string $name,
        int $length = 1
    ): Column {
        return $this->addColumn('binary', $name, [
            'length' => $length,
        ]);
    }

    public function varbinary(
        string $name,
        int $length = 255
    ): Column {
        return $this->addColumn('varbinary', $name, [
            'length' => $length,
        ]);
    }

    public function blob(string $name): Column
    {
        return $this->addColumn('blob', $name);
    }

    public function mediumBlob(string $name): Column
    {
        return $this->addColumn('mediumBlob', $name);
    }

    public function longBlob(string $name): Column
    {
        return $this->addColumn('longBlob', $name);
    }

    public function tinyText(string $name): Column
    {
        return $this->addColumn('tinyText', $name);
    }

    public function mediumText(string $name): Column
    {
        return $this->addColumn('mediumText', $name);
    }

    public function longText(string $name): Column
    {
        return $this->addColumn('longText', $name);
    }

    public function enum(string $name, array $values): Column
    {
        return $this->addColumn('enum', $name, [
            'values' => $values,
        ]);
    }

    public function set(string $name, array $values): Column
    {
        return $this->addColumn('set', $name, [
            'values' => $values,
        ]);
    }

    public function year(string $name): Column
    {
        return $this->addColumn('year', $name);
    }

    public function geometry(string $name): Column
    {
        return $this->addColumn('geometry', $name);
    }

    public function point(string $name): Column
    {
        return $this->addColumn('point', $name);
    }

    public function lineString(string $name): Column
    {
        return $this->addColumn('lineString', $name);
    }

    public function polygon(string $name): Column
    {
        return $this->addColumn('polygon', $name);
    }

    public function multiPoint(string $name): Column
    {
        return $this->addColumn('multiPoint', $name);
    }

    public function multiLineString(string $name): Column
    {
        return $this->addColumn('multiLineString', $name);
    }

    public function multiPolygon(string $name): Column
    {
        return $this->addColumn('multiPolygon', $name);
    }

    public function geometryCollection(string $name): Column
    {
        return $this->addColumn('geometryCollection', $name);
    }
}
