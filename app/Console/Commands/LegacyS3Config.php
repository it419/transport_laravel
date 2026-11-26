<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Points Laravel's shared uploads disk (legacy_uploads) at the S3 bucket CI3 uses, so both apps see the same files.
 * Reads CI3's application/config/s3.php as TEXT (the file is never run) and writes LEGACY_UPLOADS_DRIVER=s3 and the
 * LEGACY_S3_* values into .env. The key and secret are never printed.
 *
 *   php artisan legacy:s3-config --from-legacy
 */
class LegacyS3Config extends Command
{
    protected $signature = 'legacy:s3-config
        {--from-legacy : Take the settings from CI3\'s application/config/s3.php}
        {--legacy-config= : Path of CI3\'s s3.php (default: the CI3 app next to this one)}
        {--path= : The .env file to write (defaults to the app\'s .env)}';

    protected $description = 'Use the S3 bucket CI3 stores uploads in (copies its settings into .env without printing them)';

    public function handle(): int
    {
        if (! $this->option('from-legacy')) {
            $this->error('Run with --from-legacy to copy the settings CI3 uses.');

            return self::FAILURE;
        }

        $file = $this->option('legacy-config') ?: dirname(base_path()).'/transport/application/config/s3.php';
        if (! is_file($file)) {
            $this->error("CI3's S3 config was not found at {$file}.");

            return self::FAILURE;
        }

        $config = self::read((string) file_get_contents($file));
        if (($config['enable'] ?? null) !== true && ($config['storage'] ?? null) !== 's3') {
            $this->error('CI3 does not store uploads in S3 (enable is off and storage is not s3); nothing changed.');

            return self::FAILURE;
        }
        foreach (['key', 'secret', 'region', 'bucket'] as $needed) {
            if (! is_string($config[$needed] ?? null) || $config[$needed] === '') {
                $this->error("CI3's S3 config has no {$needed}; nothing changed.");

                return self::FAILURE;
            }
        }

        $path = $this->option('path') ?: app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';
        foreach ([
            'LEGACY_UPLOADS_DRIVER' => 's3',
            'LEGACY_S3_KEY' => "'".$config['key']."'",
            'LEGACY_S3_SECRET' => "'".$config['secret']."'",
            'LEGACY_S3_REGION' => "'".$config['region']."'",
            'LEGACY_S3_BUCKET' => "'".$config['bucket']."'",
        ] as $name => $value) {
            $env = self::setLine($env, $name, $value);
        }
        file_put_contents($path, $env);

        $this->info("Shared uploads now use CI3's S3 bucket ({$config['bucket']}, {$config['region']}). Key and secret saved to ".basename($path).', not shown.');
        $this->line('Run "php artisan config:clear" if config is cached.');

        return self::SUCCESS;
    }

    /** @return array<string, string|bool> the last uncommented $config['…'] = '…' | true | false in the file */
    public static function read(string $php): array
    {
        $config = [];
        // Drop every comment (//, #, /* … */) with PHP's own tokenizer, keeping the line breaks, so a commented-out
        // block never overrides the real values.
        $code = '';
        foreach (token_get_all($php) as $token) {
            $code .= is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                ? str_repeat("\n", substr_count($token[1], "\n"))
                : (is_array($token) ? $token[1] : $token);
        }
        foreach (preg_split('/\R/', $code) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '//') || str_starts_with($line, '#')) {
                continue;
            }
            // $config['key'] = '…';   or, inside $config['s3'] = [ … ]:   'key' => '…',   (trailing comments allowed)
            $assignment = '\$config\[[\'"](?<a>[A-Za-z_]+)[\'"]\]\s*=';
            $arrayEntry = '[\'"](?<b>[a-z_]+)[\'"]\s*=>';
            $value = '(?:(?<q>[\'"])(?<s>.*?)\k<q>|(?<bool>true|false|TRUE|FALSE))';
            if (preg_match('/^(?:'.$assignment.'|'.$arrayEntry.')\s*'.$value.'\s*[;,]?/', $line, $m) === 1) {
                $key = ($m['a'] ?? '') !== '' ? $m['a'] : $m['b'];
                $config[$key] = ($m['bool'] ?? '') !== '' ? strtolower($m['bool']) === 'true' : $m['s'];
            }
        }

        return $config;
    }

    private static function setLine(string $env, string $name, string $value): string
    {
        $line = $name.'='.$value;
        $pattern = '/^'.preg_quote($name, '/').'=.*$/m';

        return preg_match($pattern, $env) === 1
            ? (string) preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $env)
            : rtrim($env, "\r\n")."\n".$line."\n";
    }
}
