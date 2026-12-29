<?php

/**
 * A host with Modulus must not load Alert while it is disabled: no provider, no config, no Artisan
 * command, even though Composer autoloads the package. Each test starts a small host application of
 * its own, the way an InEngine host does in bootstrap/app.php.
 */

use Illuminate\Filesystem\Filesystem;
use InEngine\Modulus\Discovery\FilteringPackageManifest;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->host = sys_get_temp_dir().'/inengine-alert-host-'.bin2hex(random_bytes(6));
    $files = new Filesystem;
    foreach (['bootstrap/cache', 'config', 'storage/framework/views', 'storage/logs', 'vendor/composer'] as $directory) {
        $files->makeDirectory($this->host.'/'.$directory, 0755, true);
    }

    // What Composer writes when a host requires both packages. Laravel discovers providers from it.
    $installed = array_map(
        fn (string $composerJson): array => array_intersect_key(
            json_decode($files->get($composerJson), true, 512, JSON_THROW_ON_ERROR),
            array_flip(['name', 'extra']),
        ),
        [dirname(__DIR__).'/composer.json', dirname(__DIR__).'/vendor/inengine/modulus/composer.json'],
    );
    $files->put($this->host.'/vendor/composer/installed.json', json_encode(['packages' => $installed], JSON_THROW_ON_ERROR));
    $files->put($this->host.'/composer.json', '{}');
    $files->put($this->host.'/vendor/autoload.php', '<?php return require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';');
    $files->put($this->host.'/bootstrap/app.php', <<<'PHP'
        <?php

        $app = Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))->withExceptions()->create();
        InEngine\Modulus\Discovery\PackageManifestInstaller::install($app);

        return $app;
        PHP);
    $files->put($this->host.'/artisan', <<<'PHP'
        <?php

        require __DIR__.'/vendor/autoload.php';
        $app = require __DIR__.'/bootstrap/app.php';
        exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
        PHP);
    $files->put($this->host.'/probe.php', <<<'PHP'
        <?php

        require __DIR__.'/vendor/autoload.php';
        $app = require __DIR__.'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (in_array('register-by-hand', $argv, true)) {
            $app->register(InEngine\Alert\AlertServiceProvider::class);
        }
        $manifest = $app->make(Illuminate\Foundation\PackageManifest::class);
        echo json_encode([
            'manifest' => $manifest::class,
            'omitted' => $manifest->shouldOmit('inengine/alert'),
            'enabled' => $app->make(InEngine\Modulus\ModuleRepository::class)->isEnabled('inengine/alert'),
            'provider' => $app->getProvider(InEngine\Alert\AlertServiceProvider::class) !== null,
            'config' => $app->make('config')->has('alert'),
            'command' => array_key_exists('alert:send', Illuminate\Support\Facades\Artisan::all()),
        ], JSON_THROW_ON_ERROR);
        PHP);

    // A process of its own for each start, because a provider cannot be unloaded again.
    $this->run = function (string ...$arguments): Process {
        $process = new Process([PHP_BINARY, ...$arguments], $this->host, ['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('a', 32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'COMPOSER_VENDOR_DIR' => false]);
        $process->run();

        return $process;
    };
    $this->boot = function (string ...$arguments): array {
        $process = ($this->run)('probe.php', ...$arguments);
        expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    };
    $this->setState = function (bool $enabled) use ($files): void {
        $files->ensureDirectoryExists($this->host.'/storage/modulus');
        $files->put($this->host.'/storage/modulus/modules.json', json_encode(['inengine/alert' => ['enabled' => $enabled, 'version' => '1.0.0']], JSON_THROW_ON_ERROR));
    };
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->host);
});

it('is tracked by the host after discovery, and starts disabled', function () {
    $discover = ($this->run)('artisan', 'modulus:discover', '--no-interaction');
    expect($discover->getExitCode())->toBe(0, $discover->getOutput().$discover->getErrorOutput());

    $state = json_decode((string) file_get_contents($this->host.'/storage/modulus/modules.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($state['inengine/alert']['enabled'])->toBeFalse()
        ->and(($this->boot)())->toMatchArray(['manifest' => FilteringPackageManifest::class, 'provider' => false]);
});

it('loads no provider, config or command while it is disabled', function () {
    ($this->setState)(false);

    expect(($this->boot)())->toMatchArray(['enabled' => false, 'omitted' => true, 'provider' => false, 'config' => false, 'command' => false]);

    $send = ($this->run)('artisan', 'alert:send', '--no-interaction');
    expect($send->getExitCode())->not->toBe(0)
        ->and($send->getOutput().$send->getErrorOutput())->toContain('no commands defined in the "alert" namespace');
});

it('loads after modulus:enable, and not after modulus:disable', function () {
    ($this->setState)(false);

    foreach (['enable' => true, 'disable' => false] as $command => $loaded) {
        $change = ($this->run)('artisan', 'modulus:'.$command, 'inengine/alert', '--no-interaction');
        expect($change->getExitCode())->toBe(0, $change->getOutput().$change->getErrorOutput())
            ->and(($this->boot)())->toMatchArray(['enabled' => $loaded, 'omitted' => ! $loaded, 'provider' => $loaded, 'config' => $loaded, 'command' => $loaded]);
    }
});

it('does not boot when its provider is registered by hand while disabled', function () {
    ($this->setState)(false);

    expect(($this->boot)('register-by-hand'))->toMatchArray(['enabled' => false, 'provider' => true, 'command' => false]);
});
