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

## API (Sprint 1)

Toutes les routes sont sous `/api`. Le jeton s'envoie dans l'en-tête `Authorization: Bearer <token>`. Les montants sont des entiers en FCFA.

| Méthode | Route | Description |
|---|---|---|
| POST | `/auth/register` | Inscription (`full_name`, `phone`, `password`, `email?`, `referral_code?`) → `user` + `token` |
| POST | `/auth/login` | Connexion (`phone`, `password`) → `user` + `token` |
| GET | `/auth/me` | Utilisateur courant |
| POST | `/auth/logout` | Révoque le jeton courant |
| GET | `/wallet` | Solde et dernières opérations (paginées) |
| GET | `/wallet/methods` | Moyens de recharge disponibles, réseaux Mobile Money, bornes |
| POST | `/wallet/deposits` | Lance une recharge (`amount`, `provider`, `network?`, `phone?`) |
| GET | `/wallet/deposits/{id}` | Suivi d'une recharge (relit l'état chez le prestataire tant qu'elle est en attente) |
| POST | `/webhooks/feexpay` | Webhook FeexPay (signature HMAC-SHA256 vérifiée) |
| POST | `/webhooks/paystack` | Webhook Paystack (signature HMAC-SHA512 vérifiée) |

| GET | `/cards` | Mes cartes d'épargne avec leur progression |
| POST | `/cards` | Crée une carte (`title`, `daily_amount`, `total_days`) |
| GET | `/cards/{id}` | Détail d'une carte (cases cotisées) |
| POST | `/cards/{id}/pay` | Cotise la prochaine case (`day_index`) : débite le portefeuille |
| POST | `/cards/{id}/withdraw` | Retire la carte : verse tout sauf une cotisation (commission) et la clôture |

**Règle d'or de la recharge** : le portefeuille n'est crédité qu'après avoir relu l'état réel de la transaction chez le prestataire. Le corps d'un webhook sert seulement de déclencheur ; un envoi rejoué ou un montant différent ne crédite jamais deux fois ni à tort.

## Configurer les paiements

Dans Render (ou `backend/.env` en local) : `FEEXPAY_API_KEY`, `FEEXPAY_SHOP_ID`, `FEEXPAY_WEBHOOK_SECRET` pour FeexPay ; `PAYSTACK_SECRET_KEY` pour Paystack. Dans le tableau de bord de chaque prestataire, l'URL du webhook est `https://<votre-service>.onrender.com/api/webhooks/feexpay` (ou `/paystack`). `ADMIN_PHONE` et `ADMIN_PASSWORD` (12 caractères minimum) créent le compte administrateur au démarrage.

## Essayer sans paiement réel

Tant que les paiements ne sont pas branchés, un compte de test se crédite en local (commande refusée en production) :

```bash
cd backend && php artisan tontine:test-credit 0707000001 60000
```

## État d'avancement

- **Sprint 0 (fait)** : squelettes Laravel et Expo, Docker, `render.yaml`, CI.
- **Sprint 1 (fait, à valider avec de vrais identifiants de test)** : inscription et connexion, portefeuille avec journal immuable, recharge FeexPay puis Paystack, écrans mobiles (connexion, inscription, solde, recharge). Non fait : vérification du numéro par OTP.
- **Sprint 2 (fait)** : carte d'épargne individuelle (création, cotisation dans l'ordre, retrait avec commission d'une cotisation) et ses écrans mobiles (liste, création, grille de cases). Décisions de la cliente : la carte peut être arrêtée à tout moment (même commission d'une cotisation), cotisation minimum de 500 FCFA, pas de calendrier imposé mais un rattrapage des jours manqués en un seul paiement (`count` sur `/cards/{id}/pay`), pas de suppression de carte. Par défaut : 10 cartes actives maximum par utilisateur.
- **Prochain sprint** : bulles collectives (voir `SPEC.md` §9).
