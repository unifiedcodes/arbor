<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\schema\grammar\SchemaGrammar;

class MysqlGrammar extends SchemaGrammar
{
    /**
     * Quote MySQL identifiers.
     */
    protected function wrap(string $identifier): string
    {
        if ($identifier === '') {
            throw new InvalidArgumentException(
                'Identifier cannot be empty.'
            );
        }

        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
