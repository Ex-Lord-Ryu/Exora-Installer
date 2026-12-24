<?php

declare(strict_types=1);

namespace Exora\Installer;

/**
 * "exora new my-app": ask everything, download the skeleton with Composer, then
 * let the project's own "php exora install" set it up with those answers.
 */
class Installer
{
    public const VERSION = '1.0.0';

    private const PHP = '8.3.0';

    private const EXTENSIONS = ['curl', 'fileinfo', 'json', 'mbstring', 'openssl', 'pdo', 'sodium'];

    private const FLAGS = ['strict', 'no-strict', 'git', 'no-git', 'vibe', 'no-vibe', 'create-db', 'no-interaction', 'help', 'version'];

    private const VALUES = ['preset', 'db', 'lang', 'repository'];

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
            $name = ['n' => 'no-interaction', 'h' => 'help', 'V' => 'version'][$name] ?? (string) $name;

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
            '  --no-interaction, -n     ask nothing',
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

        $preset = $options['preset'][0] ?? null;
        $driver = $options['db'][0] ?? null;
        $strict = isset($options['strict']) && !isset($options['no-strict']);
        $git = isset($options['git']) && !isset($options['no-git']);
        $vibe = isset($options['vibe']) && !isset($options['no-vibe']);
        $environment = [];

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

            if ($driver !== 'sqlite') {
                $environment = $this->databaseSettings($driver, basename($target));
            }

            $strict = $strict || !isset($options['no-strict']) && $console->confirm($console->say('Mode ketat? PHP menolak jenis data yang tidak pas', 'Strict mode? PHP refuses values of the wrong type'));
            $git = $git || !isset($options['no-git']) && $console->confirm($console->say('Buat repo Git?', 'Create a Git repository?'));
            $vibe = $vibe || !isset($options['no-vibe']) && $console->confirm($console->say('Siapkan untuk asisten AI?', 'Prepare for AI assistants?'));
        }

        return $this->build($composer, $target, $options, [
            '--preset=' . ($preset ?? 'auth'),
            '--db=' . ($driver ?? 'sqlite'),
            ...($language !== null ? ['--lang=' . $language] : []),
            $strict ? '--strict' : '--no-strict',
            $git ? '--git' : '--no-git',
            ...(isset($options['create-db']) ? ['--create-db'] : []),
            $vibe ? '--vibe' : '--no-vibe',
            ...($console->interactive ? ['--no-ask-db'] : ['--no-interaction']),
        ], $environment);
    }

    /**
     * @return array<string, string> environment variables for "exora install"
     */
    private function databaseSettings(string $driver, string $folder): array
    {
        $console = $this->console;
        $name = trim(substr((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($folder)), 0, 63), '_');
        $settings = [
            'DB_HOST' => $console->ask('DB_HOST', '127.0.0.1'),
            'DB_PORT' => $console->ask('DB_PORT', $driver === 'mysql' ? '3306' : '5432'),
            'DB_DATABASE' => $console->ask('DB_DATABASE', $name !== '' ? $name : 'exora'),
            'DB_USERNAME' => $console->ask('DB_USERNAME', $driver === 'mysql' ? 'root' : 'postgres'),
            'DB_PASSWORD' => $console->secret('DB_PASSWORD'),
        ];

        // Written as in a .env file, so spaces, "#", and quotes survive.
        return array_map(
            static fn (string $value): string => preg_match('#^[A-Za-z0-9_./:@+=-]*$#', $value) === 1
                ? $value
                : '"' . addcslashes($value, "\\\"\n\r") . '"',
            $settings,
        );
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
     * @param array<string, string>       $environment
     */
    private function build(array $composer, string $target, array $options, array $install, array $environment): int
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
        $console->line($console->say('Mengunduh proyek...', 'Downloading the project...'));

        if ($this->system->run($command, (string) getcwd()) !== 0 || !is_file($target . DIRECTORY_SEPARATOR . 'exora')) {
            $console->error($console->say('Proyek tidak bisa diunduh. Lihat pesan Composer di atas.', 'The project could not be downloaded. See Composer\'s message above.'));

            return 1;
        }

        $console->line();

        if ($this->system->run([PHP_BINARY, 'exora', 'install', ...$install], $target, $environment) !== 0) {
            $console->line($console->say(
                "Proyek sudah diunduh, tetapi belum selesai disiapkan. Lanjutkan:\n  cd {$target}\n  php exora install",
                "The project is downloaded but not set up yet. Continue with:\n  cd {$target}\n  php exora install",
            ));

            return 1;
        }

        $console->line();
        $console->line($console->say('Selanjutnya:', 'Next:'));
        $console->line("  cd {$target}");
        $console->line('  php exora serve');

        return 0;
    }
}
