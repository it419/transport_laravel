<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Copies the AadhaarKYC key CI3 uses for driving-licence lookups (written into application/controllers/Driver.php as
 * "Authorization: Bearer …" in getDriversData) into .env as AADHAARKYC_TOKEN, for Driver Management (decision DR1).
 * Reads the file as TEXT (never runs it) and never prints the key.
 *
 *   php artisan legacy:aadhaarkyc-key --from-legacy
 */
class LegacyAadhaarKycKey extends Command
{
    protected $signature = 'legacy:aadhaarkyc-key
        {--from-legacy : Take the key from CI3\'s application/controllers/Driver.php}
        {--legacy-controller= : Path of CI3\'s Driver.php (default: the CI3 app next to this one)}
        {--path= : The .env file to write (defaults to the app\'s .env)}';

    protected $description = 'Use the AadhaarKYC key CI3 uses for licence lookups (copies it into .env without printing it)';

    public function handle(): int
    {
        if (! $this->option('from-legacy')) {
            $this->error('Run with --from-legacy to copy the key CI3 uses.');

            return self::FAILURE;
        }
        $file = $this->option('legacy-controller') ?: dirname(base_path()).'/transport/application/controllers/Driver.php';
        if (! is_file($file)) {
            $this->error("CI3's Driver.php was not found at {$file}.");

            return self::FAILURE;
        }
        // the key getDriversData uses (the lookup on the add and edit pages)
        $code = (string) file_get_contents($file);
        $from = strpos($code, 'function getDriversData');
        if ($from === false || preg_match('/Authorization:\s*Bearer\s+([A-Za-z0-9._-]+)/', substr($code, $from), $m) !== 1) {
            $this->error("CI3's Driver.php has no licence lookup key; nothing changed.");

            return self::FAILURE;
        }

        $path = $this->option('path') ?: app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';
        $line = "AADHAARKYC_TOKEN='{$m[1]}'";
        $env = preg_match('/^AADHAARKYC_TOKEN=.*$/m', $env) === 1
            ? (string) preg_replace('/^AADHAARKYC_TOKEN=.*$/m', $line, $env)
            : rtrim($env, "\r\n")."\n".$line."\n";
        file_put_contents($path, $env);

        $this->info('Licence lookup key saved to '.basename($path).', not shown. Run "php artisan config:clear" if config is cached.');

        return self::SUCCESS;
    }
}
