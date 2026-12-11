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

## Compiler l'APK

Voir [docs/build-apk-cloud.md](docs/build-apk-cloud.md) (build Gradle sans compte Expo, y compris dans un conteneur cloud).

## Déploiement sur Render

1. Render, New, Blueprint, choisir ce dépôt : `render.yaml` crée l'API.
2. Créer un projet sur [Neon](https://neon.com) et copier la chaîne de connexion **directe** (hôte sans `-pooler`, avec `sslmode=require`).
3. Dans Render, renseigner `DB_URL` (chaîne Neon) et `APP_KEY` (obtenue avec `php artisan key:generate --show`). Le serveur refuse de démarrer si l'une des deux manque.
4. Les migrations tournent automatiquement à chaque déploiement (`backend/docker/start.sh`).

**L'offre gratuite de Render s'endort** après un temps d'inactivité (premier appel lent, plus de planificateur). Passer à une offre payante avant la production.

## API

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
| GET | `/bubbles` | Bulles ouvertes à tous + celles dont je fais partie |
| GET | `/bubbles/{id}` | Détail : positions, ordre de passage, tours et ma cotisation (clôture les tours échus à la consultation) |
| POST | `/bubbles/{id}/join` | Prend `positions` positions (2 maximum par membre par défaut), sans débit |
| POST | `/bubbles/{id}/leave` | Quitte la bulle **avant le go** uniquement |
| POST | `/bubbles/{id}/cycles/{n}/pay` | Cotise le tour *n* : débite cotisation + commission |
| GET/POST | `/admin/bubbles` | Liste / crée une bulle (rôle `admin`) |
| POST | `/admin/bubbles/{id}/start` | Go : bulle complète requise, crée les tours (`start_date` facultative) |
| POST | `/admin/bubbles/{id}/cancel` | Annule une bulle non démarrée |
| POST | `/admin/bubbles/{id}/cycles/{n}/close` | Clôture manuelle d'un tour ouvert (idempotente) |
| GET | `/withdrawals` | Mes retraits |
| POST | `/withdrawals` | Demande un retrait Mobile Money (`amount`, `network`, `phone`) : le montant est débité tout de suite |
| POST | `/withdrawals/{id}/cancel` | Annule un retrait en attente (remboursé) |
| POST/DELETE | `/devices` | Enregistre / retire le jeton push de l'appareil |
| GET | `/bubbles/discover` | Vitrine de l'accueil : `new` (ouvertes, créées il y a moins de 14 jours), `open` (les autres bulles ouvertes) et `trending` (ouvertes avec des positions prises ces 7 derniers jours, les plus actives d'abord) ; aucun nom ni téléphone de membre |
| GET | `/admin/insights?days=7|30|90` ou `?period=day|week|month` | Statistiques par jour (recharges, commissions cartes/bulles, retraits payés, nouveaux comptes) avec la période précédente ; lecture seule |
| GET | `/admin/stats`, `/admin/audit`, `/admin/users?q=` | Tableau de bord, journal d'audit, utilisateurs (admin) |
| POST | `/admin/users/{id}/ban`, `/unban` | Suspend / réactive (déconnecte immédiatement ; un admin ne se suspend pas) |
| GET | `/admin/withdrawals?status=` | Retraits à traiter (admin) |
| POST | `/admin/withdrawals/{id}/approve`, `/paid`, `/reject` | Valide ; marque envoyé (`payout_reference`) ; refuse avec `reason` et remboursement |
| GET | `/referral` | Mon code, les règles en vigueur, mes filleuls (prénom seulement) et mes gains |
| POST | `/otp/request`, `/otp/verify` | Vérification du numéro par SMS (503 tant qu'aucun prestataire SMS n'est branché) |
| POST | `/identity/signature`, `/identity` | Signature d'upload privé Cloudinary ; envoi de la demande (`document_id`, `selfie_id`) |
| GET/POST | `/support`, `/support/unread` | Ma conversation avec l'administration |
| GET/PUT | `/admin/settings` | Barème de parrainage et autres paramètres (bornes vérifiées, audité) |
| GET/POST | `/admin/identity`, `/{id}/approve`, `/{id}/reject` | Demandes d'identité avec liens signés vers les photos |
| GET/POST | `/admin/support`, `/admin/support/{user}` | Conversations et réponses |
| GET | `/admin/support/unread` | Pastille de l'onglet Messages (messages et conversations en attente) ; les admins reçoivent aussi une notification push au premier message en attente |

