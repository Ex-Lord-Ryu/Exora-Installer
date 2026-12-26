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

    private ?int $width = null;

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

    /**
     * Columns of the terminal, or 80 when the output goes elsewhere.
     */
    public function width(): int
    {
        if ($this->width === null) {
            $columns = (int) getenv('COLUMNS');

            if ($columns === 0 && stream_isatty($this->output)) {
                if (PHP_OS_FAMILY === 'Windows') {
                    // "mode con" lists lines, then columns, whatever the language.
                    preg_match_all('/:\s*(\d+)/', (string) shell_exec('mode con 2>nul'), $numbers);
                    $columns = (int) ($numbers[1][1] ?? 0);
                } else {
                    $columns = (int) substr((string) strrchr(trim((string) shell_exec('stty size 2>/dev/null')), ' '), 1);
                }
            }

            $this->width = max(40, min($columns ?: 80, 200));
        }

        return $this->width;
    }

    /**
     * A finished step: its name, a row of dots, the time it took, and a mark.
     */
    public function done(string $text, ?float $seconds = null): void
    {
        $this->task($text, $seconds, $this->say('SELESAI', 'DONE'), '32;1');
    }

    public function failed(string $text, ?float $seconds = null): void
    {
        $this->task($text, $seconds, $this->say('GAGAL', 'FAILED'), '31;1');
    }

    private function task(string $label, ?float $seconds, string $status, string $style): void
    {
        $time = match (true) {
            $seconds === null => '',
            $seconds < 1 => round($seconds * 1000) . 'ms ',
            default => number_format($seconds, 1) . 's ',
        };
        // Two columns of margin on each side, and a space around the dots.
        $dots = str_repeat('.', max(3, $this->width() - 6 - (int) preg_match_all('/./u', $label . $time . $status)));

        $this->line('  ' . $label . ' ' . $this->paint($dots, '2') . ' ' . $this->paint($time, '2') . $this->paint($status, $style));
    }

    /**
     * One line for a step that takes a while: a moving mark while it runs,
     * then whether it worked.
     *
     * @param callable(callable(): void): bool $work is given a function to call while it waits
     */
    public function step(string $running, callable $work): bool
    {
        $frames = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];
        $frame = 0;
        $started = microtime(true);

        $ok = $work(function () use ($running, $frames, &$frame): void {
            if ($this->decorated) {
                fwrite($this->output, "\r  " . $this->paint($frames[$frame++ % count($frames)], '36') . ' ' . $running . '...');
            }
        });

        if ($this->decorated) {
            fwrite($this->output, "\r\033[2K");
        }

        $seconds = microtime(true) - $started;
        $ok ? $this->done($running, $seconds) : $this->failed($running, $seconds);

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

        $picked = match ($this->arrowKeys()) {
            'stty' => $this->menu($question, $choices, $default),
            'powershell' => $this->windowsMenu($question, $choices, $default),
            default => null,
        };

        if ($picked !== null) {
            return $picked;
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
     * How keys can be read one at a time: "stty" on Linux, macOS, and WSL, a
     * PowerShell helper on Windows, or not at all (the numbered list).
     */
    protected function arrowKeys(): ?string
    {
        if (!$this->decorated || $this->input !== STDIN) {
            return null;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            return 'powershell';
        }

        return $this->stty('-g') !== '' ? 'stty' : null;
    }

    /**
     * PHP cannot read single keys on Windows, so PowerShell draws the list and
     * answers with the number chosen. Null when it cannot, e.g. no console.
     *
     * @param array<string, string> $choices
     */
    private function windowsMenu(string $question, array $choices, string $default): ?string
    {
        $values = array_keys($choices);
        $script = <<<'PS'
            $ProgressPreference = 'SilentlyContinue'
            try {
                # Windows PowerShell gives a JSON array as one object; storing it first
                # makes @() list its elements.
                $json = ConvertFrom-Json ([Text.Encoding]::UTF8.GetString([Convert]::FromBase64String('%items%')))
                $items = @($json)
                [Console]::TreatControlCAsInput = $true
                $i = %current%
                $e = [char]27
                while ($true) {
                    for ($n = 0; $n -lt $items.Count; $n++) {
                        if ($n -eq $i) { [Console]::Error.WriteLine("$e[2K$e[36m  > $($items[$n])$e[0m") }
                        else { [Console]::Error.WriteLine("$e[2K    $($items[$n])") }
                    }
                    $key = [Console]::ReadKey($true)
                    if ($key.Key -eq 'C' -and ($key.Modifiers -band [ConsoleModifiers]::Control)) { exit 130 }
                    if ($key.Key -eq 'Enter') { break }
                    if ($key.Key -eq 'UpArrow') { $i = ($i + $items.Count - 1) % $items.Count }
                    if ($key.Key -eq 'DownArrow' -or $key.Key -eq 'Tab') { $i = ($i + 1) % $items.Count }
                    if ([char]::IsDigit($key.KeyChar)) {
                        $number = [int][string]$key.KeyChar
                        if ($number -ge 1 -and $number -le $items.Count) { $i = $number - 1 }
                    }
                    [Console]::Error.Write("$e[$($items.Count)A")
                }
                [Console]::Out.Write($i)
            } catch {
                exit 1
            } finally {
                # The setting belongs to the console and outlives this script.
                # Left on, Enter no longer ends a line, so the next question hangs.
                try { [Console]::TreatControlCAsInput = $false } catch {}
            }
            PS;
        $script = strtr($script, [
            '%items%' => base64_encode((string) json_encode(array_values($choices))),
            '%current%' => (string) (int) array_search($default, $values, true),
        ]);

        $this->line();
        $this->line($this->paint($question, '1;36') . $this->paint('  ↑ ↓ Enter', '2'));
        [$code, $answer] = $this->powershell($script);

        if ($code === 130) {
            exit(130);
        }

        return $code === 0 && ctype_digit($answer) ? $values[(int) $answer] ?? null : null;
    }

    /**
     * The script reads the keyboard and draws on this terminal; only its
     * answer comes back.
     *
     * @return array{int, string} exit code and answer
     */
    protected function powershell(string $script): array
    {
        // The script is plain ASCII, so UTF-16LE is each byte followed by zero.
        $encoded = base64_encode(implode("\0", str_split($script)) . "\0");
        $process = @proc_open(
            ['powershell', '-NoLogo', '-NoProfile', '-OutputFormat', 'Text', '-EncodedCommand', $encoded],
            [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
        );

        if (!is_resource($process)) {
            return [1, ''];
        }

        $answer = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);

        return [proc_close($process), $answer];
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
