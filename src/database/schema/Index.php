<?php

namespace Arbor\database\schema;

class Index
{
    public function __construct(
        public string $type,
        public array $columns,
        public ?string $name = null,
        public ?string $algorithm = null,
        public array $prefixLengths = [],
        public array $orders = []
    ) {}
}
