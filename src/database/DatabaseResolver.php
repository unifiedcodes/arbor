<?php

namespace Arbor\database;

use Arbor\database\connection\ConnectionPool;
use InvalidArgumentException;

/**
 * Resolves Database instances from registered connection names.
 */
class DatabaseResolver
{
    protected ConnectionPool $pool;

    /** @var array<string, Database> */
    protected array $instances = [];

    protected ?string $default;

    public function __construct(
        ConnectionPool $pool,
        ?string $default = null
    ) {
        $this->pool = $pool;

        if ($default !== null && !$pool->hasConnection($default)) {
            throw new InvalidArgumentException(
                "Connection [$default] is not registered."
            );
        }

        $this->default = $default;
    }

    public function getDefault(): ?string
    {
        return $this->default;
    }

    public function get(?string $name = null): Database
    {
        $name ??= $this->default;

        if ($name === null) {
            throw new InvalidArgumentException(
                'No database connection specified and no default configured.'
            );
        }

        if (!$this->pool->hasConnection($name)) {
            throw new InvalidArgumentException(
                "Connection [$name] is not registered."
            );
        }

        return $this->instances[$name] ??=
            (new Database($this->pool))->withConnection($name);
    }

    public function has(string $name): bool
    {
        return $this->pool->hasConnection($name);
    }
}
