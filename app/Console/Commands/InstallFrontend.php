<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

use function Laravel\Prompts\select;

#[Signature('pixelnime:install-front
    {--with= : Gestionnaire de paquets à utiliser sans poser la question (npm ou bun)}')]
#[Description('Installe les dépendances JS et compile les assets, avec npm ou Bun au choix')]
class InstallFrontend extends Command
{
    /**
     * Package managers that can install the project, with the label shown to the player.
     *
     * @var array<string, string>
     */
    private const array PACKAGE_MANAGERS = [
        'npm' => 'npm (fourni avec Node.js)',
        'bun' => 'Bun',
    ];

    /**
     * Lock files that make `php artisan dev` run Bun instead of npm.
     *
     * @var list<string>
     */
    private const array BUN_LOCK_FILES = ['bun.lock', 'bun.lockb'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $packageManager = $this->choosePackageManager();

        if ($packageManager === null) {
            return self::FAILURE;
        }

        if ($packageManager === 'npm') {
            $this->removeBunLockFiles();
        }

        foreach (["{$packageManager} install", "{$packageManager} run build"] as $command) {
            $this->components->info("Lancement de « {$command} »");

            $result = Process::path(base_path())
                ->forever()
                ->run($command, fn (string $type, string $output) => $this->output->write($output));

            if ($result->failed()) {
                $this->components->error("« {$command} » a échoué.");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Get the package manager given as option, or ask for it when several are installed.
     */
    private function choosePackageManager(): ?string
    {
        $requested = $this->option('with');

        if ($requested !== null && ! array_key_exists($requested, self::PACKAGE_MANAGERS)) {
            $this->components->error("Gestionnaire inconnu « {$requested} » : choisis npm ou bun.");

            return null;
        }

        $installed = array_filter(
            self::PACKAGE_MANAGERS,
            fn (string $label, string $packageManager): bool => $this->isInstalled($packageManager),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($requested !== null) {
            if (! array_key_exists($requested, $installed)) {
                $this->components->error("{$requested} n'est pas installé sur cette machine.");

                return null;
            }

            return $requested;
        }

        if ($installed === []) {
            $this->components->error('Ni npm ni Bun n\'est installé : installe Node.js (https://nodejs.org) puis relance la commande.');

            return null;
        }

        if (count($installed) === 1) {
            $packageManager = array_key_first($installed);
            $this->components->info("Seul {$packageManager} est installé : il sera utilisé.");

            return $packageManager;
        }

        return (string) select(
            label: 'Avec quel gestionnaire de paquets installer les dépendances JS ?',
            options: $installed,
            default: 'npm',
        );
    }

    private function isInstalled(string $packageManager): bool
    {
        return Process::path(base_path())->run("{$packageManager} --version")->successful();
    }

    /**
     * Remove the Bun lock files left by an earlier install, so `php artisan dev` runs npm as chosen.
     */
    private function removeBunLockFiles(): void
    {
        foreach (self::BUN_LOCK_FILES as $lockFile) {
            if (File::exists(base_path($lockFile))) {
                File::delete(base_path($lockFile));
                $this->components->info("{$lockFile} supprimé : `composer run dev` utilisera npm.");
            }
        }
    }
}
