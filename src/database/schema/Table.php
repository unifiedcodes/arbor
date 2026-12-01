<?php

namespace Arbor\database\schema;

class Table
{
    protected string $name;

    protected array $columns = [];

    public function __construct(string $table)
    {
        $this->name = $table;
    }

    public function getTable(): string
    {
        return $this->name;
    }

    public function getColumns(): array
    {
        return $this->columns;
    }

    protected function addColumn(
        string $type,
        string $name,
        array $options = []
    ): Column {
        $column = new Column($name, $type, $options);

        $this->columns[] = $column;

        return $column;
    }

    public function id(string $name = 'id'): Column
    {
        return $this->addColumn('bigInteger', $name, [
            'unsigned' => true,
            'autoIncrement' => true,
            'primary' => true,
        ]);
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

    public function timestamps(): void
    {
        $this->addColumn('timestamp', 'created_at', [
            'nullable' => true,
        ]);

        $this->addColumn('timestamp', 'updated_at', [
            'nullable' => true,
        ]);
    }
}
