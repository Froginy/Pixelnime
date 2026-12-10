<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    Process::preventStrayProcesses();
});

it('installs and builds with the package manager the player chooses', function () {
    Process::fake([
        'npm --version' => '11.0.0',
        'bun --version' => '1.3.0',
        'bun install' => 'ok',
        'bun run build' => 'ok',
    ]);

    $this->artisan('pixelnime:install-front')
        ->expectsChoice('Avec quel gestionnaire de paquets installer les dépendances JS ?', 'bun', [
            'npm' => 'npm (fourni avec Node.js)',
            'bun' => 'Bun',
        ])
        ->assertSuccessful();

    Process::assertRan('bun install');
    Process::assertRan('bun run build');
    Process::assertDidntRun('npm install');
});

it('uses npm without asking when Bun is not installed', function () {
    Process::fake([
        'npm --version' => '11.0.0',
        'bun --version' => Process::result(exitCode: 127),
        'npm install' => 'ok',
        'npm run build' => 'ok',
    ]);

    $this->artisan('pixelnime:install-front')
        ->expectsOutputToContain('Seul npm est installé')
        ->assertSuccessful();

    Process::assertRan('npm install');
    Process::assertRan('npm run build');
});

it('fails without installing anything when the requested package manager is missing', function () {
    Process::fake([
        'npm --version' => '11.0.0',
        'bun --version' => Process::result(exitCode: 127),
    ]);

    $this->artisan('pixelnime:install-front', ['--with' => 'bun'])
        ->expectsOutputToContain("bun n'est pas installé sur cette machine.")
        ->assertFailed();

    Process::assertDidntRun('bun install');
});

it('rejects a package manager it does not support', function () {
    Process::fake();

    $this->artisan('pixelnime:install-front', ['--with' => 'yarn'])
        ->expectsOutputToContain('Gestionnaire inconnu « yarn »')
        ->assertFailed();

    Process::assertNothingRan();
});

it('stops before building when the install fails', function () {
    Process::fake([
        'npm --version' => '11.0.0',
        'bun --version' => '1.3.0',
        'npm install' => Process::result(exitCode: 1),
    ]);

    $this->artisan('pixelnime:install-front', ['--with' => 'npm'])
        ->expectsOutputToContain('« npm install » a échoué.')
        ->assertFailed();

    Process::assertDidntRun('npm run build');
});

it('removes the Bun lock file when npm is chosen so the dev command runs npm', function () {
    $projectPath = storage_path('framework/testing/install-front');
    File::ensureDirectoryExists($projectPath);
    File::put("{$projectPath}/bun.lock", '{}');
    File::put("{$projectPath}/package-lock.json", '{}');
    app()->setBasePath($projectPath);
    Process::fake([
        'npm --version' => '11.0.0',
        'bun --version' => '1.3.0',
        'npm install' => 'ok',
        'npm run build' => 'ok',
    ]);

    $this->artisan('pixelnime:install-front', ['--with' => 'npm'])->assertSuccessful();

    expect(File::exists("{$projectPath}/bun.lock"))->toBeFalse()
        ->and(File::exists("{$projectPath}/package-lock.json"))->toBeTrue();

    File::deleteDirectory($projectPath);
});
