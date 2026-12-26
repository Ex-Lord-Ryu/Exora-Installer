<?php

declare(strict_types=1);

namespace Exora\Installer\Tests;

use Exora\Installer\Console;
use Exora\Installer\Installer;
use Exora\Installer\System;
use PHPUnit\Framework\TestCase;

class InstallerTest extends TestCase
{
    private FakeSystem $system;

    /** @var resource */
    private $output;

    private string $target;

    protected function setUp(): void
    {
        $this->system = new FakeSystem();
        $this->target = sys_get_temp_dir() . '/exora-new-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->target)) {
            array_map('unlink', glob($this->target . '/*') ?: []);
            rmdir($this->target);
        }
    }

    public function test_without_questions_the_defaults_are_used(): void
    {
        $this->assertSame(0, $this->run_(['new', $this->target, '-n']), $this->text());

        [$create, $install] = $this->system->runs;
        $this->assertSame(['composer', 'create-project', 'exora/app', $this->target, '--no-scripts', '--no-interaction'], $create[0]);
        $this->assertSame([PHP_BINARY, 'exora', 'install', '--preset=auth', '--db=sqlite', '--no-strict', '--no-git', '--no-vibe', '--no-interaction'], $install[0]);
        $this->assertSame($this->target, $install[1]);
    }

    public function test_every_answer_is_passed_on_and_nothing_is_asked_about_the_server(): void
    {
        // Language en, kind 2, MySQL, strict, git, assistants, migrate.
        $this->assertSame(0, $this->run_(['new', $this->target], "2\n2\n2\ny\ny\nn\nn\n"), $this->text());

        $install = $this->system->runs[1];
        $this->assertSame([PHP_BINARY, 'exora', 'install', '--preset=web', '--db=mysql', '--lang=en', '--strict', '--git', '--no-vibe', '--no-migrate'], $install[0]);
        $this->assertStringNotContainsString('DB_HOST', $this->text());
        $this->assertStringNotContainsString('DB_PASSWORD', $this->text());
    }

    public function test_the_migrations_run_unless_told_otherwise(): void
    {
        // Every answer the default.
        $this->assertSame(0, $this->run_(['new', $this->target], ''), $this->text());

        $this->assertContains('--migrate', $this->system->runs[1][0]);
    }

    public function test_server_settings_can_be_given_as_options(): void
    {
        $arguments = ['new', $this->target, '-n', '--db=mysql', '--db-host=db.test', '--db-name=shop', '--db-user=app'];
        $this->assertSame(0, $this->run_($arguments), $this->text());

        foreach (['--db-host=db.test', '--db-name=shop', '--db-user=app'] as $expected) {
            $this->assertContains($expected, $this->system->runs[1][0]);
        }
    }

    public function test_options_are_not_asked_again_and_repositories_are_passed_to_composer(): void
    {
        $arguments = ['new', $this->target, '--lang=id', '--preset=api', '--db=sqlite', '--strict', '--git', '--vibe', '--create-db', '--migrate', '--repository=https://example.test'];
        $this->assertSame(0, $this->run_($arguments, ''), $this->text());

        $this->assertStringNotContainsString('?', $this->text());
        $this->assertContains('--repository=https://example.test', $this->system->runs[0][0]);
        $this->assertContains('--add-repository', $this->system->runs[0][0]);
        $this->assertContains('--create-db', $this->system->runs[1][0]);
        $this->assertContains('--vibe', $this->system->runs[1][0]);
    }

    public function test_no_can_be_answered_by_option(): void
    {
        $arguments = ['new', $this->target, '--lang=id', '--preset=api', '--db=sqlite', '--no-strict', '--no-git', '--no-vibe', '--no-migrate'];
        $this->assertSame(0, $this->run_($arguments, ''), $this->text());

        $this->assertStringNotContainsString('?', $this->text());
        $this->assertContains('--no-strict', $this->system->runs[1][0]);
        $this->assertContains('--no-git', $this->system->runs[1][0]);
        $this->assertContains('--no-vibe', $this->system->runs[1][0]);
    }

    public function test_nothing_is_downloaded_when_something_is_wrong(): void
    {
        mkdir($this->target);
        file_put_contents($this->target . '/a', 'x');

        foreach ([['new', $this->target, '-n'], ['new', '-n'], ['new', 'a b', '-n'], ['new', '..', '-n'], ['new', 'x', '--preset=big'], ['new', 'x', '--wat'], ['old']] as $arguments) {
            $this->assertSame(1, $this->run_($arguments), implode(' ', $arguments));
        }

        $this->system->version = '8.2.0';
        $this->system->missing = ['pdo_pgsql'];
        $this->system->composer = null;
        $this->assertSame(1, $this->run_(['new', $this->target . '-2', '--db=pgsql', '-n']));
        $this->assertStringContainsString('8.2.0', $this->text());
        $this->assertStringContainsString('pdo_pgsql', $this->text());
        $this->assertStringContainsString('getcomposer.org', $this->text());
        $this->assertSame([], $this->system->runs);
    }

    public function test_a_failed_setup_says_how_to_go_on(): void
    {
        $this->system->codes = [0, 1];

        $this->assertSame(1, $this->run_(['new', $this->target, '-n']));
        $this->assertStringContainsString('php exora install', $this->text());
    }

    public function test_a_failed_download_stops_there(): void
    {
        $this->system->codes = [1];

        $this->assertSame(1, $this->run_(['new', $this->target, '-n']));
        $this->assertCount(1, $this->system->runs);
    }

    public function test_composer_is_quiet_unless_it_fails_or_verbose_is_asked(): void
    {
        $this->system->said = 'composer-noise';
        $this->assertSame(0, $this->run_(['new', $this->target, '-n']));
        $this->assertStringNotContainsString('composer-noise', $this->text());
        $this->assertSame(1, $this->system->captured);

        $this->system->codes = [1];
        $this->assertSame(1, $this->run_(['new', $this->target . '-2', '-n']));
        $this->assertStringContainsString('composer-noise', $this->text());

        $this->system->captured = 0;
        $this->assertSame(0, $this->run_(['new', $this->target . '-3', '-n', '-v']));
        unlink($this->target . '-3/exora');
        rmdir($this->target . '-3');
        $this->assertSame(0, $this->system->captured);
    }

    public function test_the_summary_names_the_folder_database_and_address(): void
    {
        $this->assertSame(0, $this->run_(['new', $this->target, '-n']), $this->text());

        foreach ([$this->target, 'http://127.0.0.1:8000', 'php exora serve', ' SELESAI'] as $expected) {
            $this->assertStringContainsString($expected, $this->text());
        }

        // Not a terminal: no color codes.
        $this->assertStringNotContainsString("\033", $this->text());
    }

    public function test_the_windows_menu_answers_with_the_chosen_number(): void
    {
        $choices = ['sqlite' => 'SQLite', 'mysql' => 'MySQL', 'pgsql' => 'PostgreSQL'];

        $this->assertSame('mysql', $this->menuThatAnswers([0, '1'])->choose('Database', $choices, 'sqlite'));
        // No console to read from: the numbered list takes over.
        $this->assertSame('pgsql', $this->menuThatAnswers([1, ''], "3\n")->choose('Database', $choices, 'sqlite'));
        $this->assertSame('sqlite', $this->menuThatAnswers([0, '9'], "\n")->choose('Database', $choices, 'sqlite'));
    }

    /**
     * The real script in the real PowerShell, with the key presses scripted.
     */
    public function test_the_powershell_script_moves_through_the_choices(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('PowerShell is used on Windows only.');
        }

        $choices = ['sqlite' => 'SQLite', 'mysql' => "My'SQL", 'pgsql' => 'PostgreSQL'];

        foreach ([
            'mysql' => ['DownArrow', 'Enter'],
            'pgsql' => ['UpArrow', 'Enter'],
            'sqlite' => ['DownArrow', 'UpArrow', 'LeftArrow', 'Enter'],
        ] as $expected => $keys) {
            $console = $this->menuPressing($keys);
            $this->assertSame($expected, $console->choose('Database', $choices, 'sqlite'), implode(' ', $keys));
            $this->assertStringContainsString("> PostgreSQL", $expected === 'pgsql' ? $console->screen : '> PostgreSQL');
            // One line per choice, not all of them on one.
            $this->assertStringNotContainsString("SQLite My'SQL", $console->screen);
        }

        $this->assertSame('pgsql', $this->menuPressing(['D3', 'Enter'])->choose('Database', $choices, 'sqlite'));
    }

    /**
     * @param list<string> $keys names of [ConsoleKey] values
     */
    private function menuPressing(array $keys): Console
    {
        $input = fopen('php://memory', 'r+b');
        $output = fopen('php://memory', 'r+b');
        $this->assertNotFalse($input);
        $this->assertNotFalse($output);

        return new class ($keys, $input, $output) extends Console {
            public string $screen = '';

            /**
             * @param list<string> $keys
             * @param resource     $input
             * @param resource     $output
             */
            public function __construct(private readonly array $keys, $input, $output)
            {
                parent::__construct($input, $output, true, false);
            }

            protected function arrowKeys(): ?string
            {
                return 'powershell';
            }

            protected function powershell(string $script): array
            {
                $presses = implode(', ', array_map(static function (string $key): string {
                    $char = preg_match('/^D([0-9])$/', $key, $digit) === 1 ? "[char]'{$digit[1]}'" : '[char]0';

                    return "[ConsoleKeyInfo]::new({$char}, [ConsoleKey]::{$key}, \$false, \$false, \$false)";
                }, $this->keys));
                // The console must be left as it was found.
                TestCase::assertStringContainsString('[Console]::TreatControlCAsInput = $false', $script);
                $script = strtr($script, [
                    '[Console]::TreatControlCAsInput = $false' => '',
                    '[Console]::TreatControlCAsInput = $true' => "\$queue = [Collections.Queue]::new(@({$presses}))",
                    '[Console]::ReadKey($true)' => '$queue.Dequeue()',
                ]);
                $encoded = base64_encode(implode("\0", str_split($script)) . "\0");
                $process = proc_open(
                    ['powershell', '-NoLogo', '-NoProfile', '-OutputFormat', 'Text', '-EncodedCommand', $encoded],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                );
                TestCase::assertIsResource($process);
                $answer = trim((string) stream_get_contents($pipes[1]));
                $this->screen = (string) stream_get_contents($pipes[2]);

                return [proc_close($process), $answer];
            }
        };
    }

    /**
     * @param array{int, string} $answer
     */
    private function menuThatAnswers(array $answer, string $typed = ''): Console
    {
        $input = fopen('php://memory', 'r+b');
        $output = fopen('php://memory', 'r+b');
        $this->assertNotFalse($input);
        $this->assertNotFalse($output);
        fwrite($input, $typed);
        rewind($input);

        return new class ($answer, $input, $output) extends Console {
            /**
             * @param array{int, string} $answer
             * @param resource           $input
             * @param resource           $output
             */
            public function __construct(private readonly array $answer, $input, $output)
            {
                parent::__construct($input, $output, true, false);
            }

            protected function arrowKeys(): ?string
            {
                return 'powershell';
            }

            protected function powershell(string $script): array
            {
                return $this->answer;
            }
        };
    }

    /**
     * @param list<string> $arguments
     * @param ?string      $answers   null: not a terminal
     */
    private function run_(array $arguments, ?string $answers = null): int
    {
        $input = fopen('php://memory', 'r+b');
        $output = fopen('php://memory', 'r+b');
        $this->assertNotFalse($input);
        $this->assertNotFalse($output);
        fwrite($input, (string) $answers);
        rewind($input);
        $this->output = $output;

        return (new Installer(new Console($input, $output, $answers !== null), $this->system))->run($arguments);
    }

    private function text(): string
    {
        rewind($this->output);

        return (string) stream_get_contents($this->output);
    }
}

class FakeSystem extends System
{
    /** @var list<array{list<string>, string, array<string, string>}> */
    public array $runs = [];

    /** @var list<int> */
    public array $codes = [];

    public string $version = '8.3.0';

    /** @var list<string> */
    public array $missing = [];

    /** @var list<string>|null */
    public ?array $composer = ['composer'];

    public string $said = '';

    public int $captured = 0;

    public function capture(array $command, string $directory, callable $tick): array
    {
        $this->captured++;

        return [$this->run($command, $directory), $this->said];
    }

    public function phpVersion(): string
    {
        return $this->version;
    }

    public function hasExtension(string $name): bool
    {
        return !in_array($name, $this->missing, true);
    }

    public function composer(): ?array
    {
        return $this->composer;
    }

    public function run(array $command, string $directory, array $environment = []): int
    {
        $this->runs[] = [$command, $directory, $environment];
        $code = array_shift($this->codes) ?? 0;

        // What "create-project" leaves behind.
        if ($code === 0 && ($command[1] ?? '') === 'create-project') {
            if (!is_dir($command[3])) {
                mkdir($command[3]);
            }

            file_put_contents($command[3] . '/exora', '');
        }

        return $code;
    }
}
