# SPEC.md — Tontine Pro : Spécifications Produit & Architecture Technique

> Version 0.1, brouillon à valider avec la cliente. Les points encore ouverts sont regroupés en section 8.
> Conventions (reprises de Flipit) : code, tables, routes et commits en **anglais** ; textes d'interface, messages d'erreur utilisateur et documentation produit en **français**. Devise : `XOF` (FCFA), sans décimales, stockée en entiers (`BIGINT`).

## 1. Vision

Tontine Pro est une application **Android** qui digitalise la tontine, avec deux modes d'épargne :

1. **Épargne individuelle (la « carte »)** : une carte virtuelle dont on coche une case à chaque cotisation.
2. **Épargne collective (la « bulle »)** : un groupe de membres qui cotisent à chaque tour ; à chaque tour, un membre reçoit la cagnotte.

La plateforme encaisse une **commission** et gère les paiements (Mobile Money), les retraits, le parrainage et le support.

### 1.1 Vocabulaire

| Terme | Définition |
|---|---|
| Carte | Épargne individuelle : montant par jour × nombre de jours |
| Bulle | Épargne collective : un groupe qui tourne jusqu'à ce que chaque position ait reçu la cagnotte |
| Position | Une place dans une bulle. Un membre peut en détenir plusieurs, chacune donne droit à un tour |
| Cagnotte | Somme versée au preneur à son tour (`pot_amount`) |
| Cotisation | Part de la cagnotte payée par une position à chaque tour (`contribution`) |
| Commission | Frais de la plateforme, **ajoutés** à la cotisation |
| Tour (cycle) | Une période au bout de laquelle un preneur reçoit la cagnotte |
| Preneur | Le membre qui reçoit la cagnotte lors d'un tour |
| Arriéré | Cotisation d'un tour passé non payée par un membre |
| Go | Accord de l'administrateur qui démarre une bulle pleine |

## 2. Mode 1 : épargne individuelle (la carte)