Les tours échus sont clôturés par `php artisan bubbles:close-due` (planifié toutes les 5 minutes) et aussi à la consultation d'une bulle. **Sur l'offre gratuite de Render le service s'endort : le planificateur ne tourne pas** ; il faut un service payant ou un cron externe qui appelle la commande.

**Règle d'or de la recharge** : le portefeuille n'est crédité qu'après avoir relu l'état réel de la transaction chez le prestataire. Le corps d'un webhook sert seulement de déclencheur ; un envoi rejoué ou un montant différent ne crédite jamais deux fois ni à tort.

## Configurer les paiements

Dans Render (ou `backend/.env` en local) : `FEEXPAY_API_KEY`, `FEEXPAY_SHOP_ID`, `FEEXPAY_WEBHOOK_SECRET` pour FeexPay ; `PAYSTACK_SECRET_KEY` pour Paystack. Dans le tableau de bord de chaque prestataire, l'URL du webhook est `https://<votre-service>.onrender.com/api/webhooks/feexpay` (ou `/paystack`). **Double authentification des administrateurs (TOTP)** : chaque administrateur l'active dans « Plus » > Double authentification (clé à saisir dans Google Authenticator ou équivalent, puis un code pour confirmer). Une fois activée, la connexion demande `otp_code` et un code ne sert qu'une fois. `ADMIN_MFA_REQUIRED=true` la rend obligatoire (un administrateur non inscrit n'accède alors qu'à l'inscription) : à activer **après** l'inscription de tous les administrateurs. Téléphone perdu : `php artisan admin:reset-mfa <téléphone>` depuis le shell Render. **Supervision (Sentry)** : `SENTRY_LARAVEL_DSN` côté serveur, `EXPO_PUBLIC_SENTRY_DSN` au build de l'application ; vides, rien n'est envoyé ; aucune donnée personnelle n'est transmise (utilisateur, corps de requête et numéros masqués). **Signature de l'APK** : voir `docs/signature-apk.md`. **Mise à jour forcée** : `MIN_APP_VERSION` (ex. `1.1.0`, vide = aucune exigence) et `APP_STORE_URL` (lien de téléchargement, facultatif). `GET /api/config` (public) les expose ; l'application affiche un écran bloquant si sa version (`expo.version` d'`app.json`, à augmenter à chaque livraison qui corrige une faille) est plus ancienne, et l'API répond 426 aux requêtes dont l'en-tête `X-App-Version` est plus ancien (les clients sans cet en-tête et les webhooks ne sont pas bloqués). `ADMIN_PHONE` et `ADMIN_PASSWORD` (12 caractères minimum) créent le compte administrateur au démarrage.

## Essayer sans paiement réel

Tant que les paiements ne sont pas branchés, un compte de test se crédite en local (commande refusée en production) :

```bash
cd backend && php artisan tontine:test-credit 0707000001 60000
```

## État d'avancement

- **Sprint 0 (fait)** : squelettes Laravel et Expo, Docker, `render.yaml`, CI.
- **Sprint 1 (fait, à valider avec de vrais identifiants de test)** : inscription et connexion, portefeuille avec journal immuable, recharge FeexPay puis Paystack, écrans mobiles (connexion, inscription, solde, recharge). Non fait : vérification du numéro par OTP.
- **Sprint 2 (fait)** : carte d'épargne individuelle (création, cotisation dans l'ordre, retrait avec commission d'une cotisation) et ses écrans mobiles (liste, création, grille de cases). Décisions de la cliente : la carte peut être arrêtée à tout moment (même commission d'une cotisation), cotisation minimum de 500 FCFA, pas de calendrier imposé mais un rattrapage des jours manqués en un seul paiement (`count` sur `/cards/{id}/pay`), pas de suppression de carte. Par défaut : 10 cartes actives maximum par utilisateur.
- **Sprint 3 (fait)** : bulles collectives. Backend : création par l'admin, adhésion par ordre d'arrivée, sortie avant le go, go, tours, cotisation (cotisation + 10 % de commission), versement à l'échéance de ce qui est réellement encaissé, cotisation tardive transmise, arriérés imputés sur la cagnotte du preneur, clôture idempotente, conservation de l'argent testée. Mobile : liste, détail avec ordre de passage, tours et bouton de paiement. **Pas de console admin mobile** (API seulement, Sprint 4). **Non fait, en attente de la cliente** : départ en cours de bulle, remplacement d'un membre.
- **Sprint 4 (fait, push à valider avec un vrai projet Firebase)** : retraits Mobile Money (débit à la demande, validation puis envoi par l'admin qui saisit la référence du transfert, refus ou annulation avec remboursement unique, plafonds 1 000 à 500 000 FCFA et 3 retraits en cours, valeurs par défaut à valider), API admin (utilisateurs, suspension, statistiques, journal d'audit en ajout seul), console admin mobile (statistiques, retraits, bulles : création, go, annulation), notifications push FCM (retrait validé / envoyé / refusé, cagnotte reçue) et rappels quotidiens à 9 h (cotisation de bulle sous 24 h, carte en retard) via `php artisan reminders:send`. **Le virement du retrait est fait à la main par l'admin** : aucun envoi automatique vers un prestataire. Variable `FIREBASE_CREDENTIALS` (JSON du compte de service, jamais dans le dépôt). **Côté mobile (fait, à valider sur téléphone avec Firebase)** : `expo-notifications`, jeton FCM natif envoyé à `POST /devices` à la connexion d'un membre et retiré à la déconnexion, toucher une notification ouvre l'écran voulu. Le `google-services.json` du projet Firebase (package `com.tontinepro.app`) se place dans `mobile/google-services.json` et `mobile/android/app/google-services.json` : il est ignoré par git, et sans lui l'application se compile sans notifications.
- **Sprint 5 (fait, SMS et Cloudinary à valider avec de vrais comptes)** : **parrainage** (architecture complète, barème défini par l'admin dans l'application, à 0 par défaut, bonus versé après la première vraie recharge, plafond par parrain, une seule récompense par filleul), **vérification d'identité** (pièce + selfie envoyés en privé à Cloudinary, validés par l'admin, supprimés après décision), **OTP** (mécanisme prêt mais aucun prestataire SMS : à choisir), **support** (messagerie client / admin). Garde-fous optionnels : `OTP_REQUIRED`, `IDENTITY_REQUIRED_FOR_WITHDRAWAL` (vrai par défaut : un retrait de plus de `IDENTITY_WITHDRAWAL_THRESHOLD` FCFA, 50 000 par défaut, exige une identité vérifiée ; le mot de passe est ressaisi à chaque retrait et l'application demande l'empreinte ou le visage du téléphone, contrôle local non vérifiable par le serveur). Variables : `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`. Non fait : vidéo d'identité, QR code de parrainage, support avec pièces jointes.
- **Espace administrateur (fait)** : un compte `admin` voit une application distincte, avec menu du bas (Tableau de bord, Paiements = retraits + recharges, Épargnes, Messages, Plus). Tableau de bord : recharges confirmées du jour, éléments à traiter, activité. Tuiles du tableau de bord cliquables. Page **Statistiques** (tableau de bord et « Plus ») : histogramme et liste jour par jour sur 7, 30 ou 90 jours, avec la comparaison à la période précédente de durée égale (jour, semaine, mois en cours : même nombre de jours écoulés). Le tableau de bord a un sélecteur Jour / Semaine / Mois pour les recharges et les commissions. Recharges (`GET /admin/deposits`) et cartes d'épargne (`GET /admin/cards`, détail avec grille de cases) en lecture seule : aucune route admin ne crédite un solde ni ne déplace l'argent d'une carte. Épargnes = cartes + bulles (création et gestion des bulles). « Plus » : utilisateurs (suspendre/réactiver), identités, barème de parrainage, journal d'audit.
- **Reste avant la production** : brancher les vrais prestataires (FeexPay, Paystack, SMS, Firebase, Cloudinary), offre Render payante pour le planificateur, cadre réglementaire (`SPEC.md` §8).
