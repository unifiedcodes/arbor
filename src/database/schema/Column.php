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
}
