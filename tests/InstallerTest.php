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

    public function test_every_answer_is_passed_on_and_the_password_stays_off_the_command_line(): void
    {
        // Language en, kind 2, MySQL, host, port, name, user, password, strict, git.
        $this->assertSame(0, $this->run_(['new', $this->target], "2\n2\n2\n\n\n\nadmin\np @ss#\"1\ny\ny\n"), $this->text());

        $install = $this->system->runs[1];
        $this->assertSame([PHP_BINARY, 'exora', 'install', '--preset=web', '--db=mysql', '--lang=en', '--strict', '--git', '--no-vibe', '--no-ask-db'], $install[0]);
        $this->assertSame('127.0.0.1', $install[2]['DB_HOST']);
        $this->assertSame('3306', $install[2]['DB_PORT']);
        $this->assertSame('admin', $install[2]['DB_USERNAME']);
        $this->assertSame('"p @ss#\\"1"', $install[2]['DB_PASSWORD']);
        $this->assertMatchesRegularExpression('/^exora_new_[a-f0-9]+$/', $install[2]['DB_DATABASE']);
        $this->assertStringNotContainsString('@ss', implode(' ', array_merge(...array_column($this->system->runs, 0))));
    }

    public function test_options_are_not_asked_again_and_repositories_are_passed_to_composer(): void
    {
        $arguments = ['new', $this->target, '--lang=id', '--preset=api', '--db=sqlite', '--strict', '--git', '--vibe', '--create-db', '--repository=https://example.test'];
        $this->assertSame(0, $this->run_($arguments, ''), $this->text());

        $this->assertStringNotContainsString('?', $this->text());
        $this->assertContains('--repository=https://example.test', $this->system->runs[0][0]);
        $this->assertContains('--add-repository', $this->system->runs[0][0]);
        $this->assertContains('--create-db', $this->system->runs[1][0]);
        $this->assertContains('--vibe', $this->system->runs[1][0]);
    }

    public function test_no_can_be_answered_by_option(): void
    {
        $arguments = ['new', $this->target, '--lang=id', '--preset=api', '--db=sqlite', '--no-strict', '--no-git', '--no-vibe'];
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
