<?php

namespace Arbor\migration;

use RuntimeException;

class Registry
{
    protected array $modules = [];

    public function register(
        string $name,
        string $path,
        array $dependencies = []
    ): void {

        if (isset($this->modules[$name])) {
            throw new RuntimeException(
                "Module already registered: {$name}"
            );
        }

        $this->modules[$name] = [
            'path' => $path,
            'dependencies' => array_values(
                array_unique($dependencies)
            )
        ];
    }

    public function get(string $name): ?array
    {
        return $this->modules[$name] ?? null;
    }

    public function all(): array
    {
        return $this->modules;
    }

    public function ordered(): array
    {
        // Topological sorting implementation.
        // Same dependency resolver we discussed earlier.

        $sorted = [];
        $visited = [];
        $visiting = [];

        $visit = function (string $name) use (
            &$visit,
            &$sorted,
            &$visited,
            &$visiting
        ): void {

            if (isset($visited[$name])) {
                return;
            }

            if (isset($visiting[$name])) {
                throw new RuntimeException(
                    "Circular dependency detected: {$name}"
                );
            }

            if (!isset($this->modules[$name])) {
                throw new RuntimeException(
                    "Unknown module dependency: {$name}"
                );
            }

            $visiting[$name] = true;

            foreach ($this->modules[$name]['dependencies'] as $dependency) {
                $visit($dependency);
            }

            unset($visiting[$name]);

            $visited[$name] = true;
            $sorted[] = $name;
        };

        foreach (array_keys($this->modules) as $name) {
            $visit($name);
        }

        return $sorted;
    }
}
