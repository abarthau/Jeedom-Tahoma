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

Chaque type d'équipement a sa propre image dans la page du plugin : volet, groupe, store banne, pergola, etc. Une image que vous choisissez vous-même dans la **Configuration avancée** de l'équipement est conservée, si votre version de Jeedom le permet.

## Volets externes

Un volet externe donne à un volet d'un autre plugin le même widget qu'à vos Somfy. Il relaie les ordres et la position : le volet d'origine, ses réglages et ses scénarios ne changent pas. Il n'a pas besoin de la box Somfy.

1. Dans la page du plugin, cliquez sur **Ajouter un volet externe**.
2. Cochez les volets trouvés et cliquez sur **Ajouter les volets cochés**. Jeedom les reconnaît à leurs types génériques. Si un volet n'apparaît pas, créez un volet vide.
3. Ouvrez le volet, contrôlez ou choisissez ses commandes, puis sauvegardez.

| Réglage | Rôle |
| --- | --- |
| Ouvrir, Stop, Fermer, Position favorite | Commandes action à relayer |
| Régler la position | Commande action de type curseur. Sans Ouvrir ni Fermer, elle sert aussi à ouvrir et fermer |
| Position ou état | Commande info : position en %, ou état ouvert / fermé |
| Position inversée | À cocher si l'autre plugin compte 100 pour un volet fermé |
| Supposer la position | Sans commande de position, affiche celle du dernier ordre envoyé par Jeedom. Elle est fausse si le volet est actionné autrement |

À savoir :

- un module qui pilote plusieurs volets n'est trouvé qu'une fois : ajoutez les autres avec un volet vide ;
- le plugin ne sait pas quand un volet externe est en mouvement : un clic sur son dessin ouvre ou ferme, mais ne l'arrête pas. Utilisez le bouton Stop ;
- un volet externe actif de type volet fait partie du groupe **Tous les volets** ;
- dans un groupe mixte, la box reçoit un seul ordre pour les Somfy, et chaque autre volet reçoit le sien.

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

L'onglet **Tuile** de chaque volet et de chaque groupe règle son apparence. L'**aperçu**, visible aussi dans l'onglet **Equipement**, suit vos réglages avant la sauvegarde. Il ne commande jamais les volets.

| Présentation | Affichage |
| --- | --- |
| Compacte | Un dessin et l'état. Pour un groupe, le dessin montre la position moyenne |
| Façade | Un dessin par volet, côte à côte ou en grille (**Volets par ligne**) |
| Liste | Une ligne par volet |

Vous pouvez aussi :

