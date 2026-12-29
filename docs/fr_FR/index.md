# Plugin Somfy TaHoma

Ce plugin pilote les volets et stores reliés à une box Somfy, et remonte leur état dans Jeedom.

## Cloud ou local ?

| Box Somfy | Cloud | Local |
|---|---|---|
| **Connectivity Kit** | Oui | **Non** |
| TaHoma Switch, TaHoma V2, Connexoon | Oui | Oui |
| Première TaHoma (boîtier carré) | Oui | Non |

Le mode local utilise le « mode développeur » de Somfy. [Somfy en exclut le Connectivity Kit](https://github.com/Somfy-Developer/Somfy-TaHoma-Developer-Mode#supported-gateways) : ce boîtier n'ouvre aucune API sur le réseau, et son adresse IP ne sert donc à rien ici. Il se pilote avec le compte Somfy, comme le fait l'application TaHoma. Une connexion Internet est alors nécessaire.

Si vous remplacez un jour le Connectivity Kit par une TaHoma Switch, il suffira de changer de mode et de relancer une synchronisation.

## Configuration

### Mode cloud

1. Mode de connexion : **Cloud Somfy**.
2. Saisissez l'e-mail et le mot de passe de l'application TaHoma (compte Somfy Europe). Le mot de passe est chiffré dans la base Jeedom.
3. Sauvegardez, puis cliquez sur **Tester la connexion**.

L'intervalle de lecture vaut 30 secondes par défaut. Il ne ralentit pas les commandes : dès qu'un volet est commandé depuis Jeedom, la lecture passe à 2 secondes pendant 90 secondes. Un volet manœuvré à la télécommande est vu au plus tard à la lecture suivante.

### Mode local

1. Dans l'application TaHoma, ouvrez les paramètres de la box et touchez 7 fois son code PIN pour activer le mode développeur.
2. Générez un token dans le menu du mode développeur. Il n'est affiché qu'une fois.
3. Dans Jeedom, saisissez l'adresse IP, le code PIN et le token. Réservez une adresse IP fixe à la box sur votre routeur.

Le certificat de la box est vérifié avec l'autorité officielle Overkiz et le code PIN. En cas d'erreur de certificat, contrôlez d'abord le PIN.

## Équipements

Dans **Plugins → Protocole domotique → Somfy TaHoma**, cliquez sur **Synchroniser**. Un équipement est créé pour chaque volet ou store. Vous pouvez renommer les équipements et les commandes : une nouvelle synchronisation conserve vos changements.

Un volet retiré de la box n'est jamais supprimé de Jeedom. Il devient indisponible, à vous de le supprimer.

Les portes de garage et les portails sont volontairement ignorés.

## Commandes

Seules les commandes acceptées par le moteur sont créées.

| Commande | Type | Rôle |
|---|---|---|
| Position | info | 0 = fermé, 100 = ouvert |
| Ouvert | info | 1 = ouvert, même partiellement |
| Ouvrir, Stop, Fermer | action | |
| Position favorite (My) | action | Rejoint la position « My » |
| Régler la position | action | 0 = fermé, 100 = ouvert |
| Régler la position (silencieux) | action | Vitesse lente, moteurs compatibles |
| Orientation des lames, Régler l'orientation | info, action | Lames orientables |
| En mouvement | info | |
| Valeur de la position favorite | info | |
| Signal radio, Batterie | info | En pourcentage |
| Disponible | info | 0 si la box ne joint plus le moteur |
| Dernière exécution | info | En cours, Terminé, Interrompu ou Échec avec la raison |
| Rafraîchir | action | Relit l'état connu de la box |

Pour un store banne, 100 signifie « entièrement déployé », et les commandes s'appellent Déployer et Rentrer.

**Moteurs RTS** : cette radio est à sens unique. Le moteur n'envoie aucun retour, il n'y a donc ni position ni état pour ces volets.

## Dépannage

| Message | Que faire |
|---|---|
| Identifiants Somfy refusés | Vérifiez que l'e-mail et le mot de passe ouvrent bien l'application TaHoma. Le démon attend une heure avant de réessayer, pour ne pas bloquer le compte : corrigez puis sauvegardez pour le relancer aussitôt. |
| Connexion impossible | En cloud, vérifiez l'accès Internet de Jeedom. En local, vérifiez l'adresse IP et le mode développeur. |
| Trop de tentatives, Too many requests | Augmentez l'intervalle de lecture. Le démon espace seul ses essais. |
| Un volet manque | Il doit être visible dans l'application TaHoma. La synchronisation note les équipements ignorés dans le log `somfytahoma`. |

Pour signaler un problème, passez le log en niveau **debug**, reproduisez, puis ouvrez un ticket. Le log ne contient ni mot de passe ni token, mais il contient le code PIN de la box (dans les identifiants d'équipements) : masquez-le avant de publier.
