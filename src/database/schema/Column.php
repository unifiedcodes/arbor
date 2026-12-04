<?php

namespace Arbor\database\schema;

use Closure;

class Column
{
    public function __construct(
        public string $name,
        public string $type,
        public array $options = [],
        public ?Closure $indexCallback = null
    ) {}

    public function setType(
        string $type,
        array $options = []
    ): static {
        $this->type = $type;
        $this->options = array_replace(
            $this->options,
            $options
        );

        return $this;
    }

    public function nullable(bool $value = true): static
    {
        $this->options['nullable'] = $value;
        return $this;
    }

    public function default(mixed $value): static
    {
        $this->options['default'] = $value;
        return $this;
    }

    public function unsigned(bool $value = true): static
    {
        $this->options['unsigned'] = $value;
        return $this;
    }

    public function autoIncrement(bool $value = true): static
    {
        $this->options['autoIncrement'] = $value;
        return $this;
    }

    public function primary(?string $name = null): static
    {
        $this->addIndex('primary', $name);
        return $this;
    }

    public function index(?string $name = null): static
    {
        $this->addIndex('index', $name);
        return $this;
    }

    public function unique(?string $name = null): static
    {
        $this->addIndex('unique', $name);
        return $this;
    }

    /**
     * Register an index through the parent table.
     */
    protected function addIndex(string $type, ?string $name): void
    {
        if ($this->indexCallback === null) {
            throw new LogicException(
                'Column is not attached to a table.'
            );
        }

        ($this->indexCallback)(
            $type,
            [$this->name],
            $name
        );
    }

    public function spatial(?string $name = null): static
    {
        $this->addIndex('spatial', $name);
        return $this;
    }

    public function comment(string $comment): static
    {
        $this->options['comment'] = $comment;
        return $this;
    }

    public function first(): static
    {
        $this->options['position'] = 'first';
        return $this;
    }

    public function after(string $column): static
    {
        $this->options['position'] = [
            'type' => 'after',
            'column' => $column,
        ];

        return $this;
    }

    public function useCurrentOnUpdate(bool $value = true): static
    {
        $this->options['onUpdateCurrentTimestamp'] = $value;
        return $this;
    }

    public function srid(int $srid): static
    {
        $this->options['srid'] = $srid;
        return $this;
    }

    public function generatedAs(string $expression): static
    {
        $this->options['generatedAs'] = $expression;
        return $this;
    }

    public function stored(): static
    {
        $this->options['generatedStorage'] = 'STORED';
        return $this;
    }

    public function virtual(): static
    {
        $this->options['generatedStorage'] = 'VIRTUAL';
        return $this;
    }
}
