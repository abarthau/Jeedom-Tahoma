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

L'intervalle de lecture vaut 30 secondes par défaut. Il ne ralentit pas les commandes : dès qu'un volet est commandé depuis Jeedom, la lecture passe à 2 secondes jusqu'à la fin du mouvement (90 secondes au maximum). Un volet manœuvré à la télécommande est vu au plus tard à la lecture suivante.

### Mode local

1. Dans l'application TaHoma, ouvrez les paramètres de la box et touchez 7 fois son code PIN pour activer le mode développeur.
2. Générez un token dans le menu du mode développeur. Il n'est affiché qu'une fois.
3. Dans Jeedom, saisissez l'adresse IP, le code PIN et le token. Réservez une adresse IP fixe à la box sur votre routeur.

Le certificat de la box est vérifié avec l'autorité officielle Overkiz et le code PIN. En cas d'erreur de certificat, contrôlez d'abord le PIN.

## Équipements

Dans **Plugins → Protocole domotique → Somfy TaHoma**, cliquez sur **Synchroniser**. Un équipement est créé pour chaque volet ou store. Vous pouvez renommer les équipements et les commandes : une nouvelle synchronisation conserve vos changements.

Un volet retiré de la box n'est jamais supprimé de Jeedom. Il devient indisponible, à vous de le supprimer.

Les portes de garage et les portails sont volontairement ignorés.

## Groupes

Le groupe **Tous les volets** est créé dès que vous avez au moins deux volets. Il comprend tous les volets actifs, y compris ceux ajoutés plus tard, mais ni les stores, ni les pergolas, ni les fenêtres. Si vous le supprimez, il n'est pas recréé.

Pour composer un groupe (« Étage », « Façade sud »…) :

1. Dans la page du plugin, cliquez sur **Ajouter un groupe** et nommez-le.
2. Cochez les volets, puis sauvegardez.

Préférez un groupe à une suite de commandes dans un scénario : la box reçoit un seul ordre pour tous les volets.

| Commande du groupe | Type | Rôle |
|---|---|---|
| Ouvrir, Stop, Fermer, Position favorite (My), Régler la position | action | Comme pour un volet |
| Position moyenne | info | Moyenne des volets qui donnent leur position |
| Au moins un ouvert | info | 1 si un volet n'est pas fermé |
| Nombre d'ouverts | info | |
| Tous disponibles | info | 0 si un volet est injoignable |
| En échec | info | 1 si un volet est en échec |

Un volet RTS du groupe ignore une position intermédiaire, mais il suit 0 % et 100 %.

## Tuile

Chaque volet a une tuile compacte. Pour en retirer un bouton ou le curseur, décochez **Afficher** sur la commande correspondante. Pour retrouver l'affichage standard de Jeedom, désactivez le template de widget dans la **Configuration avancée** de l'équipement.

### Couleur du volet

Le volet dessiné dans la tuile peut être gris clair, blanc, gris anthracite, marron, bois clair, bois chêne doré, bois foncé (noyer) ou d'une couleur personnalisée.

- **Pour tous les volets** : configuration du plugin, **Couleur des volets dans les tuiles**.
- **Pour un seul volet ou un groupe** : page de l'équipement, **Couleur dans la tuile**. Ce choix passe avant celui du plugin.

Rechargez le tableau de bord après un changement de la couleur par défaut. Un store banne garde sa toile rayée, sauf si vous lui choisissez une couleur.

## Alertes d'échec

Quand un volet ne répond pas ou se bloque, le plugin crée un message Jeedom et passe l'info **En échec** à 1. Elle revient à 0 à la prochaine commande réussie. Un arrêt volontaire n'est pas un échec. Les messages se désactivent dans la configuration du plugin ; l'info, elle, reste à jour.

## Page Santé

Le bouton **Santé** de la page du plugin affiche l'état de la connexion et celui de chaque volet. La page Santé de Jeedom signale aussi les volets injoignables ou en échec.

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
| En échec | info | 1 si la dernière commande a échoué |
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
