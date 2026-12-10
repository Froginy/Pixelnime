# Pixelnime

**Pixelnime** est un jeu web où l'on doit deviner un personnage d'anime caché derrière une image pixelisée. On a 5 essais. À chaque mauvaise réponse, l'image devient un peu plus nette. À la fin de la partie, gagnée ou perdue, elle s'affiche en pleine qualité avec le nom du personnage.

Le jeu se joue sans compte : chaque visiteur est reconnu grâce à un cookie anonyme, ce qui lui permet de reprendre une partie en cours et de garder sa série de victoires.

Application **Laravel 13**, **Livewire 4** et **Tailwind CSS 4**. Les personnages et leurs images viennent de l'API publique [AniList](https://anilist.co).

---

## 1. Installer le projet en local

### Prérequis

| Outil | Version | Vérifier avec |
|---|---|---|
| PHP | 8.3 ou plus, avec les extensions `gd` et `pdo_sqlite` | `php -v` et `php -m` |
| Composer | 2.x | `composer -V` |
| Node.js | 22.18 ou plus (ou 24.11 ou plus) | `node -v` |
| Un gestionnaire de paquets JS | npm (fourni avec Node.js), ou au choix pnpm, Yarn ou Bun | `npm -v` |
| Git | | `git --version` |

Il faut aussi une **connexion internet** pendant l'installation, pour télécharger les personnages depuis AniList.

Aucun serveur de base de données n'est nécessaire : le projet utilise **SQLite**, c'est-à-dire un simple fichier créé automatiquement.

