<?php

namespace Arbor\migration;

use Arbor\migration\Migrator;
use Arbor\facade\Facade;
use Exception;


class Migrate extends Facade
{
    protected static function getAccessor(): string
    {
        return Migrator::class;
    }
}
