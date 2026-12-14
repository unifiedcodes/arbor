<?php

namespace Arbor\migration;

interface MigrationInterface
{
    public function up(): void;
    public function down(): void;
}
