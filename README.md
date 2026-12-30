# ADINAKOHO

ADINAKOHO est une application Laravel pour publier des événements, diffuser des directs et partager des replays. L’interface publique propose la recherche et le filtrage d’événements, un lecteur YouTube ou LiveKit, des commentaires, des réactions et une liste de replays YouTube. Une administration protégée permet de gérer les événements, leur visibilité et la modération.

## Fonctionnalités disponibles

- Pages publiques pour les événements à venir, en cours et terminés, avec recherche, filtres, fiches et images de couverture.
- Deux sources de direct sélectionnables par événement : une URL YouTube intégrée ou le studio navigateur LiveKit.
- Diffusion LiveKit audio/vidéo depuis le navigateur de l’administrateur. Le serveur Laravel délivre des jetons à durée limitée; les spectateurs ont un accès d’écoute et de lecture sans droit de publication.
- Commentaires publics avec pseudonyme, réactions, signalement, limitation de débit et outils de modération (masquage et blocage).
- Replays YouTube saisis dans l’administration et affichés dans la page dédiée. Le projet ne réalise pas l’enregistrement ou l’hébergement de replays LiveKit.
- Interface web installable (manifest, icônes, page hors ligne et cache des ressources compilées). Cela ne constitue pas une application Android native.
- Reverb peut transmettre les mises à jour en temps réel; les appels HTTP de rafraîchissement restent disponibles en cas d’indisponibilité de la diffusion temps réel.

## Prérequis

