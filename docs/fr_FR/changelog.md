# Changelog

## 1.6.1

- Correction : dans un design, les commandes masquées depuis les **Paramètres d'affichage** de l'équipement sont maintenant masquées dans la tuile. S'il ne reste que des boutons, ils occupent toute la tuile.

## 1.6.0

- **Vitesse lente** sur les volets récents (modèle `ogp:Shutter`) : un bouton dans la tuile l'active (plume sur fond bleu) ou la désactive (plume barrée), sur un volet ou sur un groupe entier. Trois commandes sont créées pour vos scénarios. Cliquez sur **Synchroniser** après la mise à jour.

## 1.5.1

- **Bouton vent sur les volets récents** (modèle `ogp:Shutter`) : ils n'acceptent pas la commande « my », mais leur position favorite ou d'aération est maintenant utilisée. Cliquez sur **Synchroniser** après la mise à jour.
- **Position d'aération (%)** : nouveau réglage dans la page de chaque volet, si la box n'annonce aucune position ou si vous en préférez une autre. Fonctionne aussi pour les volets externes qui savent régler leur position.

## 1.5.0

- **Volets externes** : ajoutez les volets de vos autres plugins Jeedom, quelle que soit leur marque. Ils ont le même widget que vos Somfy.
- **Groupes mixtes** : Somfy et autres marques dans un même groupe, avec des boutons communs.
- **Curseur vertical** dans les tuiles : volet ouvert en haut, fermé en bas. Le pourcentage s'affiche pendant le réglage et l'ordre part au relâchement.
- **Position favorite (My)**, souvent réglée pour l'aération : symbole vent au lieu de l'étoile, et bouton affiché sur tous les volets et groupes qui l'acceptent. Un symbole que vous avez choisi est conservé.
- Correction : dans une façade peu haute, les noms des volets ne sont plus rognés.

À savoir : un volet externe de type volet rejoint aussi le groupe **Tous les volets**, donc les scénarios qui l'utilisent.

## 1.4.0

- **Images par type d'équipement** : volet roulant, volet à lames, volet battant, store, brise-soleil, store banne, rideau, pergola, fenêtre et groupe se distinguent dans la page du plugin.

## 1.3.0

- **Appliquer à** : copiez les réglages d'une tuile sur d'autres volets ou groupes, en une fois.
- **Modèles de tuile** : enregistrez des réglages sous un nom et réutilisez-les sur n'importe quel équipement.
- Correction : l'ajout d'un groupe échouait avec l'erreur MySQL « Unknown column 'clientOptions' ».

## 1.2.0

- **Widgets paramétrables** : nouvel onglet **Tuile** sur chaque volet et chaque groupe. Trois présentations (compacte, façade, liste), taille au pixel près, éléments à masquer, couleurs, fond transparent.
- **Groupes** : ordre et nom court de chaque volet, boutons par volet, clic sur un dessin pour ouvrir ou fermer.
- **Aperçu** de la tuile dans la page de chaque équipement, mis à jour pendant les réglages.
- **Symboles** sur toutes les commandes. Ceux que vous aviez choisis sont conservés.

À savoir : les volets d'un groupe sont maintenant classés par ordre alphabétique, sauf si vous choisissez un ordre.

## 1.1.0

- **Groupes de volets** : « Tous les volets » est créé automatiquement, et vous pouvez composer les vôtres. Un groupe envoie un seul ordre à la box.
- **Alerte en cas d'échec** : message Jeedom (désactivable) et nouvelle info « En échec » sur chaque volet et chaque groupe. La raison est écrite en français.
- **Tuile compacte** avec dessin du volet, position, boutons et curseur. Sept couleurs de volet, dont trois bois, ou une couleur personnalisée.
- **Page Santé** : disponibilité, signal radio, batterie et dernière exécution de chaque volet.
- **Moins de requêtes vers Somfy** : la lecture rapide s'arrête dès la fin du mouvement.

À savoir : le texte de « Dernière exécution » en cas d'échec change (« Échec : le moteur ne répond pas » au lieu de « Échec ACTUATORNOANSWER »). En scénario, utilisez plutôt l'info « En échec ».

## 1.0.0

Première version.

- Connexion par le cloud Somfy (Connectivity Kit et autres box) ou en local (TaHoma Switch, TaHoma V2, Connexoon).
- Volets roulants, volets battants, stores, brise-soleil, rideaux, pergolas et fenêtres motorisées.
- Ouvrir, fermer, stop, position favorite (My), position, position silencieuse et orientation, selon le moteur.
- Retour d'état : position, ouverture, mouvement, disponibilité, signal radio, batterie, résultat de la dernière exécution.
