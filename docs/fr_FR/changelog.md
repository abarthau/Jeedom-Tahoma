# Changelog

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