- Windows 10/11 et XAMPP avec Apache et MySQL/MariaDB.
- PHP 8.2 ou plus, avec les extensions Laravel requises (notamment `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `ctype`, `curl` et `bcmath`). Utiliser la même version PHP dans le terminal et dans Apache.
- Composer 2, Node.js et npm.
- Un compte LiveKit Cloud pour utiliser la source LiveKit. La source YouTube ne requiert pas de compte LiveKit.
- Redis seulement si les paramètres de file d’attente et de cache restent réglés sur Redis. En local, ils peuvent être remplacés par les pilotes `database` et `file` indiqués ci-dessous.

## Installation locale sous Windows avec XAMPP

Ouvrir PowerShell dans le dossier du projet. Vérifier que les exécutables PHP, Composer, Node et npm sont accessibles; si nécessaire, ajouter temporairement le dossier PHP de XAMPP au `PATH` de ce terminal.

```powershell
php -v
composer --version
node --version
npm --version
```

1. Démarrer MySQL depuis le panneau de contrôle XAMPP. Dans phpMyAdmin (`http://localhost/phpmyadmin`), créer une base vide nommée `adinakoho`, avec le jeu de caractères `utf8mb4`.
2. Installer les dépendances et créer le fichier local de configuration :

   ```powershell
   composer install
   Copy-Item .env.example .env
   ```

   Si `.env` existe déjà, conservez-le et modifiez-le au lieu de l’écraser. `.env` est exclu de Git.
3. Dans `.env`, régler au minimum les paramètres locaux suivants, ainsi que le nom d’utilisateur et le mot de passe MySQL configurés dans XAMPP :

   ```dotenv
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000
   APP_KEY=

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=adinakoho
   DB_USERNAME=VOTRE_UTILISATEUR_MYSQL_LOCAL
   DB_PASSWORD=VOTRE_MOT_DE_PASSE_MYSQL_LOCAL

   SESSION_SECURE_COOKIE=false
   CACHE_STORE=file
   QUEUE_CONNECTION=database
   ```

   Ces valeurs d’exemple ne sont pas des identifiants. Garder `APP_DEBUG=true` uniquement en local. Pour Redis, conserver `CACHE_STORE=redis` et `QUEUE_CONNECTION=redis` et démarrer/configurer Redis.
4. Générer la clé d’application uniquement pour une nouvelle installation sans clé existante, puis appliquer les migrations :

   ```powershell
   php artisan key:generate
   php artisan migrate
   php artisan storage:link
   ```

   La commande `migrate` crée ou met à jour les tables de la base configurée dans `.env`; vérifiez cette cible avant de la lancer. Ne pas utiliser `migrate:fresh` ni `db:wipe` sur une base contenant des données.
5. Installer les dépendances front-end et compiler les fichiers :

   ```powershell
   npm.cmd install
   npm.cmd run build
   ```

6. Créer le compte administrateur initial de façon interactive, puis lancer le serveur local :

   ```powershell
   php artisan adinakoho:admin
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Ouvrir `http://127.0.0.1:8000`. La commande administrateur demande le nom, l’adresse e-mail et un mot de passe d’au moins 12 caractères, avec lettres minuscules, majuscules et chiffres. Il n’existe pas d’inscription administrateur publique. Connexion : `/admin/connexion`.

Pour servir l’application avec Apache XAMPP, le `DocumentRoot` du VirtualHost doit viser le sous-dossier `public` du projet, et Apache doit autoriser les règles `.htaccess` (mod_rewrite et `AllowOverride All`). Ne pas exposer la racine du dépôt comme racine web. Le serveur intégré Laravel ci-dessus est une solution de développement locale.

### Reverb en développement (facultatif)

Le rafraîchissement HTTP est disponible sans serveur Reverb. Pour les mises à jour WebSocket, régler `BROADCAST_CONNECTION=reverb`, définir des valeurs locales cohérentes pour `REVERB_APP_ID`, `REVERB_APP_KEY` et `REVERB_APP_SECRET`, puis lancer dans un second terminal :

```powershell
php artisan reverb:start
```

Configurer aussi `REVERB_HOST`, `REVERB_PORT` et `REVERB_SCHEME` selon l’adresse utilisée par le navigateur. Les paramètres `VITE_REVERB_*` sont incorporés lors de la compilation Vite : relancer `npm.cmd run build` après leur modification. Ne pas utiliser d’identifiants Reverb de production dans une compilation locale publique.

## Configuration LiveKit Cloud

Créer ou sélectionner un projet LiveKit Cloud et récupérer son URL de connexion, son URL d’API HTTPS, sa clé API et son secret API depuis le tableau de bord LiveKit. Les quatre variables ci-dessous sont toutes requises. `LIVEKIT_API_SECRET` doit contenir au moins 32 caractères. Ne pas préfixer ces variables avec `VITE_` : le secret API est utilisé uniquement côté serveur Laravel.

```dotenv
LIVEKIT_URL=wss://VOTRE_PROJET.livekit.cloud
LIVEKIT_API_URL=https://VOTRE_API_LIVEKIT
LIVEKIT_API_KEY=VOTRE_CLE_API
LIVEKIT_API_SECRET=VOTRE_SECRET_API
```

Remplacer chaque valeur par celle du projet LiveKit Cloud; les exemples ci-dessus sont des espaces réservés, pas des clés. Après un changement d’environnement mis en cache, exécuter `php artisan config:clear`.

Dans l’administration, créer/modifier un événement, choisir la source LiveKit et ouvrir le Studio LiveKit. Le navigateur de diffusion doit autoriser caméra et microphone. Le direct est marqué actif après confirmation de la présence du diffuseur et de ses pistes audio et vidéo par l’API LiveKit. Lorsqu’on arrête le studio, la salle est fermée. Les spectateurs obtiennent un jeton de lecture temporaire sans capacité de publier. LiveKit Cloud gère le transport média; aucun serveur MediaMTX local n’est requis ou lancé par cette application.

## Base de données et fichiers

MySQL/MariaDB stocke les utilisateurs administrateurs, événements, commentaires, signalements, blocages et réactions. Les migrations versionnées dans `database/migrations` créent et font évoluer le schéma. Les images de couverture sont stockées sur le disque Laravel `public`; en local, `php artisan storage:link` rend ce stockage accessible sous `/storage`.

Avant toute migration sur une instance qui contient des données, sauvegarder la base et confirmer les paramètres `DB_*` de l’instance visée. Pour un déploiement, prévoir aussi un stockage persistant pour les couvertures et appliquer les migrations depuis une procédure de déploiement maîtrisée.

## Tests et compilation

Les tests PHPUnit/Laravel et Node sont définis dans le dépôt. La configuration PHPUnit force SQLite en mémoire, les sessions et le cache en mémoire, une file synchrone et la diffusion désactivée; elle n’utilise donc pas la base MySQL locale pour ces tests.

```powershell
php artisan test
npm.cmd run test:js
npm.cmd run build
```

Les tests automatisés couvrent notamment l’accès administrateur, les événements publics, les URLs YouTube, les interactions, les en-têtes de sécurité, la sélection de couvertures et les droits des jetons LiveKit. Ils ne valident pas la qualité d’un flux réel, la caméra/microphone d’un appareil, la connectivité d’un projet LiveKit Cloud ni un déploiement HTTPS. Aucune exécution de tests ou de compilation n’est déclarée par ce README.

`npm.cmd run dev` lance Vite en mode développement avec rechargement des ressources front-end. `npm.cmd run build` produit les ressources de production dans `public/build`.

## Préparer HTTPS et l’usage mobile

Le navigateur exige HTTPS (ou `localhost`) pour accéder à la caméra et au microphone. `127.0.0.1` convient aux essais sur le même ordinateur, mais une adresse LAN ouverte depuis un téléphone n’est pas un contexte sécurisé. Avant l’usage mobile ou public :

- déployer derrière un domaine et un certificat TLS valide, régler `APP_URL` en HTTPS et `SESSION_SECURE_COOKIE=true`;
- servir Laravel depuis `public`, protéger `.env` et les autres fichiers du dépôt, désactiver `APP_DEBUG` et créer une `APP_KEY` propre à l’environnement;
- exposer les WebSockets Reverb en WSS si Reverb est utilisé et configurer ses hôtes/ports/proxies pour le domaine;
- vérifier les règles réseau sortantes et les domaines LiveKit Cloud accessibles aux navigateurs, notamment depuis les réseaux mobiles et d’entreprise;
- vérifier sur téléphone les permissions caméra/micro, la lecture audio, le basculement de caméra et la reconnexion. Une connexion mobile nécessite également un service LiveKit joignable en HTTPS/WSS et ses transports médias compatibles avec le réseau concerné.

Le dépôt contient un manifeste web et un service worker minimal. L’installation PWA et les parcours mobiles n’ont pas été validés sur un domaine HTTPS ni sur un appareil physique. Aucun APK/TWA n’est fourni.

## Commandes administrateur utiles

```powershell
php artisan adinakoho:admin
php artisan adinakoho:admin --check
php artisan adinakoho:admin --reset-password
```

Sans option, la commande cree le compte initial seulement si aucun compte correspondant ni administrateur n'existe. Un compte existant reste inchange; une adresse appartenant a un utilisateur non administrateur est refusee. `--check` affiche l'etat du schema et de la configuration sans afficher d'adresse ni de donnee d'authentification. `--reset-password` demande l'adresse, une confirmation explicite et le nouveau mot de passe deux fois. Never pass a password as a command-line argument.

### Deployment authentication checks

On EthioDeploy, set `AUTH_GUARD=web` and `AUTH_MODEL=App\Models\User` (or confirm these defaults), deploy the code, then clear/rebuild Laravel's configuration cache. In the production application terminal, run `php artisan adinakoho:admin --check`. It reports whether the required schema exists, whether the web guard/provider/model match, whether any administrator exists, and whether the registry points to one. It does not print an email or authentication data.

If the schema is missing, back up the production database and apply the versioned migrations with `php artisan migrate --force`. This evolves the schema and preserves existing rows; review migration output and the deployment's current migration state first. Run `--check` again. Run `php artisan adinakoho:admin` only when no administrator exists. If an existing administrator needs a password change, use `php artisan adinakoho:admin --reset-password`; it asks for the exact admin email and an explicit confirmation. Never pass a password as a command-line argument.

Do not upload a full local database dump to production. The two local events can later be moved through a reviewed, targeted export/import of event fields and required relations, with a production backup and slug collision checks. Prefer creating them through the production admin UI when practical; do not overwrite production events.

### EthioDeploy temporary administrator setup

Laravel's MySQL connection accepts EthioDeploy's `URL_DATABASE` value directly. The EthioDeploy Root Directory must be the repository root containing `artisan`, `composer.json` and `public/`; Laravel serves requests through `public/index.php`. EthioDeploy's Laravel runtime configures nginx with `public/` as the web root and caches routes when a container starts. The temporary setup endpoint accepts **POST only** at `/admin/setup`, requires an `ADMIN_SETUP_TOKEN` of at least 32 characters, and is limited to three attempts per minute. Set the token only in the production project's encrypted environment settings. After changing environment variables or route code, redeploy so EthioDeploy rebuilds its config and route caches. If using a custom start command, run `php artisan route:clear` and `php artisan config:clear` before `ethiodeploy-start`. Verify registration with `php artisan route:list --path=admin/setup`. Send JSON with `action=create`, `name`, `email`, `password`, and `password_confirmation` to create the first admin. Send `action=reset`, the existing admin `email`, `confirm_reset=true`, `password`, and `password_confirmation` to reset that admin only. Laravel's web CSRF protection remains enabled; submit a valid CSRF token and session along with the setup token in `X-Admin-Setup-Token`. Remove `ADMIN_SETUP_TOKEN` from EthioDeploy immediately after success and redeploy; this is the exact deactivation step. The endpoint verifies the existing schema before writing and never runs migrations or creates duplicate administrators.
