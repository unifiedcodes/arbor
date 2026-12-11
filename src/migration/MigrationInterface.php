<?php

namespace Arbor\migration;


interface MigrationInterface
{
    public function up(): array;
    public function down(): array;
}
