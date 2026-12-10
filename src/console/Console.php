<?php

namespace Arbor\console;

class Console
{
    // --------------------------------
    // Input
    // --------------------------------

    public function readLine(string $prompt = ''): string
    {
        if ($prompt !== '') {
            $this->write($prompt);
        }

        $input = fgets(STDIN);

        return $input === false ? '' : trim($input);
    }

    public function ask(
        string $question,
        ?string $default = null
    ): string {
        $prompt = $question;

        if ($default !== null) {
            $prompt .= " [{$default}]";
        }

        $answer = $this->readLine($prompt . ': ');

        return $answer !== '' ? $answer : ($default ?? '');
    }

    public function confirm(
        string $question,
        bool $default = false
    ): bool {
        $hint = $default ? '[Y/n]' : '[y/N]';

        $answer = strtolower(
            $this->readLine("{$question} {$hint}: ")
        );

        if ($answer === '') {
            return $default;
        }

        return in_array($answer, ['y', 'yes'], true);
    }

    // --------------------------------
    // Output
    // --------------------------------

    public function write(string $message): void
    {
        fwrite(STDOUT, $message);
    }

    public function line(string $message = ''): void
    {
        $this->write($message . PHP_EOL);
    }

    public function error(string $message): void
    {
        fwrite(STDERR, $message . PHP_EOL);
    }

    public function newLine(int $count = 1): void
    {
        $this->write(str_repeat(PHP_EOL, max(0, $count)));
    }
}
