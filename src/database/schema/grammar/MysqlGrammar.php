<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\schema\Column;
use InvalidArgumentException;

class MysqlGrammar extends SchemaGrammar
{
    /** Quote MySQL identifiers. */
    protected function wrap(string $identifier): string
    {
        if ($identifier === '') {
            throw new InvalidArgumentException(
                'Identifier cannot be empty.'
            );
        }

        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    /** Compile a MySQL literal. */
    protected function compileLiteral(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => $this->compileFloat($value),
            is_string($value) => $this->compileString($value),
            default => throw new InvalidArgumentException(
                'Unsupported MySQL literal value type.'
            ),
        };
    }

    /** Compile a finite floating-point literal. */
    protected function compileFloat(float $value): string
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException(
                'A SQL numeric literal must be finite.'
            );
        }

        return (string) $value;
    }

    /** Compile a quoted MySQL string literal. */
    protected function compileString(string $value): string
    {
        $value = str_replace(
            ['\\', "'"],
            ['\\\\', "''"],
            $value
        );

        return "'{$value}'";
    }
}
