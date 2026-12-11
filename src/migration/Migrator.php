<?php

namespace Arbor\migration;

use Arbor\migration\Discoverer;
use Arbor\migration\Runner;
use Closure;

class Migrator
{
    protected Discoverer $discoverer;
    protected Runner $runner;

    public function __construct()
    {
        $this->discoverer = new Discoverer();
        $this->runner = new Runner();
    }

    public function registerDir(string $path): void
    {
        $this->discoverer->addPath($path);
    }

    public function migrate(): void
    {
        $migrations = $this->discoverer->discover();
        $this->runner->run($migrations);
    }

    public function rollback(): void
    {
        $migrations = $this->discoverer->discover();
        $this->runner->rollback(array_reverse($migrations));
    }
}
