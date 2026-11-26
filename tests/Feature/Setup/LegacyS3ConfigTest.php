<?php

/** php artisan legacy:s3-config --from-legacy: CI3's S3 settings into Laravel's .env, never printed. */
beforeEach(function () {
    $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'s3cfg-'.uniqid();
    mkdir($this->dir);
    $this->ci3 = $this->dir.DIRECTORY_SEPARATOR.'s3.php';
    $this->env = $this->dir.DIRECTORY_SEPARATOR.'.env';
    file_put_contents($this->env, "APP_NAME=Transport\nLEGACY_UPLOADS_PATH=C:/xampp/htdocs/transport/assets/uploads\n");
    file_put_contents($this->ci3, <<<'PHP'
        <?php defined('BASEPATH') OR exit('No direct script access allowed');
        //$config['enable']    = false;
        $config['enable']    = true;
        $config['storage']    = 's3';
        //$config['storage'] = 'local';
        $config['key']    = 'AKIATESTKEY123';
        $config['secret'] = 'sEcReT/with+chars=';
        $config['region'] = "ap-south-1";
        $config['bucket'] = 'test-bucket';
        PHP);
});

afterEach(function () {
    @unlink($this->ci3);
    @unlink($this->env);
    @rmdir($this->dir);
});

it('copies the S3 settings CI3 uses into .env without printing the key or secret', function () {
    $this->artisan('legacy:s3-config', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])
        ->doesntExpectOutputToContain('AKIATESTKEY123')
        ->doesntExpectOutputToContain('sEcReT')
        ->expectsOutputToContain('test-bucket')
        ->assertSuccessful();

    $env = file_get_contents($this->env);
    expect($env)->toContain("LEGACY_UPLOADS_DRIVER=s3\n")
        ->toContain("LEGACY_S3_KEY='AKIATESTKEY123'")
        ->toContain("LEGACY_S3_SECRET='sEcReT/with+chars='")
        ->toContain("LEGACY_S3_REGION='ap-south-1'")
        ->toContain("LEGACY_S3_BUCKET='test-bucket'")
        ->toContain('APP_NAME=Transport');
});

it('replaces earlier values instead of adding lines', function () {
    file_put_contents($this->env, "LEGACY_S3_BUCKET='old'\nLEGACY_UPLOADS_DRIVER=local\n");

    $this->artisan('legacy:s3-config', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])->assertSuccessful();

    $env = file_get_contents($this->env);
    expect(substr_count($env, 'LEGACY_S3_BUCKET='))->toBe(1)->and(substr_count($env, 'LEGACY_UPLOADS_DRIVER='))->toBe(1)
        ->and($env)->toContain("LEGACY_UPLOADS_DRIVER=s3\n");
});

it('refuses when CI3 does not use S3, and writes nothing', function () {
    file_put_contents($this->ci3, "<?php\n\$config['enable'] = false;\n\$config['storage'] = 'local';\n");

    $this->artisan('legacy:s3-config', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])
        ->expectsOutputToContain('CI3 does not store uploads in S3')
        ->assertFailed();

    expect(file_get_contents($this->env))->not->toContain('LEGACY_S3_');
});

it('never runs the CI3 file (it is read as text)', function () {
    file_put_contents($this->ci3, "<?php\nfile_put_contents('".str_replace('\\', '/', $this->dir)."/ran.txt', 'x');\n\$config['enable'] = true;\n\$config['storage'] = 's3';\n\$config['key'] = 'k';\n\$config['secret'] = 's';\n\$config['region'] = 'r';\n\$config['bucket'] = 'b';\n");

    $this->artisan('legacy:s3-config', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])->assertSuccessful();

    expect(file_exists($this->dir.'/ran.txt'))->toBeFalse();
});

it('reads the array layout CI3 actually uses, skipping commented-out lines', function () {
    file_put_contents($this->ci3, <<<'PHP'
        <?php
        defined('BASEPATH') or exit('No direct script access allowed');
        $config['s3'] = [
            'enable'    => true, // Enable S3 cloud storage for uploads
        	//'enable'    => false, // Enable S3 cloud storage for uploads
            'storage'    => 's3', //s3 or local. this will ensure from where the files will fetch
            //'storage' => 'local',
            'key' => 'AKIAARRAYKEY',
            'secret' => 'arr/secret+1=',
            'bucket' => 'array-bucket',
            'region' => 'ap-south-1'
        ];
        PHP);

    $this->artisan('legacy:s3-config', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])
        ->doesntExpectOutputToContain('AKIAARRAYKEY')->assertSuccessful();

    expect(file_get_contents($this->env))->toContain("LEGACY_S3_KEY='AKIAARRAYKEY'")->toContain("LEGACY_S3_SECRET='arr/secret+1='")
        ->toContain("LEGACY_S3_BUCKET='array-bucket'")->toContain("LEGACY_S3_REGION='ap-south-1'")->toContain("LEGACY_UPLOADS_DRIVER=s3\n");
});

it('ignores values inside /* */ comment blocks', function () {
    expect(\App\Console\Commands\LegacyS3Config::read(<<<'PHP'
        <?php
        $config['s3'] = [
            'bucket' => 'real-bucket',
            /*
            'bucket' => 'old-bucket',
            'key' => 'OLDKEY',
            */
            'key' => 'REALKEY', /* 'key' => 'INLINE' */
            'secret' => 'a/*b*/c',
        ];
        PHP))->toMatchArray(['bucket' => 'real-bucket', 'key' => 'REALKEY', 'secret' => 'a/*b*/c']);
});
