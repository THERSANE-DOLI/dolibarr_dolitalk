# DoliTalk

Messagerie entre les utilisateurs de Dolibarr, aussi simple que celle d'un téléphone.

## Ce que fait cette version

- **Fil de la fiche** : sur chaque fiche (tiers, devis, commande, facture, produit, projet...), un bouton en bas à gauche ouvre le fil de discussion de cette fiche. On y écrit pour parler de l'objet avec ses collègues.
- Entrée envoie, Maj + Entrée va à la ligne. Les liens deviennent cliquables.
- Chacun peut modifier ou supprimer ses propres messages (survol du message). Un message supprimé laisse la mention « Message supprimé ».
- Le nombre de messages non lus du fil s'affiche sur le bouton.
- L'administrateur peut désactiver les fils des fiches (Configuration du module, « Fils des fiches ») pour réserver DoliTalk aux discussions entre collègues.

Les messages directs, les groupes et la bulle sur toutes les pages arrivent dans les versions suivantes.

## Droits

Aucun droit n'est donné par défaut. Accordez-les par utilisateur ou par groupe d'utilisateurs :

- **Utiliser les fils des fiches** : lire et écrire le fil des fiches que l'utilisateur peut ouvrir.
- **Utiliser la messagerie**, **Créer des groupes**, **Gérer tous les groupes** : pour les messages directs et les groupes (versions suivantes).

Un utilisateur rattaché à un tiers (compte client ou fournisseur) n'a jamais accès, même avec un droit coché. Le droit de lire la fiche est vérifié à chaque appel.

## Confidentialité

- Texte seulement : rien n'est interprété comme du HTML.
- Les messages restent dans la base de Dolibarr. Le service temps réel ne transporte que des numéros, jamais le texte.
- Un administrateur n'a pas d'écran pour lire les messages des autres.

## Temps réel

Avec le module **Temps réel** (mode Rapide ou Instantané), les nouveaux messages apparaissent aussitôt. Sans lui, un fil ouvert est rafraîchi toutes les 20 secondes et le nombre de non-lus toutes les minutes.

## Prérequis

Dolibarr 24 ou plus, ou Dolibarr 18 à 23 avec le module BackportDolContext.
