<?php

namespace Arbor\database\schema\grammar;

use Arbor\database\schema\Column;
use InvalidArgumentException;

class MysqlGrammar extends SchemaGrammar
{
    protected const MAX_IDENTIFIER_LENGTH = 64;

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

    /**
     * Shorten a generated identifier while preserving uniqueness.
     */
    protected function shortenIdentifier(string $name): string
    {
        $characters = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY);

        if ($characters === false) {
            throw new InvalidArgumentException(
                'Generated identifier must contain valid UTF-8.'
            );
        }

        $length = count($characters);

        if ($length <= self::MAX_IDENTIFIER_LENGTH) {
            return $name;
        }

        // Reserve 9 characters for underscore and 8 hash characters.
        $prefixLength = self::MAX_IDENTIFIER_LENGTH - 9;

        $prefix = implode('', array_slice($characters, 0, $prefixLength));

        $hash = substr(hash('sha256', $name), 0, 8);

        return $prefix . '_' . $hash;
    }

    /** Compile a MySQL literal. */
    protected function literal(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => $this->float($value),
            is_string($value) => $this->string($value),
            default => throw new InvalidArgumentException(
                'Unsupported MySQL literal value type.'
            ),
        };
    }

    /** Compile a finite floating-point literal. */
    protected function float(float $value): string
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException(
                'A SQL numeric literal must be finite.'
            );
        }

        return (string) $value;
    }

    /** Compile a quoted MySQL string literal. */
    protected function string(string $value): string
    {
        $value = str_replace(
            ['\\', "'"],
            ['\\\\', "''"],
            $value
        );

        return "'{$value}'";
    }
}
