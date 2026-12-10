<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Fake the version of each JS tool (null when it is not installed), plus the given commands.
 *
 * @param  array<string, ?string>  $versions
 * @param  array<string, mixed>  $commands
 */
function fakeJsTools(array $versions, array $commands = []): void
{
    $fakes = [];

    foreach (['node', 'npm', 'pnpm', 'yarn', 'bun'] as $tool) {
        $version = $versions[$tool] ?? null;
        $fakes["{$tool} --version"] = $version === null ? Process::result(exitCode: 127) : Process::result($version);
    }

    Process::fake([...$fakes, ...$commands]);
}

function useTemporaryProjectPath(): string
{
    $projectPath = storage_path('framework/testing/install-front');
    File::deleteDirectory($projectPath);
    File::ensureDirectoryExists($projectPath);
    app()->setBasePath($projectPath);

    return $projectPath;
}

beforeEach(function () {
    Process::preventStrayProcesses();
});

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/install-front'));
});

it('installs and builds with the package manager chosen among the installed ones', function () {
    fakeJsTools(
        ['node' => 'v24.11.0', 'npm' => '11.0.0', 'pnpm' => '10.2.0', 'bun' => '1.3.0'],
        ['pnpm install' => 'ok', 'pnpm run build' => 'ok'],
    );

    $this->artisan('pixelnime:install-front')
        ->expectsChoice('Avec quel gestionnaire de paquets installer les dépendances JS ?', 'pnpm', [
            'npm' => 'npm 11.0.0',
            'pnpm' => 'pnpm 10.2.0',
            'bun' => 'Bun 1.3.0',
        ])
        ->assertSuccessful();

    Process::assertRan('pnpm install');
    Process::assertRan('pnpm run build');
    Process::assertDidntRun('npm install');
});

it('uses the only installed package manager without asking', function () {
    fakeJsTools(['node' => 'v22.18.0', 'npm' => '10.9.0'], ['npm install' => 'ok', 'npm run build' => 'ok']);

    $this->artisan('pixelnime:install-front')
        ->expectsOutputToContain('Seul npm est installé')
        ->assertSuccessful();

    Process::assertRan('npm install');
    Process::assertRan('npm run build');
});

it('fails without installing anything when the requested package manager is missing', function () {
    fakeJsTools(['node' => 'v24.11.0', 'npm' => '11.0.0']);

    $this->artisan('pixelnime:install-front', ['--with' => 'yarn'])
        ->expectsOutputToContain("yarn n'est pas installé sur cette machine.")
        ->assertFailed();

    Process::assertDidntRun('yarn install');
});

it('rejects a package manager it does not support', function () {
    fakeJsTools(['node' => 'v24.11.0', 'npm' => '11.0.0']);

    $this->artisan('pixelnime:install-front', ['--with' => 'deno'])
        ->expectsOutputToContain('Gestionnaire inconnu « deno »')
        ->assertFailed();

    Process::assertDidntRun('npm install');
});

it('fails before installing when Node.js is too old to build the assets', function () {
    fakeJsTools(['node' => 'v20.11.0', 'npm' => '10.2.0']);

    $this->artisan('pixelnime:install-front')
        ->expectsOutputToContain('Node.js 20.11.0 est trop ancien')
        ->assertFailed();

    Process::assertDidntRun('npm install');
});

it('stops before building when the install fails', function () {
    fakeJsTools(['node' => 'v24.11.0', 'npm' => '11.0.0'], ['npm install' => Process::result(exitCode: 1)]);

    $this->artisan('pixelnime:install-front', ['--with' => 'npm'])
        ->expectsOutputToContain('« npm install » a échoué.')
        ->assertFailed();

    Process::assertDidntRun('npm run build');
});

it('removes the lock files of the other package managers so the dev command uses the chosen one', function () {
    $projectPath = useTemporaryProjectPath();
    foreach (['bun.lock', 'yarn.lock', 'pnpm-lock.yaml', 'package-lock.json'] as $lockFile) {
        File::put("{$projectPath}/{$lockFile}", '{}');
    }
    fakeJsTools(
        ['node' => 'v24.11.0', 'npm' => '11.0.0', 'pnpm' => '10.2.0'],
        ['pnpm install' => 'ok', 'pnpm run build' => 'ok'],
    );

    $this->artisan('pixelnime:install-front', ['--with' => 'pnpm'])->assertSuccessful();

    expect(File::exists("{$projectPath}/bun.lock"))->toBeFalse();
    expect(File::exists("{$projectPath}/yarn.lock"))->toBeFalse();
    expect(File::exists("{$projectPath}/pnpm-lock.yaml"))->toBeTrue();
    expect(File::exists("{$projectPath}/package-lock.json"))->toBeTrue();
});

it('makes Yarn 2 or later install a node_modules folder', function () {
    $projectPath = useTemporaryProjectPath();
    fakeJsTools(
        ['node' => 'v24.11.0', 'npm' => '11.0.0', 'yarn' => '4.5.0'],
        ['yarn install' => 'ok', 'yarn run build' => 'ok'],
    );

    $this->artisan('pixelnime:install-front', ['--with' => 'yarn'])->assertSuccessful();

    expect(File::get("{$projectPath}/.yarnrc.yml"))->toBe("nodeLinker: node-modules\n");
});
