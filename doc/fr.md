# DoliTalk

Messagerie entre les utilisateurs de Dolibarr, aussi simple que celle d'un téléphone.

## La bulle

Une bulle ronde en bas à gauche de toutes les pages de Dolibarr ouvre la messagerie. Son badge rouge compte les messages non lus. Le panneau a trois onglets :

- **Cette fiche** (sur une fiche seulement) : le fil de discussion de la fiche (tiers, devis, commande, facture, produit, projet...), pour parler de l'objet avec ses collègues.
- **Discussions** : vos discussions avec vos collègues, les non lues en premier, avec le dernier message.
- **Collègues** : tapez un nom pour trouver un collègue, un clic ouvre la discussion avec lui. La discussion existe dès le premier message.

Le panneau se redimensionne par ses bords : assez large, il affiche la liste à gauche et la conversation à droite. Le bouton **Agrandir** passe à une grande taille.

## Écrire

- Entrée envoie, Maj + Entrée va à la ligne. Les liens deviennent cliquables.
- Chacun peut modifier ou supprimer ses propres messages (survol du message). Un message supprimé laisse la mention « Message supprimé ».
- Avec le module **Temps réel** en mode Instantané, « X écrit… » s'affiche pendant que votre collègue tape.
- La cloche de l'en-tête met une discussion **en sourdine** : ni son ni portrait pour elle, ses messages restent comptés en gris.

## Quand un message arrive

- **Panneau fermé** : le portrait de votre collègue apparaît au-dessus de la bulle, avec son nombre de messages. Au survol, les portraits s'écartent et montrent les noms ; un clic ouvre la discussion. Pour fermer un portrait sans lire, restez une seconde dessus (ou appuyez sur Maj) et cliquez sur la croix : la discussion reste non lue. Les portraits restent d'une page à l'autre.
- **Son** : un son prévient d'un message que vous ne voyez pas arriver. Il ne sonne qu'une fois, dans l'onglet que vous regardez (sinon le dernier utilisé), même avec plusieurs onglets Dolibarr ouverts. Le navigateur ne joue un son qu'après un premier clic dans la page.

## Réglages de chacun

La roue dentée du panneau ouvre vos réglages :

- **Sons** : les couper, et régler le volume du son des messages directs et de celui des fils de fiches (bouton Écouter).
- **Bulle** : la déplacer, la replier sur le bord, la remettre à sa place. Repliée, elle devient une languette au bord de l'écran : un clic ouvre la messagerie, on la fait glisser le long du bord pour la placer, et « Déplier la bulle » (clic droit) la remet en rond.

Maintenez la touche **Échap** : la bulle et la messagerie s'effacent le temps de voir la page, et reviennent au relâchement (rien n'est fermé).

Les mêmes actions sont dans le menu du **clic droit** sur la bulle (appui long sur un écran tactile). Pour déplacer : choisissez « Déplacer la bulle », puis glissez-la (ou utilisez les flèches, Entrée pour valider, Échap pour annuler). Elle s'accroche au coin le plus proche et garde sa place quand la fenêtre change de taille. Vos réglages vous suivent sur tous vos postes.

## Statut et présence

Un point de couleur sur les portraits montre si un collègue est là : **en ligne** (vert), **absent** (orange, après 10 minutes sans activité), **occupé** (rouge), **en congé** (violet, d'après un congé validé du module Congés), **hors ligne** (rond gris). Votre propre statut est sur la bulle.

- Cliquez sur votre point dans l'en-tête du panneau (ou faites un clic droit sur la bulle) pour choisir votre statut : automatique, absent, occupé ou invisible, avec une durée et un message personnel (« En réunion jusqu'à 15 h »).
- **Occupé** et **En congé** coupent les sons, les notifications et l'animation des têtes ; vos messages arrivent quand même. Celui qui vous écrit voit que vous lirez plus tard.
- **Invisible** : vous apparaissez hors ligne mais vous pouvez lire et écrire.
- L'administrateur peut masquer la présence pour tout le monde. Seule la dernière activité est gardée, sans historique.

## Déplacer le panneau

Une fois ouvert, le panneau se déplace en le tirant par son en-tête (ou Alt + flèches). Il reste entier à l'écran, sous le menu du haut, et retrouve sa place sur tous vos postes. Tirez un bord ou un coin pour changer sa taille (Alt + Maj + flèches au clavier) ; dès 560 px de large, la liste et la conversation s'affichent côte à côte. Le bouton Agrandir passe à une grande taille et revient ; double-clic sur un coin pour la taille par défaut. Double-clic sur l'en-tête (ou « Rattacher le panneau à la bulle » dans le menu de la bulle) pour le remettre à côté de la bulle.

## Bulles d'autres modules

Si un autre module pose une bulle dans le même coin, les deux se rangent côte à côte, toujours dans le même ordre. Une bulle que vous avez déplacée vous-même ne bouge plus.

## Configuration (administrateur)

- **Fils des fiches** : à désactiver pour réserver DoliTalk aux discussions entre collègues.
- **Messages qu'un utilisateur peut envoyer par minute** : protection contre un envoi en boucle (20 par défaut).
- **Distance de la bulle** au bord gauche et au bas de l'écran (20 px par défaut).
- **Afficher la présence des collègues** : Non pour que personne ne voie le statut des autres.
- **Les utilisateurs peuvent déplacer la bulle** : Non pour imposer sa place (chacun peut toujours la replier).

## Droits

Aucun droit n'est donné par défaut. Accordez-les par utilisateur ou par groupe d'utilisateurs :

- **Utiliser la messagerie** : onglets Discussions et Collègues. Seuls les utilisateurs qui ont ce droit apparaissent dans Collègues et peuvent recevoir un message.
- **Utiliser les fils des fiches** : lire et écrire le fil des fiches que l'utilisateur peut ouvrir.
- **Créer des groupes**, **Gérer tous les groupes** : pour les groupes (version suivante).

Un utilisateur rattaché à un tiers (compte client ou fournisseur) n'a jamais accès, même avec un droit coché. Si un collègue perd son accès, la discussion avec lui reste lisible mais on ne peut plus lui répondre.

## Confidentialité

- Texte seulement : rien n'est interprété comme du HTML.
- Les messages restent dans la base de Dolibarr. Le service temps réel ne transporte que des numéros, jamais le texte.
- Un administrateur n'a pas d'écran pour lire les messages des autres.

## Temps réel

Avec le module **Temps réel** (mode Rapide ou Instantané), les nouveaux messages apparaissent aussitôt. Sans lui, une discussion ouverte est rafraîchie toutes les 20 secondes et les non-lus toutes les minutes.

## Prérequis

Dolibarr 24 ou plus, ou Dolibarr 18 à 23 avec le module BackportDolContext.
