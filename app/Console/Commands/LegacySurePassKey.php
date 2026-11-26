<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Copies the SurePass key CI3 uses (written into application/models/ApiModel.php as "Authorization: Bearer …") into
 * .env as SUREPASS_TOKEN, for Vendor Management's PAN check (decision VN1). Reads the file as TEXT (never runs it) and
 * never prints the key.
 *
 *   php artisan legacy:surepass-key --from-legacy
 */
class LegacySurePassKey extends Command
{
    protected $signature = 'legacy:surepass-key
        {--from-legacy : Take the key from CI3\'s application/models/ApiModel.php}
        {--legacy-model= : Path of CI3\'s ApiModel.php (default: the CI3 app next to this one)}
        {--path= : The .env file to write (defaults to the app\'s .env)}';

    protected $description = 'Use the SurePass key CI3 uses for PAN checks (copies it into .env without printing it)';

    public function handle(): int
    {
        if (! $this->option('from-legacy')) {
            $this->error('Run with --from-legacy to copy the key CI3 uses.');

            return self::FAILURE;
        }
        $file = $this->option('legacy-model') ?: dirname(base_path()).'/transport/application/models/ApiModel.php';
        if (! is_file($file)) {
            $this->error("CI3's ApiModel.php was not found at {$file}.");

            return self::FAILURE;
        }
        // The key getPanAdharData uses (the PAN check), not just the file's first one (review).
        $code = (string) file_get_contents($file);
        $from = strpos($code, 'function getPanAdharData');
        if ($from === false || preg_match('/Authorization:\s*Bearer\s+([A-Za-z0-9._-]+)/', substr($code, $from), $m) !== 1) {
            $this->error("CI3's ApiModel.php has no SurePass key; nothing changed.");

            return self::FAILURE;
        }

        $path = $this->option('path') ?: app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';
        $line = "SUREPASS_TOKEN='{$m[1]}'";
        $env = preg_match('/^SUREPASS_TOKEN=.*$/m', $env) === 1
            ? (string) preg_replace('/^SUREPASS_TOKEN=.*$/m', $line, $env)
            : rtrim($env, "\r\n")."\n".$line."\n";
        file_put_contents($path, $env);

        $this->info('SurePass key saved to '.basename($path).', not shown. Run "php artisan config:clear" if config is cached.');

        return self::SUCCESS;
    }
}
