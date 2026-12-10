<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

use function Laravel\Prompts\select;

#[Signature('pixelnime:install-front
    {--with= : Gestionnaire de paquets à utiliser sans poser la question (npm, pnpm, yarn ou bun)}')]
#[Description('Détecte les gestionnaires de paquets JS installés, demande lequel utiliser, puis installe les dépendances et compile les assets')]
class InstallFrontend extends Command
{
    /**
     * Package managers supported by `php artisan dev`, with their display name.
     *
     * @var array<string, string>
     */
    private const array PACKAGE_MANAGERS = [
        'npm' => 'npm',
        'pnpm' => 'pnpm',
        'yarn' => 'Yarn',
        'bun' => 'Bun',
    ];

    /**
     * Lock files that make `php artisan dev` use a package manager other than npm, its default.
     *
     * @var array<string, list<string>>
     */
    private const array DETECTED_LOCK_FILES = [
        'pnpm' => ['pnpm-lock.yaml'],
        'yarn' => ['yarn.lock'],
        'bun' => ['bun.lock', 'bun.lockb'],
    ];

    /**
     * Oldest Node.js version able to build the assets (required by vite-plus).
     */
    private const string MINIMUM_NODE_VERSION = '22.18.0';

    /**
     * Environment given to every package manager process, so Corepack never waits for an answer.
     *
     * @var array<string, string>
     */
    private const array ENVIRONMENT = ['COREPACK_ENABLE_DOWNLOAD_PROMPT' => '0'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $versions = $this->detectVersions();
        $this->showDetectedTools($versions);

        $packageManager = $this->choosePackageManager(array_filter($versions));

        if ($packageManager === null) {
            return self::FAILURE;
        }

        if ($packageManager !== 'bun' && ! $this->hasSupportedNode($versions['node'])) {
            return self::FAILURE;
        }

        $this->removeOtherLockFiles($packageManager);

        if ($packageManager === 'yarn' && version_compare((string) $versions['yarn'], '2', '>=')) {
            $this->useNodeModulesWithYarn();
        }

        foreach (["{$packageManager} install", "{$packageManager} run build"] as $command) {
            $this->components->info("Lancement de « {$command} »");

            $result = Process::path(base_path())
                ->env(self::ENVIRONMENT)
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
     * Get the version of Node.js and of each package manager, or null when it is not installed.
     *
     * @return array{node: ?string, npm: ?string, pnpm: ?string, yarn: ?string, bun: ?string}
     */
    private function detectVersions(): array
    {
        $versions = [];

        foreach (['node', ...array_keys(self::PACKAGE_MANAGERS)] as $tool) {
            $result = Process::path(base_path())
                ->env(self::ENVIRONMENT)
                ->timeout(30)
                ->run("{$tool} --version");

            $versions[$tool] = $result->successful() ? ltrim(trim($result->output()), 'v') : null;
        }

        /** @var array{node: ?string, npm: ?string, pnpm: ?string, yarn: ?string, bun: ?string} $versions */
        return $versions;
    }

    /**
     * @param  array<string, ?string>  $versions
     */
    private function showDetectedTools(array $versions): void
    {
        $this->components->info('Outils JS détectés sur cette machine');

        foreach ($versions as $tool => $version) {
            $this->components->twoColumnDetail(
                self::PACKAGE_MANAGERS[$tool] ?? 'Node.js',
                $version === null ? '<fg=gray>non installé</>' : "<fg=green>{$version}</>",
            );
        }

        $this->newLine();
    }

    /**
     * Get the package manager given as option, or ask for it when several are installed.
     *
     * @param  array<string, string>  $installedVersions
     */
    private function choosePackageManager(array $installedVersions): ?string
    {
        $requested = $this->option('with');
        $installed = array_intersect_key(self::PACKAGE_MANAGERS, $installedVersions);

        if ($requested !== null) {
            if (! array_key_exists($requested, self::PACKAGE_MANAGERS)) {
                $this->components->error("Gestionnaire inconnu « {$requested} » : choisis npm, pnpm, yarn ou bun.");

                return null;
            }

            if (! array_key_exists($requested, $installed)) {
                $this->components->error("{$requested} n'est pas installé sur cette machine.");

                return null;
            }

            return $requested;
        }

        if ($installed === []) {
            $this->components->error('Aucun gestionnaire de paquets JS trouvé : installe Node.js (https://nodejs.org), qui fournit npm, puis relance la commande.');

            return null;
        }

        if (count($installed) === 1) {
            $packageManager = array_key_first($installed);
            $this->components->info('Seul '.self::PACKAGE_MANAGERS[$packageManager].' est installé : il sera utilisé.');

            return $packageManager;
        }

        $options = [];

        foreach ($installed as $packageManager => $name) {
            $options[$packageManager] = "{$name} {$installedVersions[$packageManager]}";
        }

        return (string) select(
            label: 'Avec quel gestionnaire de paquets installer les dépendances JS ?',
            options: $options,
            default: array_key_exists('npm', $options) ? 'npm' : array_key_first($options),
        );
    }

    private function hasSupportedNode(?string $nodeVersion): bool
    {
        if ($nodeVersion === null) {
            $this->components->error('Node.js est introuvable : installe Node.js '.self::MINIMUM_NODE_VERSION.' ou plus (https://nodejs.org).');

            return false;
        }

        if (version_compare($nodeVersion, self::MINIMUM_NODE_VERSION, '<')) {
            $this->components->error("Node.js {$nodeVersion} est trop ancien : il faut la version ".self::MINIMUM_NODE_VERSION.' ou plus (https://nodejs.org).');

            return false;
        }

        return true;
    }

    /**
     * Remove the lock files left by another package manager, so `php artisan dev` uses the chosen one.
     */
    private function removeOtherLockFiles(string $packageManager): void
    {
        foreach (self::DETECTED_LOCK_FILES as $owner => $lockFiles) {
            if ($owner === $packageManager) {
                continue;
            }

            foreach ($lockFiles as $lockFile) {
                if (File::exists(base_path($lockFile))) {
                    File::delete(base_path($lockFile));
                    $this->components->info("{$lockFile} supprimé : `composer run dev` utilisera {$packageManager}.");
                }
            }
        }
    }

    /**
     * Make Yarn 2+ install a classic node_modules folder, which Vite and the Laravel plugin need.
     */
    private function useNodeModulesWithYarn(): void
    {
        $configPath = base_path('.yarnrc.yml');
        $config = File::exists($configPath) ? File::get($configPath) : '';

        if (! str_contains($config, 'nodeLinker:')) {
            File::append($configPath, "nodeLinker: node-modules\n");
        }
    }
}