### 2.1 Règles
- L'utilisateur crée une carte : **titre**, **montant par jour** (`daily_amount`), **durée** en jours (`total_days`, par exemple 30).
- Chaque cotisation coche **la prochaine case**, dans l'ordre strict : on ne peut pas sauter une case.
- Chaque cotisation débite le portefeuille de `daily_amount` ; le paiement est refusé si le solde est insuffisant.
- **Commission : une cotisation.** Au retrait, la plateforme retient `daily_amount` et verse le reste au portefeuille de l'utilisateur.
- **L'utilisateur peut arrêter sa carte à tout moment** : le retrait n'attend pas la fin de la période. La commission reste **une cotisation** (jamais plus que ce qui a été cotisé : avec une seule case cotisée, tout part en commission et rien n'est versé).
- Le retrait **clôture** la carte. Il est protégé contre le double envoi (verrou de ligne).
- **Cotisation minimum : 500 FCFA** par case, de 2 à 366 jours, 10 cartes actives au plus par utilisateur.
- **Pas de calendrier imposé** : une case par jour n'est pas obligatoire (« 30 jours » = 30 cases). Le jour 1 est dû le jour de la création ; l'application affiche les **jours de retard**.
- **Rattrapage** : un utilisateur qui a manqué des jours les cotise **en un seul paiement** (`count` cases d'un coup, tout ou rien, un seul débit au journal). Des notifications push de rappel pourront inviter à cotiser (Sprint 4).
- Une carte clôturée n'est pas supprimée : elle reste dans l'historique.

### 2.2 Exemple
Carte de 2 000 FCFA par jour sur 30 jours, toutes cases cochées : total cotisé 60 000, commission 2 000, **versé à l'utilisateur : 58 000 FCFA**.

### 2.3 Écran
Une grille de cases numérotées ; les cases cotisées sont « tamponnées ». *(La maquette Rocket n'a pas d'écran pour la carte : à dessiner dans le style de la maquette.)*

## 3. Mode 2 : épargne collective (la bulle)

### 3.1 Paramètres d'une bulle (définis par l'admin)
| Paramètre | Description | Exemple |
|---|---|---|
| `pot_amount` | Cagnotte reçue par le preneur à chaque tour | 50 000 |
| `max_positions` | Nombre total de positions = nombre de tours | 10 |
| `contribution` | Calculée : `pot_amount / max_positions` (division entière obligatoire) | 5 000 |
| `commission_rate` | Taux de commission (défaut 10 %) | 10 % |
| `period` | Durée d'un tour : N jours ou 1 mois | 10 jours |
| `max_positions_per_member` | Positions maximum par membre (voir §8) | 2 |

`pot_amount` doit être divisible par `max_positions` ; sinon la création est refusée.

### 3.2 Calcul de l'argent
- **Frais par position** : `fee = round(contribution × commission_rate)`.
- **Chaque position paie `contribution + fee` à chaque tour.** Un membre à 2 positions paie le double et a 2 tours.
- **Le preneur paie aussi pendant son propre tour** (cela permet à la plateforme de percevoir sa commission sur toutes les positions).
- À chaque tour : la plateforme encaisse `N × (contribution + fee)`, verse `pot_amount` au preneur et garde `N × fee`.

**Exemple** : cagnotte 50 000, 10 positions, commission 10 % → cotisation 5 000, frais 500, **chaque position paie 5 500 par tour** ; encaissé 55 000 par tour, versé **50 000** au preneur, commission **5 000** par tour, soit 50 000 sur la bulle.

### 3.3 Cycle de vie
```
filling  →  ready  →  active  →  completed
   (places)   (pleine, attend le go)   (go admin)   (tous les tours versés)
                         ↘ cancelled (annulation admin, avant le go)
```
1. **`filling`** : les membres rejoignent. Chaque position reçoit un **numéro d'ordre d'arrivée** (1, 2, 3…). Un membre à 2 positions reçoit 2 numéros consécutifs. **Aucun débit à l'inscription** (à confirmer §8).
2. **`ready`** : toutes les positions sont prises ; la bulle attend l'accord de l'admin.
3. **`active`** : l'admin donne le **go**. Le serveur fixe `start_date` et crée les `max_positions` tours ; le tour *k* est attribué à la position de numéro *k*.
4. **`completed`** : chaque position a reçu son tour ; la bulle est fermée.

La bulle ne démarre que si **elle est pleine ET que l'admin a donné son go**.

### 3.4 Déroulement d'un tour
- Le tour *k* s'ouvre à `start_date + (k-1) × period` et a pour échéance `start_date + k × period`. Fuseau : Africa/Abidjan.
- Pendant le tour, chaque membre paie sa cotisation (`pay-cycle`, `(contribution + fee) × positions détenues`).
- À l'échéance, le serveur **clôture** le tour (automatiquement, voir §6.3) et verse le preneur :
  - **Tout le monde a payé** : le preneur reçoit `pot_amount`, le tour passe à `paid`.
  - **Certains n'ont pas payé** : le preneur reçoit **ce qui a été collecté** (cotisations, hors commission). Le tour passe à `paid_partial` et le manque (`shortfall`) est enregistré. La plateforme **n'avance pas d'argent**.

### 3.5 Défaut de paiement
*Implémenté : versement partiel, cotisation tardive transmise, imputation des arriérés sur la cagnotte du preneur (de la plus ancienne dette à la plus récente, uniquement si la dette entière est couverte, jamais de prélèvement partiel). Le manque d'un tour est calculé (`pot_amount − collected`), non stocké. Le remplacement d'un membre défaillant n'est pas implémenté (§8).*
- La cotisation impayée devient un **arriéré** du membre.
- Quand le membre paie son arriéré (en retard), sa cotisation est **transmise immédiatement au preneur de ce tour**, la commission revient à la plateforme, et le tour passe à `paid` quand le manque est comblé.
- **Un membre avec un arriéré ne peut pas prendre son propre tour** : lorsque son tour est clôturé, la somme qu'il devait recevoir est d'abord imputée sur ses arriérés (et transmise aux preneurs concernés), le reste lui est versé.
- **Remplacement** : l'admin peut remplacer un membre défaillant. Le remplaçant reprend les positions du membre et règle l'arriéré.

### 3.6 Départ d'un membre
- **Un membre qui a déjà pris la cagnotte ne peut plus se désister.**
- **Avant le go** : le membre quitte, ses positions sont libérées (les numéros d'arrivée suivants sont décalés). Aucun argent n'est débité avant le go (les cotisations ne sont prélevées qu'à chaque tour), il n'y a donc rien à rembourser. *(Implémenté.)*
- **Après le go** : **non implémenté**, en attente de la réponse de la cliente (§8). L'API refuse la sortie (409 `BUBBLE_STARTED`), de même que l'annulation d'une bulle démarrée.

### 3.7 Écrans (d'après la maquette Rocket)
Tableau de bord (position, cycle courant, bénéficiaire, montant collecté), gestion de la bulle (membres, statistiques, annonces), paiement du tour, historique.

## 4. Portefeuille, paiements et retraits

- Chaque utilisateur a un **portefeuille** interne (`balance`, `BIGINT`, jamais négatif : `CHECK (balance >= 0)`).
- **Recharge** par Mobile Money (FeexPay et/ou Paystack). Le portefeuille n'est crédité **qu'après confirmation du webhook** (signature vérifiée, idempotent). Aucune recharge « fictive ».
- **Retrait** : l'utilisateur demande un retrait vers son numéro Mobile Money ; un **administrateur valide** avant l'envoi (`pending → approved → paid`, ou `rejected` / `cancelled` avec remboursement du portefeuille). *Implémenté : le montant est débité à la demande, le virement Mobile Money est fait manuellement par l'administrateur qui saisit sa référence, un retrait payé est définitif, un administrateur ne traite pas ses propres retraits. Plafonds provisoires 1 000 à 500 000 FCFA, aucun frais : à valider (§8).*
- Chaque mouvement d'argent crée une ligne **immuable** dans `wallet_transactions` (journal).
- **Règle d'or** : toute opération sur l'argent s'exécute dans **une seule transaction SQL**, avec verrou (`lockForUpdate`) sur les lignes concernées, et un débit conditionnel (`balance >= montant`).

## 5. Autres modules

- **Authentification** : téléphone + mot de passe, jetons Laravel Sanctum. Vérification du numéro par SMS (OTP) : **mécanisme prêt** (code haché, 5 min, 5 essais, renvoi toutes les 60 s), mais **aucun prestataire SMS n'est branché** (interface `SmsGateway`) ; tant que `OTP_REQUIRED` est faux, rien n'est bloqué.
- **Parrainage** : code unique par utilisateur, lien d'invitation et QR code, historique des filleuls, calculateur de commissions. **Le barème est défini par l'administrateur** (paramètres `referral.*`, écran « Barème de parrainage »), à 0 par défaut : tant qu'il n'a rien fixé, le parrainage ne verse rien. Le bonus n'est versé qu'après la **première vraie recharge** du filleul (montant minimum réglable), une seule fois par filleul, avec un plafond de parrainages récompensés par parrain. Un changement de barème ne s'applique pas aux parrainages déjà clos. *Attention : le bonus est un crédit financé par la plateforme, sans paiement correspondant : à valider (§8 point 12).*
- **Vérification d'identité** : photo de la pièce (CNI/passeport), selfie, vidéo courte ; validation par un administrateur. Stockage des fichiers sur Cloudinary en livraison privée, **supprimés dès la décision**. *Implémenté : pièce + selfie ; la vidéo courte n'est pas implémentée.*
- **Notifications push** (Firebase) : invitation à rattraper les jours manqués (carte), échéance proche, paiement reçu, tour reçu, retard, retrait validé.
- **Support** : messagerie entre l'utilisateur et l'administration.
- **Module « Fête » saisonnier** (cadeaux, colis) : **hors MVP**, à spécifier plus tard.
- **Back-office admin** : utilisateurs, bulles (création, go, remplacement), cartes, retraits, vérifications d'identité, paramètres (taux de commission…), journal d'audit.

## 6. Architecture technique

### 6.1 Stack
- **Mobile** : Expo / React Native, TypeScript strict, Expo Router, NativeWind, React Query ; jeton stocké avec `expo-secure-store`.
- **Backend** : Laravel (PHP), API REST, Sanctum, dossier `/backend`.
- **Base** : PostgreSQL (Neon, chaîne directe sans `-pooler`).
- **Hébergement** : Render (Docker, Frankfurt), migrations à chaque déploiement.
- **Paiements** : FeexPay / Paystack ; **Push** : Firebase ; **Erreurs** : Sentry ; **Médias** : Cloudinary.

### 6.2 Sécurité
- Toute route protégée exige `auth:sanctum` ; les routes admin exigent en plus le rôle `admin`.
- Aucune donnée personnelle (téléphone, selfie) n'est renvoyée à un utilisateur non autorisé.
- Webhooks : signature vérifiée (HMAC) avant toute mise à jour.
- Limitation de débit sur la connexion et l'inscription ; validation de toutes les entrées.
- Mots de passe hachés (`password_hash`), jamais renvoyés par l'API.
- Variables obligatoires au démarrage : `APP_KEY`, `DB_URL`, identifiants admin (12 caractères minimum). Pas de valeur par défaut.

### 6.3 Tâches planifiées
La clôture automatique des tours à l'échéance exige un planificateur (Render Cron Job ou `schedule:run`). **L'offre gratuite de Render s'endort et ne le permet pas** : passer à une offre payante avant la production. En complément, chaque requête sur une bulle peut clôturer les tours dont l'échéance est dépassée (traitement idempotent).

## 7. Modèle de données (PostgreSQL)

Toutes les clés primaires sont des UUID. Tous les montants sont des `BIGINT` en XOF. Dates en `TIMESTAMPTZ`.

| Table | Champs principaux |
|---|---|
| `users` | `id`, `full_name`, `phone` (unique), `email`, `password_hash`, `role` (`user`/`admin`), `balance` (`CHECK >= 0`), `referral_code`, `referred_by`, `is_banned`, `identity_status` |
| `wallet_transactions` | `id`, `user_id`, `type` (`recharge`, `card_payment`, `card_withdrawal`, `bubble_payment`, `bubble_payout`, `refund`, `withdrawal`, `referral_bonus`…), `amount` (signé), `status`, `reference` (unique, idempotence), `created_at` |
| `savings_cards` | `id`, `user_id`, `title`, `daily_amount`, `total_days`, `status` (`active`/`completed`) |
| `card_payments` | `id`, `card_id`, `day_index`, `amount`, `is_commission`, `paid_at` ; unique (`card_id`, `day_index`) |
| `bubbles` | `id`, `name`, `pot_amount`, `max_positions`, `commission_rate`, `period_unit` (`days`/`month`), `period_value`, `max_positions_per_member`, `status`, `start_date`, `current_cycle` ; `CHECK (pot_amount % max_positions = 0)` |
| `bubble_slots` | `id`, `bubble_id`, `user_id`, `slot_number` (ordre d'arrivée), `has_received` ; unique (`bubble_id`, `slot_number`) |
| `bubble_cycles` | `id`, `bubble_id`, `cycle_number`, `beneficiary_user_id`, `opens_at`, `due_at`, `collected`, `shortfall`, `status` (`pending`/`paid`/`paid_partial`), `paid_out_at` ; unique (`bubble_id`, `cycle_number`) |
| `cycle_contributions` | `id`, `cycle_id`, `user_id`, `positions`, `base_amount`, `fee_amount`, `status` (`due`/`paid`/`paid_late`/`replaced`), `paid_at` ; unique (`cycle_id`, `user_id`) |
| `withdrawals` | `id`, `user_id`, `amount`, `phone`, `provider`, `status`, `reviewed_by`, `reviewed_at` |
| `referrals` | `id`, `referrer_id`, `referee_id`, `amount`, `status` |
| `identity_verifications` | `id`, `user_id`, `document_url`, `selfie_url`, `video_url`, `status`, `reviewed_by` |
| `support_messages` | `id`, `user_id`, `content`, `is_admin`, `created_at` |
| `devices` | `id`, `user_id`, `push_token` |
| `settings`, `audit_logs` | paramètres modifiables par l'admin ; journal des actions sensibles |

Index : `bubble_slots(user_id)`, `cycle_contributions(user_id)`, `wallet_transactions(user_id, created_at)`, `bubble_cycles(bubble_id, due_at)`.

### 7.1 Invariants à tester
Ces règles doivent être vérifiées par des tests automatisés (PHPUnit sur PostgreSQL) :
1. Aucun solde négatif, y compris avec des requêtes concurrentes.
2. Pour chaque tour : `encaissé = versé au preneur + commission` (+ le `shortfall` quand il est partiel, qui ne sort jamais de la plateforme).
3. La plateforme n'avance jamais d'argent : un versement ne dépasse jamais les cotisations encaissées.
4. Un tour n'est versé qu'une fois (idempotence de la clôture).
5. Un membre avec arriéré ne reçoit pas son tour tant que l'arriéré n'est pas imputé.
6. Un preneur ne peut pas quitter la bulle.
7. Une carte ne se retire qu'une fois ; les cases se cochent dans l'ordre.
8. Un webhook rejoué ne crédite pas deux fois.

## 8. Points ouverts à trancher avec la cliente

| # | Point | Proposition par défaut |
|---|---|---|
| 1 | **Départ en cours de bulle** : qui finance le remboursement des tours déjà versés ? | Avant le go : remboursement hors commission. Après le go : remboursement limité aux tours non encore versés, le remplaçant reprend l'arriéré |
| 2 | ~~Retrait anticipé de la carte~~ | **Décidé** : possible à tout moment, même commission (§2.1) |
| 3 | **Barème de parrainage** : maquette = 2 500 / 1 500 FCFA ; prototype = 500 + 1 500 FCFA | À décider |
| 4 | **Positions maximum par membre** | 2 (exemple donné) |
| 5 | **Vérification du numéro par OTP SMS** | Oui avant la mise en production |
| 6 | **Débit à l'inscription** dans une bulle (dépôt de garantie, ou 1ère cotisation) | Aucun débit |
| 7 | **Membre défaillant qui ne paie jamais** : délai avant remplacement ou exclusion ? | Délai fixé par l'admin |
| 8 | **Versement du preneur** : au début ou à la fin de la période ? | À l'échéance, selon §3.4 |
| 9 | **Période « 1 mois »** : mois calendaire ou 30 jours ? | Mois calendaire |
| 12 | **Bonus de parrainage** : crédit financé par la plateforme ; barème, plafond, retrait possible du bonus ? | Barème à 0 (inactif) tant que l'admin n'a rien fixé ; plafond 20 par parrain |
| 13 | **Exiger l'OTP et/ou l'identité vérifiée** avant recharge ou retrait ; conservation des pièces d'identité | **Décidé pour le retrait** : mot de passe ressaisi à chaque demande (5 erreurs = blocage de 15 min) et empreinte/visage du téléphone (contrôle local, sans effet si l'appareil n'a pas de biométrie) ; identité vérifiée exigée seulement **au-dessus de 50 000 FCFA par retrait** (`IDENTITY_REQUIRED_FOR_WITHDRAWAL=true`, `IDENTITY_WITHDRAWAL_THRESHOLD=50000`). OTP toujours non exigé par défaut (`OTP_REQUIRED`) ; recharge non soumise à l'identité ; photos supprimées après décision |
| 11 | **Retraits** : plafonds, frais éventuels, virement manuel ou automatique via un prestataire de paiement sortant | 1 000 à 500 000 FCFA, sans frais, virement manuel |
| 10 | **Cadre réglementaire** (BCEAO, agrément ou partenariat avec un établissement agréé) | À vérifier avant la mise en production |

## 9. Roadmap MVP

- **Sprint 0 (Fondations)** : dépôt, Laravel, Expo, `render.yaml`, Neon, CI, `CLAUDE.md`.
- **Sprint 1 (Auth & portefeuille)** : inscription et connexion, portefeuille, recharge Mobile Money avec webhook.
- **Sprint 2 (Carte individuelle)** : création, cotisation séquentielle, retrait avec commission, écran « Ma Carte ».
- **Sprint 3 (Bulles)** : création par l'admin, `join` avec ordre d'arrivée, go, cycles, paiement des tours, clôture, versement partiel, arriérés, remplacement, avant-go leave.
- **Sprint 4 (Retraits & admin)** : retraits validés par l'admin, back-office, notifications push.
- **Sprint 5 (Confiance & croissance)** : vérification d'identité, OTP, parrainage, support.
- **Hors MVP** : module « Fête », départ en cours de bulle (selon décision §8).

**Avant la production** : offre Render payante, tests sur les invariants (§7.1), vérification du cadre réglementaire (§8 point 10).
