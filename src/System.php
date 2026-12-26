<?php

declare(strict_types=1);

namespace Exora\Installer;

/**
 * What the installer needs from the computer: PHP, Composer, and processes.
 */
class System
{
    public function phpVersion(): string
    {
        return PHP_VERSION;
    }

    public function hasExtension(string $name): bool
    {
        return extension_loaded($name);
    }

    /**
     * The command that starts Composer, or null when it cannot be found.
     *
     * @return list<string>|null
     */
    public function composer(): ?array
    {
        $given = getenv('COMPOSER_BINARY');

        if (is_string($given) && is_file($given)) {
            return [PHP_BINARY, $given];
        }

        foreach (explode(PATH_SEPARATOR, (string) (getenv('PATH') ?: getenv('Path'))) as $directory) {
            $directory = rtrim($directory, '/\\');

            if ($directory === '') {
                continue;
            }

            // The .phar beside composer.bat is run with PHP, not through cmd.
            foreach (['composer.phar', 'composer'] as $name) {
                $file = $directory . DIRECTORY_SEPARATOR . $name;

                if (!is_file($file)) {
                    continue;
                }

                $head = (string) file_get_contents($file, false, null, 0, 100);

                if (str_contains($head, '<?php') || str_starts_with($head, '#!/usr/bin/env php')) {
                    return [PHP_BINARY, $file];
                }

                if (PHP_OS_FAMILY !== 'Windows') {
                    return [$file];
                }
            }
        }

        return null;
    }

    /**
     * Run a program without showing it, keeping what it writes.
     *
     * @param list<string>     $command
     * @param callable(): void $tick    called while the program runs
     *
     * @return array{int, string} exit code and output
     */
    public function capture(array $command, string $directory, callable $tick): array
    {
        // A file rather than a pipe: pipes cannot be read without blocking on Windows.
        $log = (string) tempnam(sys_get_temp_dir(), 'exora');
        $process = proc_open($command, [0 => STDIN, 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $directory, getenv());
        $code = 1;

        if (is_resource($process)) {
            while (($status = proc_get_status($process))['running']) {
                $tick();
                usleep(100_000);
            }

            $code = $status['exitcode'];
            proc_close($process);
        }

        $output = (string) file_get_contents($log);
        @unlink($log);

        return [$code, $output];
    }

    /**
     * Run a program on this terminal. Arguments never pass through a shell.
     *
     * @param list<string>          $command
     * @param array<string, string> $environment added to the current one
     */
    public function run(array $command, string $directory, array $environment = []): int
    {
        $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $directory, $environment + getenv());

        return is_resource($process) ? proc_close($process) : 1;
    }
}
