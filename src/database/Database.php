<?php

namespace Arbor\database;

use Closure;
use Arbor\database\pdo\PdoDb;
use Arbor\database\connection\Connection;
use Arbor\database\query\grammar\QueryGrammar;
use Arbor\database\query\Query;
use Arbor\database\query\QueryBuilder;
use Arbor\database\schema\grammar\SchemaGrammar;
use Arbor\database\schema\SchemaBuilder;
use Arbor\database\migration\Migrator;


class Database
{
    protected Migrator $migrator;

    public function __construct(
        protected readonly Connection $connection,
        protected readonly QueryGrammar $queryGrammar,
        protected readonly SchemaGrammar $schemaGrammar
    ) {}

    public function getPdoDb(): PdoDb
    {
        return new PdoDb($this->connection);
    }

    public function transaction(Closure $callback): mixed
    {
        return $this->getPdoDb()->transaction(
            fn(PdoDb $pdoDb) => $callback($this)
        );
    }

    public function safeTransaction(
        Closure $callback,
        mixed &$result = null,
        string &$error = ''
    ): bool {
        try {
            $result = $this->transaction($callback);
            return true;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            return false;
        }
    }

    public function raw(string $sql, array $values = []): PdoDb
    {
        $pdoDb = $this->getPdoDb();

        return $pdoDb->sql($sql)
            ->prepareStatement()
            ->bindValues($values);
    }

    // work with query
    public function query(
        string|Closure|Query|array $table,
        ?string $alias = null
    ): Query {

        return (new Query($this->queryGrammar))
            ->table($table, $alias);
    }

    // start executing immediately
    public function table(
        string|Closure|Query|array $table,
        ?string $alias = null
    ): QueryBuilder {

        return (new QueryBuilder(
            $this->getPdoDb(),
            $this->queryGrammar
        ))
            ->table($table, $alias);
    }

    public function schema(): SchemaBuilder
    {
        $schema = new SchemaBuilder(
            $this->getPdoDb(),
            $this->schemaGrammar
        );

        return $schema;
    }

    public function expr(string $value): Expression
    {
        return new Expression($value);
    }

    public function migrator(): Migrator
    {
        return $this->migrator ??= new Migrator($this);
    }
}
