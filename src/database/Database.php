<?php

namespace Arbor\database;


use Closure;
use Arbor\database\pdo\PdoDb;
use Arbor\database\query\Builder;
use Arbor\database\QueryBuilder;
use Arbor\database\connection\Connection;
use Arbor\database\query\grammar\QueryGrammar;
use Arbor\database\schema\grammar\SchemaGrammar;
use Arbor\database\schema\Schema;


class Database
{
    public function __construct(
        protected readonly Connection $connection,
        protected readonly QueryGrammar $queryGrammar,
        protected readonly SchemaGrammar $schemaGrammar
    ) {}

    public function getPdoDb(): PdoDb
    {
        return new PdoDb($this->connection);
    }

    public function raw(string $sql, array $values = []): PdoDb
    {
        $pdoDb = $this->getPdoDb();

        return $pdoDb->sql($sql)
            ->prepareStatement()
            ->bindValues($values);
    }

    public function builder(
        string|Closure|Builder|array $table,
        ?string $alias = null
    ): Builder {

        return (new Builder($this->queryGrammar))
            ->table($table, $alias);
    }

    public function table(
        string|Closure|Builder|array $table,
        ?string $alias = null
    ): QueryBuilder {

        return (new QueryBuilder(
            $this->getPdoDb(),
            $this->queryGrammar
        ))
            ->table($table, $alias);
    }

    public function schema(?string $action = null): Schema
    {
        return new Schema($action);
    }
}
