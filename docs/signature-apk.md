# Signature de l'APK de production

Un APK installé ne peut être **mis à jour** que par un APK signé avec la **même clé**. Passer de la clé de debug (APK de test) à une clé d'envoi oblige donc à **désinstaller** l'application sur les téléphones de test avant d'installer la première version signée ; les données locales (jeton de connexion) sont perdues, le compte et l'argent restent sur le serveur.

## 1. Générer la clé (une seule fois, sur votre ordinateur, jamais dans le dépôt)

```bash
keytool -genkeypair -v -storetype PKCS12 -keystore tontine-upload.jks \
  -alias tontine-upload -keyalg RSA -keysize 4096 -validity 10000
```

- Choisissez un mot de passe fort et notez-le dans un gestionnaire de mots de passe.
- Sauvegardez le fichier `.jks` **à deux endroits séparés**. Perdue, la clé est irremplaçable (sauf avec Play App Signing, voir plus bas).
- `*.jks` et `*.keystore` sont déjà dans `.gitignore`.

## 2. Construire un APK signé

```bash
cd mobile/android
export KEYSTORE_PATH=/chemin/vers/tontine-upload.jks
export KEYSTORE_PASSWORD='…'
export KEY_ALIAS=tontine-upload
export KEY_PASSWORD='…'
./gradlew assembleRelease     # ou bundleRelease pour l'AAB de Google Play
```

Sans ces variables, le build retombe sur la clé de debug (APK de test uniquement).

## 3. Google Play

Activez **Play App Signing** : Google garde la clé définitive, la vôtre n'est qu'une clé d'envoi remplaçable en cas de perte. Google Play exige l'AAB (`bundleRelease`).
