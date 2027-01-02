<p align="center"><img src="plugin_info/somfytahoma_icon.png" width="120" alt="Icône du plugin"></p>

<h1 align="center">Jeedom – Somfy TaHoma</h1>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/licence-GPL%20v3-blue.svg" alt="Licence GPL v3"></a>
  <img src="https://img.shields.io/badge/Jeedom-4.2%2B-green.svg" alt="Jeedom 4.2+">
  <img src="https://img.shields.io/badge/Debian-11%2B-red.svg" alt="Debian 11+">
  <img src="https://img.shields.io/badge/d%C3%A9pendances-aucune-brightgreen.svg" alt="Aucune dépendance">
  <a href="https://github.com/abarthau/Jeedom-Tahoma/releases"><img src="https://img.shields.io/github/v/tag/abarthau/Jeedom-Tahoma?label=version" alt="Version"></a>
</p>

<p align="center">
  Plugin Jeedom <b>gratuit</b> pour <b>piloter vos volets et stores Somfy</b>, avec retour de position.<br>
  Il fonctionne avec le <b>Connectivity Kit</b> et les box TaHoma.<br>
  📖 <a href="https://abarthau.github.io/Jeedom-Tahoma/fr_FR/">Documentation complète</a> · <a href="https://abarthau.github.io/Jeedom-Tahoma/fr_FR/changelog">Changelog</a>
</p>

## Fonctionnalités

- **Pilotage** : ouvrir, fermer, stop, position favorite (My), position de 0 à 100 %. Vitesse silencieuse et orientation des lames si le moteur les accepte.
- **Retour d'état** : position, mouvement, disponibilité, signal radio et batterie, y compris quand le volet est manœuvré à la télécommande.
- **Groupes** : « Tous les volets » est créé automatiquement, et vous composez les vôtres. La box reçoit un seul ordre pour tout le groupe.
- **Volets externes** : les volets de vos autres plugins Jeedom ont le même widget et rejoignent vos groupes.
- **Alertes d'échec** : un message Jeedom indique le volet et la raison, et une info « En échec » est utilisable en scénario.
- **Widgets paramétrables** pour vos designs : compact, façade ou liste, taille en pixels, couleurs et fond transparent, avec aperçu et modèles réutilisables. Sept couleurs de volet, dont trois bois, ou une couleur personnalisée.
- **Page Santé** : l'état de la connexion et de chaque volet.

Les moteurs **RTS** sont pilotables, mais cette radio à sens unique ne donne aucun retour d'état. Les portes de garage et les portails ne sont pas pris en charge.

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

## Dépannage

La [documentation](https://abarthau.github.io/Jeedom-Tahoma/fr_FR/#dépannage) explique les messages les plus courants. Si le problème persiste, [ouvrez un ticket](https://github.com/abarthau/Jeedom-Tahoma/issues/new/choose) avec un extrait du log en **debug**. Les tickets sont publics : masquez le code PIN de votre box.

## Tests

Les tests exécutent le plugin face à un serveur Somfy simulé, sans Jeedom ni box :

```
php tests/run.php
```

## Licence et mentions

GPL v3. Projet indépendant, sans lien avec Somfy. Somfy et TaHoma sont des marques de leur propriétaire.
Le fonctionnement de l'API cloud, non documentée par Somfy, s'appuie sur le projet libre [pyoverkiz](https://github.com/iMicknl/python-overkiz-api).
