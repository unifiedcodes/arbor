<?php

namespace Arbor\database\schema;

use Arbor\database\pdo\PdoDb;
use Arbor\database\schema\grammar\SchemaGrammar;
use Arbor\database\schema\Schema;

class SchemaBuilder extends Schema
{
    public function __construct(
        protected PdoDb $pdodb,
        protected SchemaGrammar $grammar,
    ) {}

    public function toSql(): array
    {
        return $this->grammar->compile($this->getProperties());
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
