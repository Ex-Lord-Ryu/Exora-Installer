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

    private const LOGO = [
        '███████ ██   ██  ██████  ██████   █████ ',
        '██       ██ ██  ██    ██ ██   ██ ██   ██',
        '█████     ███   ██    ██ ██████  ███████',
        '██       ██ ██  ██    ██ ██   ██ ██   ██',
        '███████ ██   ██  ██████  ██   ██ ██   ██',
    ];

    /** Colors and symbols: only on a terminal that shows them. */
    public bool $decorated;

    /**
     * @param resource $input
     * @param resource $output
     */
    public function __construct(
        private $input = STDIN,
        private $output = STDOUT,
        public ?bool $interactive = null,
        ?bool $decorated = null,
    ) {
        $this->interactive ??= stream_isatty($input);
        $this->decorated = $decorated ?? self::supportsColor($output);
    }

    /**
     * @param resource $stream
     */
    private static function supportsColor($stream): bool
    {
        if ((string) getenv('NO_COLOR') !== '' || getenv('TERM') === 'dumb' || !stream_isatty($stream)) {
            return false;
        }

        return PHP_OS_FAMILY !== 'Windows' || (function_exists('sapi_windows_vt100_support') && sapi_windows_vt100_support($stream, true));
    }

    /**
     * @param string $style an ANSI code such as "1" (bold) or "32" (green)
     */
    public function paint(string $text, string $style): string
    {
        return $this->decorated ? "\033[{$style}m{$text}\033[0m" : $text;
    }

    public function banner(string $version): void
    {
        $this->line();

        if ($this->decorated) {
            foreach (self::LOGO as $row) {
                $this->line('  ' . $this->paint($row, '1'));
            }

            $this->line();
        }

        $this->line('  ' . $this->paint('Exora Installer ' . $version, '2'));
    }

    public function done(string $text): void
    {
        $this->line('  ' . ($this->decorated ? $this->paint('✓', '32') : 'OK') . ' ' . $text);
    }

    public function failed(string $text): void
    {
        $this->line('  ' . ($this->decorated ? $this->paint('✗', '31') : 'X') . ' ' . $text);
    }

    /**
     * One line for a step that takes a while: a moving mark while it runs,
     * then whether it worked.
     *
     * @param callable(callable(): void): bool $work is given a function to call while it waits
     */
    public function step(string $running, string $finished, callable $work): bool
    {
        $frames = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];
        $frame = 0;

        if (!$this->decorated) {
            $this->line($running . '...');
        }

        $ok = $work(function () use ($running, $frames, &$frame): void {
            if ($this->decorated) {
                fwrite($this->output, "\r  " . $this->paint($frames[$frame++ % count($frames)], '36') . ' ' . $running . '...');
            }
        });

        if ($this->decorated) {
            fwrite($this->output, "\r\033[2K");
        }

        $ok ? $this->done($finished) : $this->failed($running);

        return $ok;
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
        $this->line($this->paint('Error: ' . $text, '31'));
    }

    public function ask(string $question, string $default = ''): string
    {
        fwrite($this->output, $question . ($default !== '' ? ' ' . $this->paint("[{$default}]", '33') : '') . ': ');
        $answer = trim((string) fgets($this->input));

        return $answer === '' ? $default : $answer;
    }

    /**
     * @param array<string, string> $choices value => description
     */
    public function choose(string $question, array $choices, string $default): string
    {
        $values = array_keys($choices);

        if ($this->canUseArrows()) {
            return $this->menu($question, $choices, $default);
        }

        $this->line();
        $this->line($this->paint($question, '1;36') . ':');

        foreach (array_values($choices) as $index => $description) {
            $this->line('  ' . $this->paint((string) ($index + 1), '33') . ') ' . $description . ($values[$index] === $default ? $this->paint(' *', '33') : ''));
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

    /**
     * Arrow keys need the terminal's raw mode, which "stty" gives on Linux,
     * macOS, and WSL. Elsewhere the numbered list is used.
     */
    private function canUseArrows(): bool
    {
        return $this->decorated && $this->input === STDIN && PHP_OS_FAMILY !== 'Windows' && $this->stty('-g') !== '';
    }

    private function stty(string $arguments): string
    {
        return trim((string) shell_exec('stty ' . $arguments . ' 2>/dev/null'));
    }

    /**
     * @param array<string, string> $choices
     */
    private function menu(string $question, array $choices, string $default): string
    {
        $values = array_keys($choices);
        $labels = array_values($choices);
        $current = (int) array_search($default, $values, true);
        $saved = $this->stty('-g');
        $restore = function () use ($saved): void {
            $this->stty(escapeshellarg($saved));
            fwrite($this->output, "\033[?25h");
        };
        $draw = function () use ($labels, &$current): void {
            foreach ($labels as $index => $label) {
                $this->line("\033[2K" . ($index === $current ? $this->paint('  ❯ ' . $label, '36') : '    ' . $label));
            }
        };

        $this->line();
        $this->line($this->paint($question, '1;36') . $this->paint('  ↑ ↓ Enter', '2'));
        // Ctrl+C arrives as a key, so the terminal can be put back first.
        $this->stty('-icanon -echo -isig min 1 time 0');
        fwrite($this->output, "\033[?25l");

        try {
            $draw();

            while (true) {
                $key = (string) fread($this->input, 3);

                if ($key === "\x03") {
                    $restore();
                    $this->line();
                    exit(130);
                }

                if ($key === "\n" || $key === "\r" || $key === '' || $key === "\x04") {
                    break;
                }

                $move = match ($key) {
                    "\033[A", "\033OA", 'k' => -1,
                    "\033[B", "\033OB", 'j', "\t" => 1,
                    default => 0,
                };
                $number = (int) $key - 1;
                $current = isset($values[$number]) ? $number : ($current + $move + count($values)) % count($values);
                fwrite($this->output, "\033[" . count($values) . 'A');
                $draw();
            }
        } finally {
            $restore();
        }

        return $values[$current];
    }

    public function confirm(string $question, bool $default = false): bool
    {
        $answer = strtolower($this->ask($this->paint($question, '36') . ' (y/' . $this->say('t', 'n') . ')', $default ? 'y' : $this->say('t', 'n')));

        return in_array($answer, ['y', 'ya', 'yes'], true);
    }
}
