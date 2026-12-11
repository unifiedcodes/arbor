<?php

namespace Arbor\database;

use Arbor\database\connection\ConnectionPool;
use Arbor\database\query\grammar\QueryGrammar;
use Arbor\database\schema\grammar\SchemaGrammar;
use Arbor\database\connection\Connection;
use InvalidArgumentException;


/**
 * Resolves Database instances from registered connection names.
 */
class DBFactory
{
    /** @var array<string, Database> */
    protected array $cache = [];

    protected ?string $default;

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
        ?string $default = null,
        protected readonly bool $schemaAlterGrouping = true,
    ) {
        if ($default !== null && !$connectionPool->hasConnection($default)) {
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

    public function make(?string $name = null): Database
    {
        $name ??= $this->default;

        if ($name === null) {
            throw new InvalidArgumentException(
                'No database connection specified and no default configured.'
            );
        }

        if (!$this->connectionPool->hasConnection($name)) {
            throw new InvalidArgumentException(
                "Connection [$name] is not registered."
            );
        }

        return $this->cache[$name] ??= $this->build($name);
    }

    protected function build(string $name): Database
    {
        $connection = $this->connectionPool->acquireConnection($name);

        $driver = $connection->getDriver();

        return new Database(
            $connection,
            $this->resolveGrammar($driver, 'query'),
            $this->resolveGrammar($driver, 'schema'),
        );
    }

    protected function resolveGrammar(string $driver, string $type): SchemaGrammar|QueryGrammar
    {
        $namespace = match ($type) {
            'query' => 'Arbor\\database\\query\\grammar\\',
            'schema' => 'Arbor\\database\\schema\\grammar\\',
            default => throw new InvalidArgumentException(
                "Unknown grammar type [$type]."
            ),
        };

        $className = $namespace . studlyStr($driver) . 'Grammar';

        if (!class_exists($className)) {
            throw new \RuntimeException(
                "Grammar class [$className] not found for driver [$driver]."
            );
        }

        if ($type == 'schema') {
            return new $className($this->schemaAlterGrouping);
        }

        return new $className();
    }
}
