<?php

namespace Arbor\database\schema;

class Column
{
    public string $name;
    public string $type;
    public array $options = [];

    public function __construct(string $name, string $type, array $options = [])
    {
        $this->name = $name;
        $this->type = $type;
        $this->options = $options;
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

    public function primary(bool $value = true): static
    {
        $this->options['primary'] = $value;
        return $this;
    }
}
