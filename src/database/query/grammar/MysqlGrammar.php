<?php

namespace Arbor\database\query\grammar;

use Arbor\database\query\grammar\QueryGrammar;

/**
 * MySQL-specific SQL grammar implementation.
 *
 * This class extends the base Grammar class to provide MySQL-specific
 * SQL syntax handling, such as proper identifier quoting and parameter placeholders.
 */
class MysqlGrammar extends QueryGrammar
{
    /**
     * Wraps an identifier in MySQL-specific backtick quotes.
     *
     * @param string $input The identifier to wrap
     * @return string The wrapped identifier
     */
    protected static function wrap(string $identifier): string
    {
        if ($identifier === '') {
            throw new InvalidArgumentException(
                'Identifier cannot be empty.'
            );
        }

        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    /**
     * Returns the MySQL parameter placeholder character.
     *
     * @return string The parameter placeholder ('?')
     */
    protected static function placeholder(): string
    {
        return '?';
    }


    // MySQL/MariaDB-compatible workaround for offset without an explicit limit
    protected function limit(): string
    {
        $sql = [];

        if (isset($this->properties['limit'])) {
            $sql[] = 'LIMIT ' . (int) $this->properties['limit'];
        } elseif (isset($this->properties['offset'])) {
            $sql[] = 'LIMIT 18446744073709551615';
        }

        if (isset($this->properties['offset'])) {
            $sql[] = 'OFFSET ' . (int) $this->properties['offset'];
        }

        return implode(' ', $sql);
    }
}
