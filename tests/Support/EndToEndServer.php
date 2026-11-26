<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * A real PHP server on the TEST database for end-to-end tests that the browser plugin's in-process server cannot do
 * (file uploads: its request builder passes no files). It runs as APP_ENV=e2e from a temporary .env.e2e copied from
 * .env.testing (git-ignored, deleted on stop), with its own storage/ and upload folder in a temporary directory, so
 * neither the real database, the app's storage/ nor CI3's uploads are touched. Rows are committed (another process
 * serves the pages): tests remove what they create, and signInUser() clears what a crashed run left.
 *
 *   beforeAll(fn () => EndToEndServer::start());   afterAll(fn () => EndToEndServer::stop());
 *   $page = visit(EndToEndServer::BASE.'/login/password');   // visit( in the test itself starts Playwright
 *   EndToEndServer::signIn($page);
 */
final class EndToEndServer
{
    public const PORT = 8765;

    public const BASE = 'http://127.0.0.1:8765';

    public const USERNAME = 'e2e.user';

    public const PASSWORD = 'E2e-Test-Pass-1';

    private const GATE = 'gate-test-123';

    /** @var resource|null */
    private static $process = null;

    private static string $dir = '';

    /** Whether signInUser() created role 1 (then removeUser() removes it again). */
    private static bool $createdRole = false;

    public static function start(): void
    {
        $root = dirname(__DIR__, 2);
        if (($probe = @fsockopen('127.0.0.1', self::PORT)) !== false) {
            fclose($probe);
            throw new RuntimeException('Port '.self::PORT.' is already in use (a server left by a crashed run?). Stop it, then run again.');
        }

        $testing = (string) file_get_contents($root.'/.env.testing');
        if (preg_match('/^DB_DATABASE=(\S+_test)\s*$/m', $testing) !== 1) {
            throw new RuntimeException('.env.testing must point at a *_test database before end-to-end tests run.');
        }
        // APP_ENV=testing would make the app think it runs unit tests (Livewire would use a test-only upload disk).
        file_put_contents($root.'/.env.e2e', preg_replace('/^APP_ENV=.*$/m', 'APP_ENV=e2e', $testing));

        self::$dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'transport2-e2e-'.getmypid();
        $storage = self::$dir.DIRECTORY_SEPARATOR.'storage';
        foreach (['framework/sessions', 'framework/cache/data', 'framework/views', 'logs', 'app/private'] as $folder) {
            @mkdir($storage.DIRECTORY_SEPARATOR.$folder, 0777, true);
        }
        @mkdir(self::uploadsDir(), 0777, true);

        $env = array_merge(getenv(), [
            'APP_ENV' => 'e2e',
            'APP_URL' => self::BASE,
            'SESSION_DRIVER' => 'file',
            'SESSION_SECURE_COOKIE' => 'false',
            'CACHE_STORE' => 'file',
            'LEGACY_UPLOADS_PATH' => self::uploadsDir(),
            'LARAVEL_STORAGE_PATH' => $storage,
            'APP_CONFIG_CACHE' => $storage.'/no-config-cache.php', // never a cached config pointing at another database
            'PASSWORD_LOGIN_ACCESS_HASH' => password_hash(self::GATE, PASSWORD_BCRYPT),
        ]);
        $log = sys_get_temp_dir().'/e2e-server.log';
        self::$process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.self::PORT, '-t', $root.'/public', $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
            [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
            $pipes, $root.'/public', $env, // server.php serves index.php from the working directory
        );

        for ($i = 0; $i < 50 && ($probe = @fsockopen('127.0.0.1', self::PORT)) === false; $i++) {
            usleep(100_000);
        }
        if ($probe === false) {
            throw new RuntimeException('The end-to-end server did not start; see '.$log);
        }
        fclose($probe);
    }

    public static function stop(): void
    {
        if (is_resource(self::$process)) {
            $pid = proc_get_status(self::$process)['pid'];
            PHP_OS_FAMILY === 'Windows' ? exec('taskkill /F /T /PID '.(int) $pid.' 2>NUL') : proc_terminate(self::$process);
            self::$process = null;
        }
        if (self::$dir !== '') {
            File::deleteDirectory(self::$dir);
        }
        @unlink(dirname(__DIR__, 2).'/.env.e2e');
    }

