<?php

declare(strict_types=1);

namespace Exora\Installer;

/**
 * "exora new my-app": ask everything, download the skeleton with Composer, then
 * let the project's own "php exora install" set it up with those answers.
 */
class Installer
{
    public const VERSION = '1.1.0';

    private const PHP = '8.3.0';

    private const EXTENSIONS = ['curl', 'fileinfo', 'json', 'mbstring', 'openssl', 'pdo', 'sodium'];

    private const FLAGS = ['strict', 'no-strict', 'git', 'no-git', 'vibe', 'no-vibe', 'create-db', 'migrate', 'no-migrate', 'no-interaction', 'verbose', 'help', 'version'];

    private const VALUES = ['preset', 'db', 'lang', 'repository', 'db-host', 'db-port', 'db-name', 'db-user'];

    public function __construct(private readonly Console $console, private readonly System $system)
    {
    }

    /**
     * @param list<string> $arguments without the program's own name
     */
    public function run(array $arguments): int
    {
        try {
            [$words, $options] = $this->parse($arguments);

            if (isset($options['version'])) {
                $this->console->line('Exora Installer ' . self::VERSION);

                return 0;
            }

            if (isset($options['help']) || ($words[0] ?? '') !== 'new') {
                $this->help();

                return isset($options['help']) || $words === [] ? 0 : 1;
            }

            return $this->create($words[1] ?? '', $options);
        } catch (\InvalidArgumentException $e) {
            $this->console->error($e->getMessage());

            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{list<string>, array<string, list<string>>}
     */
    private function parse(array $arguments): array
    {
        $words = [];
        $options = [];

        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '-')) {
                $words[] = $argument;

                continue;
            }

            [$name, $value] = array_pad(explode('=', ltrim($argument, '-'), 2), 2, null);
            $name = ['n' => 'no-interaction', 'v' => 'verbose', 'h' => 'help', 'V' => 'version'][$name] ?? (string) $name;

            if (in_array($name, self::VALUES, true) && $value !== null && $value !== '') {
                $options[$name][] = $value;
            } elseif (in_array($name, self::FLAGS, true) && $value === null) {
                $options[$name] = [];
            } else {
                throw new \InvalidArgumentException("Unknown option [{$argument}]. See: exora --help");
            }
        }

