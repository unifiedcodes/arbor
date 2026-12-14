<?php

namespace Arbor\migration;

use RuntimeException;
use Arbor\migration\Registry;


class Discoverer
{
    public function __construct(
        protected Registry $registry
    ) {}

    public function discover(): array
    {
        $migrations = [];

        foreach ($this->registry->ordered() as $module) {

            $path = $this->registry->get($module)['path'];

            if (!is_dir($path)) {
                continue;
            }

            $files = glob(
                rtrim($path, DIRECTORY_SEPARATOR)
                    . DIRECTORY_SEPARATOR
                    . '*.php'
            );

            if (!$files) {
                continue;
            }

            sort($files, SORT_STRING);

            foreach ($files as $file) {
                $migrations[] = [
                    'module' => $module,
                    'file' => $file,
                ];
            }
        }

        return $migrations;
    }
}