- masquer le titre, les noms, les positions, l'état, les boutons ou le curseur ;
- ajouter des boutons à chaque volet d'un groupe ;
- ouvrir ou fermer un volet en cliquant sur son dessin (un clic pendant le mouvement l'arrête). Sans effet sur un volet RTS, dont la position est inconnue ;
- choisir les couleurs, l'opacité du fond, l'arrondi, l'espacement et la taille du texte.

**Curseur** : en haut, le volet est ouvert ; en bas, il est fermé. Faites glisser la poignée ou touchez directement la hauteur voulue : l'ordre part quand vous relâchez. Pour un store banne, le haut correspond à la toile rentrée.

**Bouton vent** (commande **Position favorite (My)**) : envoie le volet à la position enregistrée dans son moteur, par exemple l'aération. C'est la même que celle de la touche **my** de l'interrupteur ou de la télécommande. Dans un groupe, chaque volet rejoint la sienne.

Selon le volet, le plugin utilise la commande « my », sinon la position nommée `favorite1`, sinon `ventilation`. Celles que la box annonce sont affichées dans la page du volet, ligne **Positions nommées**, après une synchronisation. S'il n'y en a aucune, remplissez **Position d'aération (%)** dans la même page et sauvegardez : le bouton apparaît et envoie le volet à cette position. Ce réglage passe avant la position du volet.

**Bouton plume** : il montre la vitesse en cours, et un clic en change. Plume sur fond bleu : vitesse lente, plus silencieuse. Plume barrée : vitesse normale. Le réglage est gardé par le moteur : il vaut pour les ordres suivants, y compris ceux de l'interrupteur ou de l'application Somfy. Dans un groupe, il s'applique à tous les volets qui l'acceptent, et la plume n'est bleue que s'ils sont tous en vitesse lente. Certains volets n'annoncent pas ce réglage à la box : le bouton montre alors le dernier ordre envoyé par Jeedom.

**Dans un design**, vous pouvez aussi masquer des éléments pour ce design seulement, dans les **Paramètres d'affichage** de l'équipement. Chaque commande masquée retire son élément :

| Commande masquée | Élément retiré |
|---|---|
| Position | Dessin du volet et pourcentage (dans une façade ou une liste de groupe, le pourcentage seul) |
| Ouvert | Texte d'état (« Ouvert », « Fermé »…) |
| Régler la position | Curseur |
| Ouvrir, Stop, Fermer, Position favorite, Vitesse lente | Bouton correspondant |

Pour retirer un seul bouton, décochez **Afficher** sur la commande correspondante. Un symbole changé sur la commande l'est aussi dans la tuile. Pour retrouver l'affichage standard de Jeedom, désactivez le template de widget dans la **Configuration avancée** de l'équipement.

### Taille en pixels

Remplissez **Largeur × hauteur**. La tuile garde alors exactement cette taille, et la redimensionner à la souris n'a plus d'effet. Laissez les champs vides pour garder la souris. Sur le dashboard, Jeedom place les tuiles sur une grille : une taille libre peut laisser un espace autour de la tuile. La version mobile ignore cette taille.

### Réutiliser les réglages d'une tuile

En bas à droite de l'onglet **Tuile** :

- **Appliquer à** : cochez d'autres volets ou groupes, puis cliquez sur **Appliquer**. Ils reçoivent immédiatement les réglages affichés à l'écran. L'équipement ouvert, lui, reste à sauvegarder.
- **Nouveau modèle** : donnez un nom aux réglages affichés et enregistrez-les. Pour s'en servir ailleurs, ouvrez un autre équipement, choisissez le modèle, cliquez sur **Utiliser**, contrôlez l'aperçu et sauvegardez.

La présentation, la taille, le contenu masqué et les couleurs sont repris. Le titre, les volets d'un groupe, leur ordre et leurs noms courts ne le sont pas.

Un modèle est une copie : le modifier ou le supprimer ne change pas les tuiles déjà réglées. Pour les mettre à jour, utilisez **Appliquer à**.

### Exemple : l'étage, côté ouest

1. **Ajouter un groupe**, nommé « Étage ouest ».
2. Cochez les volets, donnez-leur un nom court et un **ordre** de gauche à droite.
3. Onglet **Tuile** : présentation **Façade**, 420 × 180 px, fond **Transparent**, et masquez ce qui est inutile.
4. Sauvegardez, puis ajoutez l'équipement « Étage ouest » à votre design.

### Couleur du volet

Le volet dessiné dans la tuile peut être gris clair, blanc, gris anthracite, marron, bois clair, bois chêne doré, bois foncé (noyer) ou d'une couleur personnalisée.

- **Pour tous les volets** : configuration du plugin, **Couleur des volets dans les tuiles**.
- **Pour un seul volet ou un groupe** : onglet **Tuile**, **Couleurs**, **Volets**. Ce choix passe avant celui du plugin. La couleur d'un groupe s'applique à tous ses volets dans sa tuile ; sans couleur, chacun garde la sienne.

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
| Vitesse lente, Vitesse normale | action | Volets `ogp:Shutter`. Réglage gardé par le moteur |
| Vitesse lente active | info | 1 = vitesse lente |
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
