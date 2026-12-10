<?php

namespace Arbor\console;

use Arbor\facade\Facade;

class Cli extends Facade
{
    protected static function getAccessor(): string
    {
        return Console::class;
    }
}
