# CLAUDE.md — Contexte & Directives du Projet

## 1. Présentation du Projet
Application **Android** de **tontine digitale** destinée au marché ouest-africain (Côte d'Ivoire en priorité, devise : `XOF` / FCFA, sans décimales). Les spécifications complètes, les règles métier et les points encore ouverts sont dans `SPEC.md` : **le lire avant de modifier la logique métier**.

Deux modes d'épargne :
- **Carte (épargne individuelle)** : une case cochée à chaque cotisation quotidienne ; à la fin, la plateforme retient une cotisation de commission et verse le reste.
- **Bulle (épargne collective)** : un groupe dont chaque position reçoit à son tour la cagnotte ; la commission (10 % par défaut) s'ajoute à la cotisation ; le preneur cotise aussi pendant son tour.

Modèle économique : commission sur les cotisations, paiements par **Mobile Money**. L'application manipule de l'argent réel : la **rigueur sur les montants prime sur la vitesse**.

---

## 2. Stack Technique Imposée
- **Mobile (Frontend) :** React Native avec **Expo** (TypeScript strict), Expo Router, NativeWind, `@tanstack/react-query`. Le jeton d'authentification est stocké avec `expo-secure-store`, jamais dans un stockage non chiffré.
- **Backend (API) :** **Laravel** (PHP), dossier `/backend`, API RESTful découplée, authentification par **Laravel Sanctum**.
- **Base de Données :** PostgreSQL (Neon, chaîne **directe** dans `DB_URL`, sans `-pooler`, car les migrations tournent au déploiement).
- **Hébergement backend :** Render (Docker, région Frankfurt), voir `render.yaml`. Les migrations tournent à chaque déploiement (`backend/docker/start.sh`).
- **Paiements :** Mobile Money via **FeexPay** et/ou **Paystack** (vérification stricte des signatures de webhook).
- **Notifications push :** Firebase Cloud Messaging.
- **Médias (selfie, pièce d'identité) :** Cloudinary.
- **Supervision :** Sentry.

---

## 3. Conventions de Code & Architecture
1. **Langue :**
   - Code (variables, fonctions, tables SQL, endpoints, commits) : **Anglais** (`snake_case` pour SQL et PHP côté base, `camelCase` pour TS/JS, `PascalCase` pour les composants React et les classes PHP).
   - Textes d'interface, messages d'erreur destinés à l'utilisateur et documentation produit : **Français**.
   - Vocabulaire : carte = `card`, bulle = `bubble`, position = `slot`, tour = `cycle`, cagnotte = `pot`, preneur = `beneficiary`, arriéré = `arrears`.
2. **Organisation :** les règles métier vivent dans `app/Services/` (ex. `BubbleEngine`, `CardService`, `WalletService`), pas dans les contrôleurs. Les contrôleurs valident (Form Requests), appellent un service et renvoient la réponse.
3. **Base de données :** les identifiants sont des **UUID** (`HasUuids`, tokens Sanctum avec `uuidMorphs`). Le champ mot de passe s'appelle `password_hash` (surcharger `getAuthPassword()` dans `User`). Toute évolution du schéma passe par une **migration** versionnée ; jamais de modification manuelle de la base.

---

## 4. Règles sur l'Argent (impératives)
Ces règles protègent les fonds des utilisateurs. Aucune exception sans accord explicite.

1. **Montants :** entiers en XOF (`BIGINT`). Jamais de `float` ni de `REAL`. Le solde a une contrainte `CHECK (balance >= 0)`.
2. **Atomicité :** toute opération sur l'argent s'exécute dans **une seule transaction SQL**. Verrouiller les lignes concernées (`lockForUpdate`) et faire le débit de façon conditionnelle (`balance >= montant`) ; ne jamais lire un solde, calculer en PHP, puis réécrire.
3. **Journal :** chaque mouvement crée une ligne **immuable** dans `wallet_transactions` (pas de `UPDATE` ni de `DELETE` sur le journal). Une référence unique garantit l'**idempotence** (un webhook rejoué ne crédite jamais deux fois).
4. **Pas de crédit sans paiement réel :** le portefeuille n'est crédité qu'après la **confirmation d'un webhook dont la signature est vérifiée** (HMAC). Aucune route ne crédite un solde sur la seule demande du client.
5. **La plateforme n'avance jamais d'argent :** un versement à un preneur ne dépasse jamais les cotisations réellement encaissées (voir `SPEC.md` §3.4 et §3.5).
6. **Entrées validées :** montants, nombre de positions, indices de case : toujours vérifiés côté serveur (entier, bornes, appartenance à l'utilisateur). Ne jamais faire confiance au client.
7. **Tâches idempotentes :** la clôture d'un tour peut être appelée plusieurs fois sans effet double (statut vérifié sous verrou).
8. **Aucun secret dans le dépôt :** les clés (FeexPay, Paystack, Firebase, `APP_KEY`, `DB_URL`) vivent dans les variables d'environnement de Render. Le serveur refuse de démarrer si une variable obligatoire manque, et aucune valeur par défaut n'est acceptée pour le mot de passe admin ni pour `APP_KEY`.

---

## 5. Sécurité
- Toute route protégée exige un jeton valide (`auth:sanctum`) ; les routes admin exigent en plus le rôle `admin`.
- Un utilisateur n'accède jamais aux données d'un autre (cartes, portefeuille, bulles) : vérifier la propriété à chaque requête.
- Les réponses de l'API ne contiennent jamais `password_hash`, ni le téléphone ou le selfie d'un autre utilisateur sans autorisation.
- Les comptes `admin` peuvent (et, avec `ADMIN_MFA_REQUIRED`, doivent) activer la double authentification TOTP ; un code accepté ne sert qu'une fois.
- Limiter le débit sur la connexion, l'inscription et la demande d'OTP.
- Les messages d'erreur renvoyés au client ne contiennent jamais d'erreur SQL ni de trace.
- Les numéros de téléphone ne sont pas écrits en clair dans les logs.

---

## 6. Tests
- Les migrations utilisent des fonctions PostgreSQL : les tests tournent sur **PostgreSQL**, pas sur SQLite (voir `backend/phpunit.xml`).
- Toute règle de `SPEC.md` §7.1 (invariants sur l'argent) doit avoir un test : solde jamais négatif, tour versé une seule fois, arriéré bloquant le tour, preneur ne pouvant pas quitter, carte retirée une seule fois, webhook rejoué sans double crédit.
- Tester les cas concurrents (deux requêtes simultanées) sur les débits et les retraits.
- Pas de merge d'une modification de logique d'argent sans test.

---

## 7. Structure des Dossiers (Monorepo)
```text
/
├── CLAUDE.md
├── SPEC.md
├── README.md
├── render.yaml              # Déploiement Render (API ; base sur Neon)
├── mobile/                  # Application Expo / React Native
│   ├── app/                 # Routes Expo Router ((auth)/, (tabs)/home, card, bubble, wallet, profile)
│   ├── components/          # ui/, card/ (grille de cases), bubble/, wallet/
│   ├── hooks/               # useAuth, useCards, useBubbles, useWallet
│   ├── services/            # api.ts, auth.ts, storage.ts
│   └── lib/                 # types de l'API, formatage des montants (FCFA)
└── backend/                 # API Laravel & logique métier
    ├── Dockerfile
    ├── docker/start.sh      # migrate --force puis démarrage Apache
    ├── app/
    │   ├── Http/Controllers/ # Auth, Card, Bubble, Wallet, Withdrawal, Webhook, Admin/*
    │   ├── Http/Requests/    # Form Requests (validation)
    │   ├── Models/
    │   └── Services/         # BubbleEngine, CardService, WalletService, FeexPayService, PushNotifier
    ├── database/            # migrations/, seeders/
    ├── routes/api.php
    └── tests/
```

---

## 8. Commandes Utiles
- Mobile : `cd mobile && npx expo start`
- Backend : `cd backend && php artisan serve`
- Migrations DB : `cd backend && php artisan migrate`
- Tests API : `cd backend && php artisan test`
- Planificateur (clôture des tours) : `cd backend && php artisan schedule:run`

---

## 9. Façon de Travailler
- Avant de coder une règle métier, relire la section correspondante de `SPEC.md`. Si une règle manque ou est ambiguë (voir `SPEC.md` §8), **poser la question plutôt que d'inventer**.
- Ne jamais pousser directement sur `main` pour une modification de logique d'argent : passer par une branche et une revue.
- Les points encore ouverts de `SPEC.md` §8 ne doivent pas être présentés comme décidés dans le code ni dans l'interface.

---

## 10. Interface et charte visuelle
Objectif : une interface **belle, moderne et utilisable au téléphone**. Règles reprises du projet Fiberoperate et adaptées à l'application mobile ; la maquette validée est dans l'artefact « Tontine Pro — Proposition UX/UI mobile ».

1. **Jetons de couleur uniquement.** Les couleurs vivent dans `mobile/global.css` (`@theme`) et `mobile/lib/theme.ts` (mêmes valeurs, pour les props qui n'acceptent pas de classes) : `brand` (violet `#5B2FC2`), `brand-dark`, `brand-soft`, `gold` (or `#F2B134`, action principale), `gold-soft`, `gold-ink`, `ink`, `muted`, `line`, `surface`, `success`, `danger` (+ variantes `-soft`). Aucune couleur en dur dans un écran ; changer de charte = changer ces valeurs.
2. **Mobile d'abord** : tout se dessine à 360 px de large. Zones tactiles de **44 px au moins** (boutons, puces, onglets, icônes cliquables). Contraste **AA** (4,5:1 pour le texte). Pas de défilement horizontal de la page.
3. **Jamais l'information par la couleur seule** : une pastille d'état (`Pill`, tons `brand`, `gold`, `muted`, `success`, `danger`) porte toujours du texte ; la couleur et le point ne font que renforcer. Un retrait refusé ou une recharge échouée ne se distingue pas que par la teinte.
4. **Un seul bouton doré par écran** : c'est l'action principale (`Button` variante `primary`). Les actions secondaires ont un contour violet (`outline`).
5. **Formulaires** : libellé toujours visible au-dessus du champ (`TextField`), erreur sous le champ, choix courts en puces (`Chip`), bouton principal dans la barre d'action collée en bas (`ActionBar`) pour que l'utilisateur ne le cherche pas sous le clavier.
6. **Chaque liste a ses trois états** : chargement, vide (avec une phrase qui dit quoi faire) et erreur (avec « Réessayer », `ErrorState`).
7. **Navigation** : barre du bas de 4 à 5 entrées au plus, le reste dans « Plus ». Client : Accueil, Cartes, Bulles, Portefeuille. Administrateur : Tableau de bord, Retraits, Recharges, Épargnes (cartes et bulles), Plus ; un compte `admin` ne voit **jamais** l'application cliente (et inversement), mais le contrôle d'accès reste fait côté serveur.
8. **Polices** : Sora (700) pour les titres et les montants, Inter (400/500/600/700) pour le texte, via `expo-font` et `@expo-google-fonts/*`, chargées dans `app/_layout.tsx`. Toujours utiliser `Text` et `TextInput` de `components/ui/Text` (pas ceux de `react-native`) et les classes `font-display`, `font-body-medium`, `font-body-semi`, `font-body-bold` ; jamais `font-bold` ni `fontWeight`, qui ne choisissent pas le bon fichier de police sur Android.
9. **Thème clair uniquement** en V1 (`userInterfaceStyle: light`). Animations de 200 ms au plus ; aucune animation indispensable à la compréhension, et respecter la réduction des animations du système.
10. **Montants** : toujours en FCFA entiers, séparateur d'espace (`formatFcfa`), jamais de décimales ; les textes d'interface sont en français.
11. **Éléments cliquables** : une tuile de chiffre (tableau de bord) ouvre le détail correspondant et le dit à l'accessibilité (`accessibilityRole="button"`, libellé complet) ; un chevron signale qu'elle est interactive.
12. **Méthode** : relire ces règles avant d'ajouter un écran ; vérifier sur téléphone à 360 px ; une PR par étape de refonte, avec la liste de ce qui n'a pas pu être vérifié.

**Écarts connus à combler** (ne pas les présenter comme faits) : les polices n'ont pas été vues sur téléphone par l'auteur de la modification (APK à contrôler) ; les écrans d'identité, de support et de parrainage n'ont que les nouvelles couleurs, sans refonte.
