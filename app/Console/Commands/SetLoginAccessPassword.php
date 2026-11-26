<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Sets the access password in front of /login/password. Only a bcrypt hash is written, to .env
 * (PASSWORD_LOGIN_ACCESS_HASH); the password itself is never stored or printed.
 *
 *   php artisan login:access-password                 asks for a new one (hidden, twice)
 *   php artisan login:access-password --from-legacy   uses the one CI3's adminlogin/password checks
 */
class SetLoginAccessPassword extends Command
{
    protected $signature = 'login:access-password
        {--from-legacy : Use the access password from legacy/application/controllers/Adminlogin.php}
        {--path= : The .env file to write (defaults to the app\'s .env)}';

    protected $description = 'Set the access password for /login/password (stores only its hash in .env)';

    public function handle(): int
    {
        $password = $this->option('from-legacy') ? $this->fromLegacy() : $this->ask_();

        if ($password === null) {
            return self::FAILURE;
        }

        $path = $this->option('path') ?: app()->environmentFilePath();
        $line = "PASSWORD_LOGIN_ACCESS_HASH='".Hash::make($password)."'"; // single quotes: no $ interpolation
        $env = is_file($path) ? (string) file_get_contents($path) : '';

        $env = preg_match('/^PASSWORD_LOGIN_ACCESS_HASH=.*$/m', $env) === 1
            ? (string) preg_replace('/^PASSWORD_LOGIN_ACCESS_HASH=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $env)
            : rtrim($env, "\r\n")."\n\n".$line."\n";

        file_put_contents($path, $env);
        $this->info('Access password hash saved to '.basename($path).'. Run "php artisan config:clear" if config is cached.');

        return self::SUCCESS;
    }

    private function fromLegacy(): ?string
    {
        $file = base_path('legacy/application/controllers/Adminlogin.php');
        $code = is_file($file) ? (string) file_get_contents($file) : '';

        // Adminlogin::password(): if( $password == '<access password>'){ $approved=1; }
        if (preg_match('/function\s+password\s*\(.*?\$password\s*==\s*\'([^\']+)\'/s', $code, $m) !== 1) {
            $this->error('Could not find the access password in '.$file.'.');

            return null;
        }

        return $m[1];
    }

    private function ask_(): ?string
    {
        $first = (string) $this->secret('New access password (at least 8 characters)');
        if (mb_strlen($first) < 8) {
            $this->error('Use at least 8 characters.');

            return null;
        }
        if ((string) $this->secret('Type it again') !== $first) {
            $this->error('The two entries do not match.');

            return null;
        }

        return $first;
    }
}
