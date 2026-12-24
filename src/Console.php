<?php

declare(strict_types=1);

namespace Exora\Installer;

/**
 * Questions and messages on the terminal.
 */
class Console
{
    /** "id" or "en"; set by the first question. */
    public string $language = 'id';

    /**
     * @param resource $input
     * @param resource $output
     */
    public function __construct(
        private $input = STDIN,
        private $output = STDOUT,
        public ?bool $interactive = null,
    ) {
        $this->interactive ??= stream_isatty($input);
    }

    public function say(string $indonesian, string $english): string
    {
        return $this->language === 'id' ? $indonesian : $english;
    }

    public function line(string $text = ''): void
    {
        fwrite($this->output, $text . PHP_EOL);
    }

    public function error(string $text): void
    {
        $this->line('Error: ' . $text);
    }

    public function ask(string $question, string $default = ''): string
    {
        fwrite($this->output, $question . ($default !== '' ? " [{$default}]" : '') . ': ');
        $answer = trim((string) fgets($this->input));

        return $answer === '' ? $default : $answer;
    }

    /**
     * Typing is hidden where the terminal allows it (not on Windows).
     */
    public function secret(string $question): string
    {
        $hide = PHP_OS_FAMILY !== 'Windows' && $this->input === STDIN && $this->interactive;
        fwrite($this->output, $question . ': ');

        if ($hide) {
            shell_exec('stty -echo');
        }

        $answer = rtrim((string) fgets($this->input), "\r\n");

        if ($hide) {
            shell_exec('stty echo');
            $this->line();
        }

        return $answer;
    }

    /**
     * @param array<string, string> $choices value => description
     */
    public function choose(string $question, array $choices, string $default): string
    {
        $values = array_keys($choices);
        $this->line();
        $this->line($question . ':');

        foreach (array_values($choices) as $index => $description) {
            $this->line('  ' . ($index + 1) . ') ' . $description);
        }

        while (true) {
            $answer = $this->ask($this->say('Pilihan', 'Choice'), (string) (array_search($default, $values, true) + 1));

            if (isset($values[(int) $answer - 1])) {
                return $values[(int) $answer - 1];
            }

            if (in_array($answer, $values, true)) {
                return $answer;
            }

            if (feof($this->input)) {
                return $default;
            }
        }
    }

    public function confirm(string $question): bool
    {
        $answer = strtolower($this->ask($question . ' (y/' . $this->say('t', 'n') . ')', $this->say('t', 'n')));

        return in_array($answer, ['y', 'ya', 'yes'], true);
    }
}
