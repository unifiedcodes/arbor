<?php

namespace Arbor\migration;

use Arbor\migration\Registry;
use Arbor\migration\Runner;
use Arbor\migration\Discoverer;
use Closure;


class Migrator
{
    protected Registry $registry;
    protected Discoverer $discoverer;
    protected Runner $runner;

    public function __construct()
    {
        $this->registry = new Registry();
        $this->discoverer = new Discoverer($this->registry);
        $this->runner = new Runner();
    }

    public function registerModule(
        string $name,
        string $path,
        array $dependencies = []
    ): void {
        $this->registry->register(
            $name,
            $path,
            $dependencies
        );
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

    public function getLocation(string $module): ?string
    {
        $registered = $this->registry->get($module);

        return $registered['path'] ?? null;
    }
}