    public static function uploadsDir(): string
    {
        return self::$dir.DIRECTORY_SEPARATOR.'uploads';
    }

    /** An active admin (role 1) who signs in with a password. Clears one a crashed run left. Returns staff_id. */
    public static function signInUser(): int
    {
        self::removeUser();
        if (! DB::table('roles')->where('id', 1)->exists()) {
            // Marked so a crashed run's leftover can be recognised and removed (role_alias_name 'e2e-admin').
            DB::table('roles')->insert(['id' => 1, 'role_name' => 'admin', 'role_alias_name' => 'e2e-admin', 'slug' => 'admin', 'added_date' => '2026-01-01', 'status' => '1']);
            self::$createdRole = true;
        }

        return (int) DB::table('staff')->insertGetId([
            'role_id' => 1, 'first_name' => 'E2E', 'last_name' => 'User', 'username' => self::USERNAME,
            'email_id' => 'e2e.user@example.test', 'mobile_number' => '9000000099', 'password' => md5(self::PASSWORD), 'status' => 1,
        ], 'staff_id');
    }

    public static function removeUser(): void
    {
        $ids = DB::table('staff')->where('username', self::USERNAME)->pluck('staff_id');
        DB::connection('laravel')->table('staff_passwords')->whereIn('staff_id', $ids)->delete();
        DB::table('staff')->whereIn('staff_id', $ids)->delete();
        if (self::$createdRole || DB::table('roles')->where('id', 1)->where('role_alias_name', 'e2e-admin')->exists()) {
            DB::table('roles')->where('id', 1)->where('role_alias_name', 'e2e-admin')->delete();
            self::$createdRole = false;
        }
    }

    /** Signs in through the access gate and /login/password, as a person would. */
    public static function signIn($page)
    {
        return $page
            ->type('#access', self::GATE)->press('Continue')
            ->waitForText('Sign in with password')
            ->type('#identifier', self::USERNAME)->type('#password', self::PASSWORD)->press('Sign in')
            ->waitForText('E2E');
    }

    /** Puts a real file into a file input the way the browser does after the picker closes, so Livewire uploads it. */
    public static function pickFile($page, string $selector, string $name, string $bytes, string $type): void
    {
        $page->script(sprintf(<<<'JS'
            (() => {
                const bytes = Uint8Array.from(atob(%s), (c) => c.charCodeAt(0));
                const transfer = new DataTransfer();
                transfer.items.add(new File([bytes], %s, { type: %s }));
                const input = document.querySelector(%s);
                // Livewire reports the end of the upload on the input; waitForUpload() waits for it.
                // (kept on window: Livewire re-renders the form when the upload ends, which drops attributes set here)
                const key = %s;
                window.__e2eUploads = window.__e2eUploads || {};
                window.__e2eUploads[key] = 'pending';
                input.addEventListener('livewire-upload-finish', () => { window.__e2eUploads[key] = 'done'; }, { once: true });
                input.addEventListener('livewire-upload-error', () => { window.__e2eUploads[key] = 'error'; }, { once: true });
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            })()
            JS, json_encode(base64_encode($bytes)), json_encode($name), json_encode($type), json_encode($selector), json_encode($selector)));
    }

    /**
     * Waits until the file picked into $selector has finished uploading (a fixed wait was too short under load, and
     * a form saved before the upload finishes is saved without its file).
     */
    public static function waitForUpload($page, string $selector, float $seconds = 30): void
    {
        $state = '';
        for ($waited = 0.0; $waited < $seconds; $waited += 0.25) {
            $state = (string) $page->script(sprintf('(window.__e2eUploads || {})[%s] || ""', json_encode($selector)));
            if ($state !== 'pending') {
                break;
            }
            $page->wait(0.25);
        }
        if ($state !== 'done' && $state !== 'error') {
            throw new RuntimeException("The upload into {$selector} did not finish within {$seconds} s (state: {$state}).");
        }
    }
}
