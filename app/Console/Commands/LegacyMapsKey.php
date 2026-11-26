<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Copies the Google Maps key CI3 uses (application/config/config.php, $config['MAP_API_KEY']) into .env as
 * GOOGLE_MAPS_KEY, for Map Management (user decision 2026-11-18: keep Google Maps). Reads the file as TEXT (never runs
 * it), skips commented-out keys, never prints the key.
 *
 *   php artisan legacy:maps-key --from-legacy
 */
class LegacyMapsKey extends Command
{
    protected $signature = 'legacy:maps-key
        {--from-legacy : Take the key from CI3\'s application/config/config.php}
        {--legacy-config= : Path of CI3\'s config.php (default: the CI3 app next to this one)}
        {--path= : The .env file to write (defaults to the app\'s .env)}';

    protected $description = 'Use the Google Maps key CI3 uses (copies it into .env without printing it)';

    public function handle(): int
    {
        if (! $this->option('from-legacy')) {
            $this->error('Run with --from-legacy to copy the key CI3 uses.');

            return self::FAILURE;
        }

        $file = $this->option('legacy-config') ?: dirname(base_path()).'/transport/application/config/config.php';
        if (! is_file($file)) {
            $this->error("CI3's config was not found at {$file}.");

            return self::FAILURE;
        }

        $key = LegacyS3Config::read((string) file_get_contents($file))['MAP_API_KEY'] ?? null;
        if (! is_string($key) || $key === '' || preg_match('/^[A-Za-z0-9_-]+$/', $key) !== 1) {
            $this->error("CI3's config has no usable MAP_API_KEY; nothing changed.");

            return self::FAILURE;
        }

        $path = $this->option('path') ?: app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';
        $line = "GOOGLE_MAPS_KEY='{$key}'";
        $env = preg_match('/^GOOGLE_MAPS_KEY=.*$/m', $env) === 1
            ? (string) preg_replace('/^GOOGLE_MAPS_KEY=.*$/m', $line, $env)
            : rtrim($env, "\r\n")."\n".$line."\n";
        file_put_contents($path, $env);

        $this->info('Google Maps key saved to '.basename($path).', not shown. Run "php artisan config:clear" if config is cached.');

        return self::SUCCESS;
    }
}
