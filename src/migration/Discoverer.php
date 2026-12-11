<?php

namespace Arbor\migration;

class Discoverer
{
    protected array $paths = [];

    public function addPath(string $path): void
    {
        if (!$this->hasPath($path)) {
            $this->paths[] = $path;
        }
    }

    public function hasPath(string $path): bool
    {
        return in_array($path, $this->paths, true);
    }

    public function getPaths(): array
    {
        return $this->paths;
    }

    public function discover(): array
    {
        $migrations = [];

        foreach ($this->paths as $path) {
            if (!is_dir($path)) {
                continue;
            }

            $files = glob(
                rtrim($path, DIRECTORY_SEPARATOR)
                    . DIRECTORY_SEPARATOR
                    . '*.php'
            );

            $migrations = array_merge($migrations, $files ?: []);
        }

        sort($migrations, SORT_STRING);

        return $migrations;
    }
}
