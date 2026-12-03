<?php

namespace Arbor\database\schema;

class ForeignKey
{
    protected const ACTIONS = [
        'CASCADE',
        'RESTRICT',
        'SET NULL',
        'SET DEFAULT',
        'NO ACTION',
    ];

    public function __construct(
        public array $columns,
        public string $referencedTable,
        public array $referencedColumns,
        public ?string $name = null,
        public ?string $onDelete = null,
        public ?string $onUpdate = null,
    ) {}

    public function onDelete(string $action): static
    {
        $this->onDelete = $this->validateAction($action);

        return $this;
    }

    public function onUpdate(string $action): static
    {
        $this->onUpdate = $this->validateAction($action);

        return $this;
    }

    protected function validateAction(string $action): string
    {
        $action = strtoupper(trim($action));

        if (!in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException(
                "Invalid foreign key action [{$action}]."
            );
        }

        return $action;
    }
}
