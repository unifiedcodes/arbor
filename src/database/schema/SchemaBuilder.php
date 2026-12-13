<?php

namespace Arbor\database\schema;

use Arbor\database\pdo\PdoDb;
use Arbor\database\schema\grammar\SchemaGrammar;
use Arbor\database\schema\Schema;
use Arbor\database\schema\Inspector;


class SchemaBuilder extends Schema
{
    protected $inspector;

    public function __construct(
        protected PdoDb $pdodb,
        protected SchemaGrammar $grammar,
    ) {
        $this->inspector = new Inspector();
    }

    public function toSql(): array
    {
        return $this->grammar->compile($this);
    }

    public function inspect(): array
    {
        return $this->inspector->inspect($this);
    }

    public function execute(): PdoDb
    {
        foreach ($this->toSql() as $sql) {
            $this->pdodb
                ->sql($sql)
                ->prepareStatement()
                ->execute();
        }

        return $this->pdodb;
    }
}
