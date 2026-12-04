# Tontine Pro

Application Android de tontine digitale : épargne individuelle (carte) et épargne collective (bulle).
Voir `SPEC.md` (règles métier et architecture) et `CLAUDE.md` (règles de développement).

## Démarrer le backend (Laravel)

Prérequis : PHP 8.3, Composer, PostgreSQL 16.

```bash
cd backend
composer install
cp .env.example .env && php artisan key:generate   # puis adapter les identifiants PostgreSQL dans .env
createdb tontine && php artisan migrate
php artisan serve                                  # http://localhost:8000
```

Tests (ils tournent sur PostgreSQL, base `tontine_test`, identifiants dans `backend/phpunit.xml`) :

```bash
createdb tontine_test
cd backend && php artisan test
```

## Démarrer l'application mobile (Expo)

```bash
cd mobile
cp .env.example .env     # EXPO_PUBLIC_API_URL : URL de l'API (10.0.2.2 = machine hôte depuis l'émulateur Android)
npm install
npx expo start           # QR code pour Expo Go, ou « a » pour un émulateur Android
```

Vérifications : `npx tsc --noEmit` (typage), `npx expo export --platform android` (build).

## Déploiement sur Render

1. Render, New, Blueprint, choisir ce dépôt : `render.yaml` crée l'API.
2. Créer un projet sur [Neon](https://neon.com) et copier la chaîne de connexion **directe** (hôte sans `-pooler`, avec `sslmode=require`).
3. Dans Render, renseigner `DB_URL` (chaîne Neon) et `APP_KEY` (obtenue avec `php artisan key:generate --show`). Le serveur refuse de démarrer si l'une des deux manque.
4. Les migrations tournent automatiquement à chaque déploiement (`backend/docker/start.sh`).

**L'offre gratuite de Render s'endort** après un temps d'inactivité (premier appel lent, plus de planificateur). Passer à une offre payante avant la production.

## État d'avancement

Sprint 0 (fondations) : squelette Laravel (Sanctum, UUID, table `users` avec solde protégé par contrainte), squelette Expo, Docker, `render.yaml`, CI. Prochain sprint : authentification et portefeuille (voir `SPEC.md` §9).