        return [$words, $options];
    }

    private function help(): void
    {
        foreach ([
            'Exora Installer ' . self::VERSION,
            '',
            '  exora new <folder> [options]',
            '',
            '  --preset=auth|web|api    accounts, pages only, or plain',
            '  --db=sqlite|mysql|pgsql',
            '  --lang=id|en',
            '  --strict                 declare(strict_types=1) in your files',
            '  --git                    create a Git repository',
            '  --vibe                   prepare for AI coding assistants',
            '  --no-strict, --no-git, --no-vibe   answer "no" without being asked',
            '  --create-db              create a missing MySQL or PostgreSQL database',
            '  --db-host, --db-port, --db-name, --db-user=...',
            '                           only if the usual ones do not fit',
            '  --migrate, --no-migrate  create the tables now, or later',
            '  --no-interaction, -n     ask nothing',
            '  --verbose, -v            show what Composer says',
            '  --repository=<json|url>  an extra Composer repository',
        ] as $line) {
            $this->console->line($line);
        }
    }

    /**
     * @param array<string, list<string>> $options
     */
    private function create(string $name, array $options): int
    {
        $console = $this->console;

        if (isset($options['no-interaction'])) {
            $console->interactive = false;
        }

        $console->banner(self::VERSION);

        if ($name === '' && $console->interactive) {
            $name = $console->ask('Nama proyek / Project name');
        }

        $target = $this->target($name);
        $choices = ['preset' => ['auth', 'web', 'api'], 'db' => ['sqlite', 'mysql', 'pgsql'], 'lang' => ['id', 'en']];

        foreach ($choices as $option => $allowed) {
            if (isset($options[$option]) && !in_array($options[$option][0], $allowed, true)) {
                throw new \InvalidArgumentException("--{$option}=" . implode('|', $allowed));
            }
        }

        $language = $options['lang'][0] ?? null;
        $console->language = $language ?? 'id';

        if ($language === null && $console->interactive) {
            $language = $console->language = $console->choose('Bahasa / Language', ['id' => 'Indonesia', 'en' => 'English'], 'id');
        }

        // Fail before asking the rest, and before anything is downloaded.
        $composer = $this->check($options['db'][0] ?? null);

        if ($composer === null) {
            return 1;
        }

        $console->line();
        $console->done($console->say('Memeriksa PHP, ekstensi, dan Composer', 'Checking PHP, extensions, and Composer'));

        $preset = $options['preset'][0] ?? null;
        $driver = $options['db'][0] ?? null;
        $strict = isset($options['strict']) && !isset($options['no-strict']);
        $git = isset($options['git']) && !isset($options['no-git']);
        $vibe = isset($options['vibe']) && !isset($options['no-vibe']);
        $migrate = isset($options['no-migrate']) ? false : (isset($options['migrate']) ? true : null);

        if ($console->interactive) {
            $preset ??= $console->choose($console->say('Jenis proyek', 'Project kind'), [
                'auth' => $console->say('Pakai auth: daftar, masuk, dasbor, profil', 'With accounts: register, log in, dashboard, profile'),
                'web' => $console->say('Tanpa auth: tampilan saja', 'Without accounts: pages only'),
                'api' => $console->say('Polos: satu route web dan /api/health', 'Plain: one web route and /api/health'),
            ], 'auth');
            $driver ??= $console->choose('Database', [
                'sqlite' => $console->say('SQLite: satu file, langsung jalan', 'SQLite: a single file, works right away'),
                'mysql' => 'MySQL / MariaDB',
                'pgsql' => 'PostgreSQL',
            ], 'sqlite');

            $strict = $strict || !isset($options['no-strict']) && $console->confirm($console->say('Mode ketat? PHP menolak jenis data yang tidak pas', 'Strict mode? PHP refuses values of the wrong type'));
            $git = $git || !isset($options['no-git']) && $console->confirm($console->say('Buat repo Git?', 'Create a Git repository?'));
            $vibe = $vibe || !isset($options['no-vibe']) && $console->confirm($console->say('Siapkan untuk asisten AI?', 'Prepare for AI assistants?'));
            $migrate ??= $console->confirm($console->say('Jalankan migrate (buat tabel)?', 'Run the migrations (create the tables)?'), true);
        }

        $database = [];

        foreach (['db-host', 'db-port', 'db-name', 'db-user'] as $option) {
            if (isset($options[$option])) {
                $database[] = "--{$option}=" . $options[$option][0];
            }
        }

        return $this->build($composer, $target, $options, [
            '--preset=' . ($preset ?? 'auth'),
            '--db=' . ($driver ?? 'sqlite'),
            ...($language !== null ? ['--lang=' . $language] : []),
            $strict ? '--strict' : '--no-strict',
            $git ? '--git' : '--no-git',
            ...(isset($options['create-db']) ? ['--create-db'] : []),
            $vibe ? '--vibe' : '--no-vibe',
            ...($migrate === null ? [] : [$migrate ? '--migrate' : '--no-migrate']),
            ...$database,
            ...($console->interactive ? [] : ['--no-interaction']),
        ]);
    }

    private function target(string $name): string
    {
        $name = rtrim(trim($name), '/\\');
        $folder = basename(str_replace('\\', '/', $name));

        if ($name === '' || $folder === '.' || $folder === '..' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $folder) !== 1) {
            throw new \InvalidArgumentException($this->console->say(
                'Beri nama folder yang berisi huruf, angka, titik, "-" atau "_": exora new toko-saya',
                'Give a folder name of letters, numbers, dots, "-" or "_": exora new my-shop',
            ));
        }

        $absolute = str_starts_with($name, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $name) === 1;
        $target = $absolute ? $name : getcwd() . DIRECTORY_SEPARATOR . $name;

        if (file_exists($target) && (!is_dir($target) || count(scandir($target) ?: []) > 2)) {
            throw new \InvalidArgumentException($this->console->say("Folder sudah ada isinya: {$target}", "The folder is not empty: {$target}"));
        }

        return $target;
    }

    /**
     * @return list<string>|null the Composer command, or null after saying what is missing
     */
    private function check(?string $driver): ?array
    {
        $console = $this->console;
        $problems = [];

        if (version_compare($this->system->phpVersion(), self::PHP, '<')) {
            $problems[] = $console->say('Butuh PHP 8.3 atau lebih baru; yang dipakai ', 'PHP 8.3 or newer is needed; this is ') . $this->system->phpVersion() . '.';
        }

        $extensions = [...self::EXTENSIONS, ...($driver !== null ? ['pdo_' . $driver] : [])];
        $missing = array_values(array_filter($extensions, fn (string $name): bool => !$this->system->hasExtension($name)));

        if ($missing !== []) {
            $problems[] = $console->say('Aktifkan ekstensi PHP di php.ini: ', 'Enable these PHP extensions in php.ini: ') . implode(', ', $missing);
        }

        $composer = $this->system->composer();

        if ($composer === null) {
            $problems[] = $console->say('Composer tidak ditemukan: https://getcomposer.org', 'Composer was not found: https://getcomposer.org');
        }

        foreach ($problems as $problem) {
            $console->error($problem);
        }

        return $problems === [] ? $composer : null;
    }

    /**
     * @param list<string>                $composer
     * @param array<string, list<string>> $options
     * @param list<string>                $install
     */
    private function build(array $composer, string $target, array $options, array $install): int
    {
        $console = $this->console;
        $command = [...$composer, 'create-project', 'exora/app', $target, '--no-scripts', '--no-interaction'];

        foreach ($options['repository'] ?? [] as $repository) {
            $command[] = '--repository=' . $repository;
        }

        if (isset($options['repository'])) {
            array_push($command, '--add-repository', '--stability=dev');
        }

        $console->line();
        $log = '';
        $downloaded = $console->step(
            $console->say('Mengunduh proyek dan memasang dependensi', 'Downloading the project and its dependencies'),
            function (callable $tick) use ($command, $target, $options, &$log): bool {
                if (isset($options['verbose'])) {
                    $code = $this->system->run($command, (string) getcwd());
                } else {
                    [$code, $log] = $this->system->capture($command, (string) getcwd(), $tick);
                }

                return $code === 0 && is_file($target . DIRECTORY_SEPARATOR . 'exora');
            },
        );

        if (!$downloaded) {
            $console->line(trim($log));
            $console->error($console->say('Proyek tidak bisa diunduh. Lihat pesan Composer di atas.', 'The project could not be downloaded. See Composer\'s message above.'));

            return 1;
        }

        $console->line();

        if ($this->system->run([PHP_BINARY, 'exora', 'install', ...$install], $target) !== 0) {
            $console->line($console->say(
                "Proyek sudah diunduh, tetapi belum selesai disiapkan. Lanjutkan:\n  cd {$target}\n  php exora install",
                "The project is downloaded but not set up yet. Continue with:\n  cd {$target}\n  php exora install",
            ));

            return 1;
        }

        $this->summary($target);

        return 0;
    }

    private function summary(string $target): void
    {
        $console = $this->console;
        $env = is_file($target . '/.env') ? (string) file_get_contents($target . '/.env') : '';
        $read = static fn (string $key): string => preg_match('/^' . $key . '=([^\r\n]*)/m', $env, $match) === 1 ? trim($match[1], '"') : '';
        $database = $read('DB_CONNECTION');

        $rows = [$console->say('Folder', 'Folder') => $target];

        if ($database !== '') {
            $rows['Database'] = $database . ($database !== 'sqlite' && $read('DB_DATABASE') !== '' ? ' (' . $read('DB_DATABASE') . ')' : '');
        }

        $rows[$console->say('Alamat lokal', 'Local address')] = 'http://127.0.0.1:8000';

        $console->line();

        foreach ($rows as $label => $value) {
            $console->line('  ' . $console->paint(str_pad($label, 14), '2') . $value);
        }

        $console->line();
        $console->line('  ' . $console->paint($console->say('Selanjutnya:', 'Next:'), '1'));
        $console->line('    ' . $console->paint("cd {$target}", '33'));
        $console->line('    ' . $console->paint('php exora serve', '33'));
        $console->line();
    }
}
