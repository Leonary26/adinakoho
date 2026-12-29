# ADIN’AKOHO

Plateforme Laravel 12 pour les événements publics légaux et non violents, avec diffusion navigateur WebRTC auto-hébergée par MediaMTX, chat, réactions, modération et replays fMP4 conservés sur le serveur.

## Démarrage Windows / XAMPP

Le dossier `runtime/mediamtx` est réservé au binaire local ignoré par Git. MediaMTX v1.23.0 Windows x64 a été téléchargé depuis la release officielle et son archive vérifiée par SHA-256 (`4bd2a2d5347c9644faa1479aacfb6bd7d376870f4b27a60de829ac8d3c5a1534`). Sur ce poste, Windows Application Control a bloqué l’exécution de `mediamtx.exe`; le script le signale et lance les autres services. Il faut faire autoriser ce binaire officiel par l’administrateur Windows avant de pouvoir tester ou diffuser.

Dans PowerShell, depuis ce dossier :

```powershell
powershell.exe -ExecutionPolicy RemoteSigned -NoProfile -File .\demarrer-adinakoho.ps1
```

Arrêt des processus démarrés par le script :

```powershell
powershell.exe -ExecutionPolicy RemoteSigned -NoProfile -File .\arreter-adinakoho.ps1
```

Le script vérifie les ports avant de lancer MediaMTX (8889/TCP, 8189/UDP, 9996/TCP, 9997/TCP), Laravel (8000) et Reverb. L’API MediaMTX est liée exclusivement à `127.0.0.1:9997`. Les journaux sont dans `storage/logs` (`*.err.log`, `*.out.log`, et `mediamtx.log`). Les processus déjà actifs sont détectés; un port occupé par un autre programme provoque un avertissement/arrêt au lieu d’un doublon.

## Configuration

- PHP 8.5, Composer, Node/npm, MySQL, Redis si les queues/cache sont réglés sur Redis.
- Garder `.env` et `APP_KEY` actuels. Ne pas exécuter `key:generate` si une clé existe.
- Base MySQL attendue : `adinakoho` sur `127.0.0.1:3306`. Vérifier la cible avec `php artisan db:show` avant toute migration.
- Les variables vidéo optionnelles sont `MEDIAMTX_API_URL`, `MEDIAMTX_PLAYBACK_URL` et `MEDIAMTX_PUBLIC_URL`. Par défaut elles pointent sur `127.0.0.1`; pour un téléphone ou d’autres visiteurs, remplacer `MEDIAMTX_PUBLIC_URL` par une adresse réellement joignable depuis ces appareils. Ne pas publier une adresse de loopback comme adresse publique.
- `config/mediamtx/mediamtx.yml` autorise uniquement l’auth HTTP Laravel pour les opérations MediaMTX. Le callback local est `/mediamtx/auth`; les jetons de publication sont HMAC, liés à un seul événement/action/chemin et expirent après cinq minutes. Les visiteurs ne peuvent publier. La lecture est accordée uniquement au chemin dont le direct est prêt; un replay n’est lisible que lorsqu’il est publié.
- Reverb continue à porter les événements de chat et réactions.

Une migration additive ajoute les colonnes de chemin média et de métadonnées du replay. Aucune ancienne colonne Cloudflare n’est supprimée et aucune donnée historique n’est effacée. Exécuter seulement les migrations normales après vérification de la base cible :

```powershell
php artisan migrate --force
```

Ne jamais utiliser `migrate:fresh` ou `db:wipe` sur la base de l’application.

## Diffusion et replays

L’administration récupère un jeton temporaire après authentification, ouvre l’aperçu caméra/micro et publie via la classe WHIP officielle MediaMTX. Le lecteur public utilise la classe WHEP officielle. Le badge En direct est affiché après confirmation de la source prête par l’API locale, pas après le simple clic sur le bouton.

MediaMTX enregistre lui-même des segments fMP4 dans `storage/app/mediamtx-recordings`, rangés par chemin d’événement et retenus 30 jours. Après l’arrêt du direct, l’administration synchronise la liste Playback et vérifie qu’une durée exploitable et des fichiers sont présents avant de publier/masquer le replay. Le navigateur ne stocke pas le replay en mémoire et n’envoie pas de fichier TUS.

La fermeture du panneau de diffusion arrête le publisher navigateur; l’endpoint Laravel ferme l’accès public et refuse les nouvelles publications. Si le navigateur ou le réseau disparaît sans arrêt normal, MediaMTX ferme la session à l’expiration de son jeton (cinq minutes au plus).

## HTTPS, mobile et Internet

Les navigateurs exigent un contexte sécurisé (HTTPS ou `localhost`) pour la caméra et le microphone. Le serveur de développement Laravel et la configuration locale MediaMTX sont en HTTP pour les essais sur ce PC; l’ouverture depuis un téléphone par IP LAN ne suffit donc pas à autoriser la caméra. Pour une utilisation mobile, installer un certificat TLS valide sur le site **et** exposer MediaMTX WebRTC/Playback en HTTPS via certificats ou reverse proxy, puis renseigner `MEDIAMTX_PUBLIC_URL` avec cette origine. Ne pas activer `webrtcEncryption` sans fichiers certificat/clé valides.

Pour Internet, il faut une adresse/domaine réel, TLS, redirection réseau/pare-feu vers 8889/TCP, 8189/UDP et 9996/TCP, ainsi qu’une configuration ICE/STUN et souvent TURN selon les NAT. Aucun domaine/IP n’est inventé ici; aucun test Internet n’a été fait. Les ports seuls ne garantissent pas le passage des NAT d’opérateurs mobiles.

## Tests

`phpunit.xml` force SQLite en mémoire, cache/session array et queue sync, donc les tests Laravel n’écrivent pas dans MySQL. Après installation des dépendances :

```powershell
php artisan test
npm.cmd run test:js
npm.cmd run build
```

Les tests HTTP couvrent le guard admin, la signature et le périmètre du jeton, le refus des publications visiteurs, l’autorisation de lecture conditionnée par une source prête, ainsi que la synchronisation/publication de replays avec API MediaMTX simulée. Ce ne sont pas des tests de transport vidéo réel. Le test WHIP/WHEP, le démarrage du binaire, les ports en écoute, l’enregistrement effectif et la lecture réelle restent impossibles tant que Windows bloque `mediamtx.exe`.

L’URL de connexion administrateur reste `/admin/connexion`; les commandes de gestion du compte existant restent `php artisan adinakoho:admin` et `php artisan adinakoho:admin:password`.
