<?php

namespace Arbor\database\schema;

use InvalidArgumentException;

class Schema
{
    public function create(string $tableName, callable $callback)
    {
        $table = new Table($tableName);
        $callback($table);
    }

    public function toSql() {}
}
