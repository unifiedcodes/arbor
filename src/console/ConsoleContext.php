<?php

namespace Arbor\console;

final class ConsoleContext
{
    protected array $argv;
    protected string $script;
    protected ?string $route;

    protected array $arguments = [];
    protected array $options = [];
    protected array $flags = [];

    public function __construct(array $argv)
    {
        $this->argv = $argv;
        $this->script = $argv[0] ?? '';
        $this->route = $argv[1] ?? null;

        $this->parseArguments(array_slice($argv, 2));
    }

    public static function from(array $argv): self
    {
        return new self($argv);
    }

    protected function parseArguments(array $tokens): void
    {
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            // Long options: --database=value
            if (str_starts_with($token, '--')) {
                $option = substr($token, 2);

                if (str_contains($option, '=')) {
                    [$name, $value] = explode('=', $option, 2);
                    $this->options[$name] = $value;
                    continue;
                }

                // Long option: --database value
                if (
                    isset($tokens[$i + 1]) &&
                    !str_starts_with($tokens[$i + 1], '-')
                ) {
                    $this->options[$option] = $tokens[++$i];
                } else {
                    $this->flags[$option] = true;
                }

                continue;
            }

            // Short options: -f or -vf
            if (
                str_starts_with($token, '-') &&
                $token !== '-'
            ) {
                $shortFlags = substr($token, 1);

                foreach (str_split($shortFlags) as $flag) {
                    $this->flags[$flag] = true;
                }

                continue;
            }

            // Slash options: /f or /vf
            if (preg_match('/^\/[a-zA-Z]+$/', $token)) {
                $shortFlags = substr($token, 1);

                foreach (str_split($shortFlags) as $flag) {
                    $this->flags[$flag] = true;
                }

                continue;
            }

            // Positional argument
            $this->arguments[] = $token;
        }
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

    public function hasArgument(mixed $value): bool
    {
        return in_array($value, $this->arguments, true);
    }

    public function options(): array
    {
        return $this->options + $this->flags;
    }

    public function option(string $name, mixed $default = null): mixed
    {
        return $this->options[$name]
            ?? $this->flags[$name]
            ?? $default;
    }

    public function hasOption(string $name): bool
    {
        return array_key_exists($name, $this->options)
            || array_key_exists($name, $this->flags);
    }

    public function hasFlag(string $name): bool
    {
        return isset($this->flags[$name]);
    }

    public function isForced(): bool
    {
        return $this->hasOption('force')
            || $this->hasFlag('f');
    }
}
