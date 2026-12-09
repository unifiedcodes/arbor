<?php

namespace Arbor\database\migration;

interface MigrationInterface
{
    public function up(MigrationContext $context): void;
    public function down(MigrationContext $context): void;
}
