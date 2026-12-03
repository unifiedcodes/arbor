<?php

namespace Arbor\database\schema;

class Operation
{
    public function __construct(
        public Action $type,
        public string $table,
        public ?Table $definition = null,
        public array $options = []
    ) {}
}
