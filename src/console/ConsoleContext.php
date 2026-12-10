<?php

namespace Arbor\console;

final class ConsoleContext
{
    protected array $argv;

    protected string $script;

    protected ?string $route;

    protected array $arguments;

    public function __construct(array $argv)
    {
        $this->argv = $argv;

        // Executed script
        $this->script = $argv[0] ?? '';

        // Command / route name
        $this->route = $argv[1] ?? null;

        // Arguments passed to the command
        $this->arguments = array_slice($argv, 2);
    }

    /**
     * Create context from CLI arguments.
     */
    public static function from(array $argv): self
    {
        return new self($argv);
    }

    public function argv(): array
    {
        return $this->argv;
    }

    public function script(): string
    {
        return $this->script;
    }

    public function route(): ?string
    {
        return $this->route;
    }

    public function arguments(): array
    {
        return $this->arguments;
    }

    public function argument(int $index, mixed $default = null): mixed
    {
        return $this->arguments[$index] ?? $default;
    }
}
