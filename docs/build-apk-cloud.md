# Compiler l'APK Android dans un conteneur cloud

Procédure pour fabriquer un APK de test **sans compte Expo** (pas d'EAS Build), directement avec Gradle dans le conteneur d'une session Claude Code. Sur un ordinateur personnel (Android Studio, Java 17, pas de proxy), rien de tout cela n'est nécessaire : `cd mobile/android && ./gradlew assembleRelease` suffit.

Le dossier `mobile/android/` est généré par `npx expo prebuild --platform android` puis versionné. Ne jamais y committer `local.properties`, `google-services.json`, une clé de production ni les dossiers `build/`.

## Blocages rencontrés

| # | Symptôme | Cause | Solution |
|---|----------|-------|----------|
| 1 | `HTTP 429 Too Many Requests` sur `repo.maven.apache.org` | Maven Central limite le débit de l'adresse partagée du conteneur | Miroir Google (§1) |
| 2 | Le portail de plugins Gradle renvoie aussi un 429 | Il redirige lui-même vers Maven Central | Le script du §1 le redirige aussi |
| 3 | Les plugins React Native/Expo exigent **Java 17**, seul Java 21 est présent | Le téléchargement automatique de JDK est bloqué | Installer `openjdk-17` (§2) |
| 4 | `Unexpected non-whitespace character after JSON` dans `:expo:generateInlineModules` | Une ligne ajoutée à `gradle.properties` s'est collée à `expo.inlineModules.watchedDirectories=[]` (pas de retour à la ligne final) | Toujours ajouter une propriété sur sa propre ligne |

Piste écartée : un petit miroir local qui sérialise les requêtes. Gradle abandonne (`Read timed out`) avant d'être servi ; le miroir de Google est plus simple et plus fiable.

## 1. Rediriger Maven Central vers le miroir de Google

Script d'initialisation Gradle **global à la machine** (hors dépôt) : `~/.gradle/init.d/central-mirror.gradle`. Il réécrit les dépôts Maven Central et le portail de plugins vers `https://maven-central.storage-download.googleapis.com/maven2`.

> Ce changement modifie la source des dépendances compilées. Ne l'appliquer qu'avec l'accord explicite de l'utilisateur, et seulement pour des builds de test.

Contenu : voir l'annexe.

## 2. Java 17 en plus de Java 21

Le conteneur est sous Ubuntu 24.04 ; l'index des paquets est vide au départ, d'où un faux « paquet introuvable » :

```bash
apt-get update && apt-get install -y openjdk-17-jdk-headless
```

## 3. Commande de build

```bash
cd mobile/android
export ANDROID_HOME=/opt/android-sdk                 # SDK installé hors dépôt
export EXPO_PUBLIC_API_URL=https://tontinev1.onrender.com/api
./gradlew assembleRelease \
  -PreactNativeArchitectures=arm64-v8a \
  -Dorg.gradle.jvmargs="-Xmx4g -XX:MaxMetaspaceSize=1g" \
  -Dorg.gradle.java.installations.paths=/usr/lib/jvm/java-17-openjdk-amd64,/usr/lib/jvm/java-21-openjdk-amd64 \
  -Dorg.gradle.java.installations.auto-download=false \
  --no-daemon --console=plain
```

- `arm64-v8a` seulement : APK plus léger, build plus rapide.
- Résultat : `mobile/android/app/build/outputs/apk/release/app-release.apk`.
- `android/local.properties` (ignoré par git) contient `sdk.dir=/opt/android-sdk`.
- Si un 429 survient encore : relancer. Le cache Gradle (`~/.gradle/caches`) conserve ce qui est téléchargé et chaque tentative avance.

## Notifications push (Firebase)

Le plugin Gradle Google Services n'est appliqué que si `mobile/android/app/google-services.json` existe. Ce fichier (projet Firebase, package `com.tontinepro.app`) n'est pas dans le dépôt : le copier aussi dans `mobile/google-services.json` pour `expo prebuild`. Sans lui, l'APK se compile mais n'a pas de notifications. Côté serveur, la variable Render `FIREBASE_CREDENTIALS` reçoit le JSON d'une clé de compte de service (autre fichier).

## Limites

- L'APK est signé avec la clé **debug** : suffisant pour une installation manuelle, **refusé par Google Play**. Pour Play : `./gradlew bundleRelease` (AAB) signé avec une clé d'envoi gardée hors du dépôt.
- Sans `google-services.json`, aucune notification push (Firebase).
- Le script d'initialisation et le cache sont propres à la session : à recréer si le conteneur est recréé.

## Annexe : `~/.gradle/init.d/central-mirror.gradle`

```groovy
// Environnement cloud : Maven Central limite le débit (HTTP 429) pour l'adresse partagée.
// Avec l'accord explicite de l'utilisateur, on redirige Maven Central vers le miroir de Google.
//
// - Dépôts de plugins (pluginManagement), dans cet ordre :
//     1. portail Gradle, limité aux « marqueurs de plugins » et au groupe org.gradle.toolchains
//        (ils n'y sont pas redirigés vers Maven Central) ;
//     2. miroir de Google (remplace Maven Central) ;
//     3. portail Gradle d'origine, en dernier recours, pour les plugins qui n'existent que chez lui.
// - Dépendances de build et de projet : Maven Central ET portail -> miroir (le portail redirige
//   lui-même vers Maven Central, donc vers le même 429).
// Configuration locale à cette machine, hors du dépôt.
def mirror = 'https://maven-central.storage-download.googleapis.com/maven2'
def portal = 'https://plugins.gradle.org/m2'
def ownRepos = ['plugin-portal-direct', 'central-mirror', 'plugin-portal-fallback']

def rewrite = { repos, boolean includePortal ->
    repos.configureEach { repo ->
        if (repo instanceof MavenArtifactRepository && !(repo.name in ownRepos)) {
            def url = repo.url.toString()
            if (url.startsWith('https://repo.maven.apache.org/maven2')
                    || url.startsWith('https://repo1.maven.org/maven2')
                    || (includePortal && url.startsWith(portal))) {
                repo.url = mirror
            }
        }
    }
}

beforeSettings { settings ->
    def plugins = settings.pluginManagement.repositories
    rewrite(plugins, false)
    rewrite(settings.dependencyResolutionManagement.repositories, true)

    plugins.maven {
        name = 'plugin-portal-direct'
        url = portal
        content {
            includeModuleByRegex('.*', '.*\\.gradle\\.plugin')
            includeGroup 'org.gradle.toolchains'
        }
    }
    plugins.maven { name = 'central-mirror'; url = mirror }
    plugins.maven { name = 'plugin-portal-fallback'; url = portal }
}

allprojects {
    rewrite(buildscript.repositories, true)
    rewrite(repositories, true)
}
```