> Sur macOS ou Windows, [Laravel Herd](https://herd.laravel.com) installe PHP, Composer et Node.js en une fois.

### Installation

```bash
git clone https://github.com/Froginy/Pixelnime.git
cd Pixelnime
composer run setup
```

`composer run setup` fait tout, dans cet ordre :

1. installe les dépendances PHP (`composer install`) ;
2. crée le fichier `.env` à partir de `.env.example` ;
3. génère la clé de l'application ;
4. **détecte Node.js et les gestionnaires de paquets installés** (npm, pnpm, Yarn, Bun) et affiche leurs versions, **demande lequel utiliser** s'il y en a plusieurs, puis installe les dépendances JS et compile le CSS et le JS (`install` puis `run build`). Il s'arrête avec un message clair si Node.js manque ou est trop ancien ;
5. crée la base SQLite (`database/database.sqlite`) et ses tables ;
6. crée le lien `public/storage`, qui sert les couvertures des animes ;
7. **importe un jeu de personnages depuis AniList** (environ 300 personnages sur une trentaine d'animes, en 2 à 3 minutes).

> La base de données, les images et le fichier `.env` ne sont pas versionnés : toute personne qui clone le projet doit lancer cette étape.

### Lancer le site

```bash
php artisan serve
```

Puis ouvrir **http://localhost:8000**. Le site est jouable tout de suite.

### Problèmes fréquents

| Symptôme | Solution |
|---|---|
| `ext-gd` ou `pdo_sqlite` manquant pendant `composer install` | Activer l'extension dans le `php.ini` (ligne `extension=gd` ou `extension=pdo_sqlite`), puis relancer `composer run setup`. |
| L'import s'arrête sur une erreur réseau ou « Too Many Requests » | AniList limite le nombre de requêtes. Attendre une minute, puis relancer `php artisan pixelnime:import --quick`. Les personnages déjà importés sont conservés. |
| La page affiche « Aucun personnage n'est encore importé » | L'import n'a pas eu lieu : lancer `php artisan pixelnime:import --quick`. |
| Erreur « Unable to locate file in Vite manifest » | Les assets ne sont pas compilés : lancer `php artisan pixelnime:install-front`. |
| Le port 8000 est déjà utilisé | `php artisan serve --port=8080`, puis ouvrir http://localhost:8080. |

---

## 2. Le concept

Le principe s'inspire des jeux quotidiens à la Wordle : une partie courte, un résultat qu'on peut partager, et un nouveau défi chaque jour.

1. Une image de personnage s'affiche, très pixelisée (8 pixels de large au premier essai).
2. Le joueur tape un nom. Des suggestions apparaissent et il en choisit une.
3. Le jeu répond dans la « chatbox » :
   - 🟩 **Félicitations !** : c'est le bon personnage, la partie est gagnée ;
   - 🟧 **Faux… mais c'est le bon anime !** : le personnage vient du même anime ;
   - 🟥 **Faux !** : ni le bon personnage, ni le bon anime.
4. À chaque erreur, l'image devient plus nette (8, 12, 20, 32 puis 56 pixels de large).
5. Après 5 erreurs, la partie est perdue et la réponse s'affiche.

---

## 3. Fonctionnalités

### Modes de jeu

- **Daily** : un seul personnage par jour, le même pour tout le monde. Une seule partie par jour et par joueur. Un compte à rebours indique quand arrive le prochain. Le personnage est choisi parmi les plus connus et ne revient pas avant un an.
- **Mode infini par difficulté** : les parties s'enchaînent avec le bouton « Personnage suivant ». On choisit Facile, Moyen, Difficile ou Toutes. Les 30 derniers personnages joués sont évités, pour limiter les répétitions.
- **Mode infini par anime** : on choisit un ou plusieurs animes dans un catalogue (avec recherche par titre et filtre par difficulté), et seuls leurs personnages tombent.

### Pendant une partie

- **Recherche tolérante** : on peut chercher par nom, par surnom (alias AniList) ou par titre d'anime. Les accents, les majuscules et l'ordre des mots sont ignorés : « luffy monkey » trouve « Monkey D. Luffy ». En mode anime, les personnages des animes choisis sont suggérés en premier. Après une réponse 🟧, ce sont ceux du bon anime qui remontent en tête.
- **Indice** : après 2 erreurs, le joueur peut révéler les initiales du personnage (une fois par partie).
- **Abandon** : on peut abandonner à tout moment (avec confirmation) pour voir la réponse.
- **Partage du résultat** : un bouton copie un résumé à coller où l'on veut, sans dévoiler la réponse :
  ```
  Pixelnime 10/12 — 3/5
  🟥🟧🟩
  ```
- **Reprise** : en quittant puis en revenant sur la page, on retrouve sa partie en cours.

### Autour du jeu

- **Série de victoires** en mode infini, affichée en haut de la page.
- **« Hier, c'était : »** : la page d'accueil révèle le personnage du Daily de la veille.
- **Mode jour / mode nuit**, mémorisé pendant la session.
- **Difficulté calculée selon la popularité** sur AniList : les 15 % de personnages les plus populaires sont Faciles, les 35 % suivants Moyens, et le reste Difficile. Les animes sont classés de la même façon.

### Anti-triche

Les images sont stockées dans `storage/app/private`, un dossier inaccessible depuis le navigateur. Elles ne sont servies que par un contrôleur qui vérifie que la partie appartient bien au joueur, et qui décide lui-même du niveau de netteté selon l'avancement de la partie. Le nom du personnage n'est jamais envoyé au navigateur avant la fin de la partie, et l'image nette du Daily n'est disponible qu'une fois la journée terminée.

---

## 4. Organisation du code

| Dossier / fichier | Rôle |
|---|---|
| `routes/web.php` | Les 4 pages du site et les 2 routes qui servent les images. |
| `resources/views/pages/⚡*.blade.php` | Les pages (accueil, daily, infini, animes), sous forme de composants Livewire. |
| `resources/views/components/⚡game-board.blade.php` | Le plateau de jeu : image, recherche, chatbox, indice, abandon, partage. |
| `resources/views/components/ui/` | Les composants visuels réutilisables (fenêtre, bouton, bulle…). |
| `app/Models/` | `Anime`, `Character`, `Game` (une partie) et `DailyChallenge` (le personnage d'un jour). |
| `app/Services/ImagePixelator.php` | Pixelise les images avec GD et garde le résultat en cache. |
| `app/Services/AniListClient.php` | Appels à l'API GraphQL d'AniList. |
| `app/Console/Commands/ImportCharacters.php` | La commande d'import `pixelnime:import`. |
| `app/Http/Middleware/EnsurePlayerCookie.php` | Donne un identifiant anonyme à chaque visiteur. |
| `tests/` | Les tests automatisés (Pest). |

> **Le ⚡ dans les noms de fichiers** est la convention de Livewire 4 pour un composant « mono-fichier » : la classe PHP et le template HTML sont dans le même fichier. Il n'apparaît pas dans le nom utilisé dans le code (`<livewire:game-board />`, `pages::daily`).

---

## 5. Commandes utiles

### Import complet des personnages

L'installation ne fait qu'un import rapide. Pour avoir tout le catalogue :

```bash
php artisan pixelnime:import
```

Cette commande importe les 300 personnages les plus populaires, qui déterminent les animes du jeu (environ 130), puis complète chaque anime avec jusqu'à 80 personnages. On obtient environ 3 200 personnages. Il faut compter une vingtaine de minutes à cause de la limite de requêtes d'AniList.

Autres options :

```bash
php artisan pixelnime:import --quick                      # import rapide (celui du setup)
php artisan pixelnime:import --anime="Gachiakuta"         # ajoute un anime précis
php artisan pixelnime:import --anime="Gachiakuta" --per-anime=200 --min-favourites=1   # avec tous ses personnages
```

La commande peut être relancée sans risque : elle met à jour les personnages existants et recalcule les difficultés.

### Développement avec rechargement automatique

```bash
composer run dev
```

Lance en même temps le serveur, Vite (le CSS et le JS se rechargent à chaque modification), la file d'attente et les logs.

> `composer run dev` utilise le gestionnaire choisi pendant l'installation : Laravel le reconnaît grâce à son fichier de verrouillage (`pnpm-lock.yaml`, `yarn.lock`, `bun.lock`), et utilise npm s'il n'y en a aucun. Pour changer de gestionnaire, relancer `php artisan pixelnime:install-front`, ou `php artisan pixelnime:install-front --with=pnpm` (`npm`, `yarn`, `bun`) pour ne pas avoir de question.
>
> Le seul fichier de verrouillage versionné est `package-lock.json` : ceux de pnpm, Yarn et Bun restent locaux et sont ignorés par Git. Pour ajouter une dépendance JS, utiliser `npm install <paquet>` afin de le garder à jour.

### Tests

```bash
php artisan test     # les tests uniquement
composer test        # le formatage (Pint), l'analyse statique (Larastan) puis les tests
```

### Après un `git pull`

Si quelqu'un a ajouté des migrations ou des dépendances :

```bash
composer install
php artisan migrate
php artisan pixelnime:install-front
```
