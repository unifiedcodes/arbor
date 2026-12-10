<?php

namespace Arbor\console;

class ConsoleInput
{
    /**
     * Read a line from the terminal.
     */
    public function readLine(string $prompt = ''): string
    {
        if ($prompt !== '') {
            echo $prompt;
        }

        $input = fgets(STDIN);

        return $input === false ? '' : trim($input);
    }

    /**
     * Ask the user a question.
     */
    public function ask(
        string $question,
        ?string $default = null
    ): string {
        $prompt = $question;

        if ($default !== null) {
            $prompt .= " [{$default}]";
        }

        $prompt .= ': ';

        $answer = $this->readLine($prompt);

        return $answer !== '' ? $answer : ($default ?? '');
    }

    /**
     * Ask for confirmation.
     */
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
}
