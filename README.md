<p align="center"><img src="plugin_info/somfytahoma_icon.png" width="120" alt="Icône du plugin"></p>

<h1 align="center">Jeedom – Somfy TaHoma</h1>

Plugin Jeedom gratuit pour piloter les volets et stores Somfy, avec retour de position.

📖 [Documentation complète](docs/fr_FR/index.md) · [Changelog](docs/fr_FR/changelog.md)

## Compatibilité

| Box Somfy | Cloud | Local |
|---|---|---|
| **Connectivity Kit** | Oui | **Non** (exclu par Somfy) |
| TaHoma Switch, TaHoma V2, Connexoon | Oui | Oui |

Jeedom 4.2 ou plus récent, Debian 11 ou plus récent. Aucune dépendance à installer.

## Installation depuis GitHub

1. Dans Jeedom, **Réglages → Système → Configuration → Mises à jour/Market** : activez la source **GitHub**.
2. **Plugins → Gestion des plugins → Ajouter depuis une autre source** :
   - Type de source : `GitHub`
   - ID logique du plugin : `somfytahoma`
   - Utilisateur ou organisation du dépôt : `abarthau`
   - Nom du dépôt : `Jeedom-Tahoma`
   - Branche : `main`
3. Activez le plugin, renseignez la configuration, puis cliquez sur **Synchroniser**.

## Installation manuelle

Copiez le contenu de ce dépôt dans `/var/www/html/plugins/somfytahoma` (le nom du dossier est obligatoire), puis donnez-le à l'utilisateur `www-data`.

## Tests

Les tests exécutent le plugin face à un serveur Somfy simulé, sans Jeedom ni box :

```
php tests/run.php
```

## Licence et mentions

GPL v3. Projet indépendant, sans lien avec Somfy. Somfy et TaHoma sont des marques de leur propriétaire.
Le fonctionnement de l'API cloud, non documentée par Somfy, s'appuie sur le projet libre [pyoverkiz](https://github.com/iMicknl/python-overkiz-api).
