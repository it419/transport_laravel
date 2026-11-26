<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Copies the SendGrid key CI3 uses (written into application/helpers/function_helper.php, send_common_sendgrid_mail) into
 * .env as SENDGRID_KEY, for the advance-payment emails (Installments decision IN1). Reads the file as TEXT (never runs it)
 * and never prints the key.
 *
 *   php artisan legacy:sendgrid-key --from-legacy
 */
class LegacySendGridKey extends Command
{
    protected $signature = 'legacy:sendgrid-key
        {--from-legacy : Take the key from CI3\'s application/helpers/function_helper.php}
        {--legacy-helper= : Path of CI3\'s function_helper.php (default: the CI3 app next to this one)}
        {--path= : The .env file to write (defaults to the app\'s .env)}';

    protected $description = 'Use the SendGrid key CI3 uses for emails (copies it into .env without printing it)';

    public function handle(): int
    {
        if (! $this->option('from-legacy')) {
            $this->error('Run with --from-legacy to copy the key CI3 uses.');

            return self::FAILURE;
        }
        $file = $this->option('legacy-helper') ?: dirname(base_path()).'/transport/application/helpers/function_helper.php';
        if (! is_file($file)) {
            $this->error("CI3's function_helper.php was not found at {$file}.");

            return self::FAILURE;
        }
        $code = (string) file_get_contents($file);
        $from = strpos($code, 'function send_common_sendgrid_mail');
        if ($from === false || preg_match('/\$sendgridApiKey\s*=\s*[\'"](SG\.[A-Za-z0-9._-]+)[\'"]/', substr($code, $from), $m) !== 1) {
            $this->error("CI3's function_helper.php has no SendGrid key; nothing changed.");

            return self::FAILURE;
        }

        $path = $this->option('path') ?: app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';
        $line = "SENDGRID_KEY='{$m[1]}'";
        $env = preg_match('/^SENDGRID_KEY=.*$/m', $env) === 1
            ? (string) preg_replace('/^SENDGRID_KEY=.*$/m', $line, $env)
            : rtrim($env, "\r\n")."\n".$line."\n";
        file_put_contents($path, $env);

        $this->info('SendGrid key saved to '.basename($path).', not shown. Run "php artisan config:clear" if config is cached.');

        return self::SUCCESS;
    }
}
