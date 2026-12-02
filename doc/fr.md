# DoliTalk

Messagerie entre les utilisateurs de Dolibarr, aussi simple que celle d'un téléphone.

## La bulle

Une bulle ronde en bas à gauche de toutes les pages de Dolibarr ouvre la messagerie. Son badge rouge compte les messages non lus ; un clic droit sur la bulle propose **Tout marquer comme lu**. Le panneau a trois onglets :

- **Cette fiche** (sur une fiche seulement) : le fil de discussion de la fiche (tiers, devis, commande, facture, produit, projet...), pour parler de l'objet avec ses collègues.
- **Discussions** : vos discussions avec vos collègues, les non lues en premier, avec le dernier message.
- **Collègues** : tapez un nom pour trouver un collègue, un clic ouvre votre discussion. La discussion existe dès le premier message.

Le panneau se redimensionne par ses bords : assez large, il affiche la liste à gauche et la conversation à droite. Le bouton **Agrandir** passe à une grande taille.

## Écrire

- Entrée envoie, Maj + Entrée va à la ligne. Les liens deviennent cliquables.
- Chacun peut modifier ou supprimer ses propres messages (survol du message). Un message supprimé laisse la mention « Message supprimé ».
- Avec le module **Temps réel** en mode Instantané, « X écrit… » s'affiche pendant que votre collègue tape.
- La cloche de l'en-tête met une discussion **en sourdine** : ni son ni portrait pour elle, ses messages restent comptés en gris.
- **Répondre** à un message (survol du message, flèche) : il s'affiche cité au-dessus de votre réponse ; un clic sur la citation remonte au message.
- **Mentionner** un collègue : tapez **@** puis le début de son nom et choisissez-le (flèches et Entrée, ou clic). Le son « Mention » retentit chez ce collègue même si la discussion est en sourdine. Sur le fil d'une fiche, seuls les collègues qui peuvent ouvrir cette fiche sont proposés ; un collègue mentionné suit ensuite le fil.
- Une **référence** précédée de **#** (#PR2611-0042, #CO2611-0001, une référence de produit…) devient un lien vers sa fiche pour ceux qui ont le droit de l'ouvrir ; pour les autres, elle reste du texte.
- **Réagir** à un message (survol, visage) : 👍 ❤️ 😂 😮 😢 🙏, une réaction par personne ; la même à nouveau la retire. Le survol d'une réaction montre qui l'a mise.
- **Joindre des fichiers** : trombone, glisser-déposer sur la conversation, ou coller une capture d'écran (Ctrl + V). Les images s'affichent en vignette. Un clic ouvre l'image ou le PDF par-dessus la page (flèches pour passer d'une image à l'autre du message, téléchargement, ouverture dans un onglet) ; avec le module Atelier documents (DocStudio), sa visionneuse s'ouvre, aussi pour les fichiers Office, CSV et texte. Les autres fichiers se téléchargent. Sur un téléphone appairé, les PDF se téléchargent. Taille maximale et contrôles (antivirus, fichiers exécutables) : ceux de la configuration de Dolibarr ; 10 fichiers au plus par message. Supprimer le message supprime ses fichiers.
- Les **fils des fiches** où vous avez écrit ou été mentionné apparaissent dans Discussions ; un clic ouvre la fiche avec son fil. La cloche de l'en-tête du fil arrête ou reprend ce suivi.
- **Fils liés** : sur une fiche, le bouton **Fils liés (n)** sous l'en-tête liste les fils des fiches autour d'elle : les objets liés dans Dolibarr (le devis d'une commande, ses factures, ses expéditions...), son tiers et son projet ; sur un tiers ou un projet, ses fiches qui ont un fil. Seuls les fils qui ont des messages et dont vous pouvez ouvrir la fiche sont montrés. Un clic ouvre le fil dans le panneau, **Retour à** ramène au fil de la fiche. Panneau large : la liste s'affiche à gauche.
- **Brouillon** : un message commencé et pas envoyé reste dans le champ de sa discussion, avec le message auquel vous répondiez : fermez le panneau, passez à une autre discussion ou changez de page, il revient à la réouverture. La liste Discussions l'affiche (« Brouillon : » et son début). Il est gardé dans ce navigateur seulement (pas sur un autre poste ni sur le téléphone), sans les fichiers joints, et disparaît à l'envoi, quand le champ est vidé ou au bout de 30 jours.

## Quand un message arrive

- **Panneau fermé** : le portrait de votre collègue apparaît au-dessus de la bulle, avec son nombre de messages. Au survol, les portraits s'écartent et montrent les noms ; un clic ouvre la discussion. Pour fermer un portrait sans lire, restez une seconde dessus (ou appuyez sur Maj) et cliquez sur la croix : la discussion reste non lue. Les portraits restent d'une page à l'autre.
- **Aperçu** : si c'est le seul message non lu de la discussion, il s'affiche dans une bulle à côté du portrait (3 lignes au plus). La croix le marque comme lu, le portrait reste pour répondre ; un clic sur le texte ouvre la discussion ; Le clic droit sur un portrait ou sa bulle (appui long sur un écran tactile) ouvre ses options : ouvrir la discussion, marquer comme lu, ne plus afficher l'aperçu (ou le remettre), mettre en sourdine, fermer le portrait. Dans vos réglages : toutes les discussions, discussions directes et mentions, ou jamais ; les discussions coupées s'y réaffichent. Pas de bulle avec le statut Occupé ou En congé.
- **Son** : un son prévient d'un message que vous ne voyez pas arriver. Il ne sonne qu'une fois, dans l'onglet que vous regardez (sinon le dernier utilisé), même avec plusieurs onglets Dolibarr ouverts. Le navigateur ne joue un son qu'après un premier clic dans la page.

**Rechercher** : le champ en haut de Discussions cherche dans vos messages directs, vos groupes et les fils de fiches que vous suivez (deux lettres au moins, un nom trouve aussi ses mentions). Un clic ouvre la discussion sur le message trouvé.

## Chercher dans une discussion

La loupe de l'en-tête d'une discussion cherche dans celle-ci seulement : « 3 / 12 », Entrée pour la précédente plus ancienne, Maj+Entrée pour la plus récente, Échap pour fermer. Les mots trouvés sont surlignés ; sur grand écran, la colonne Détails liste les résultats. Les fichiers sont trouvés par leur nom, ici comme dans la recherche de toutes les discussions.

## Groupes

Avec le droit **Créer des groupes**, le bouton **Nouveau groupe** de l'onglet Discussions crée une discussion à plusieurs : donnez-lui un nom, puis

- **choisissez des collègues** : les membres sont fixes, les administrateurs du groupe en ajoutent ou en retirent ensuite ;
- ou **suivez un groupe d'utilisateurs** de Dolibarr : qui entre dans ce groupe d'utilisateurs rejoint la discussion, qui en sort la quitte. Une tâche planifiée rattrape le reste chaque heure (droit donné ou retiré, utilisateur réactivé).

Le bouton **Membres** de l'en-tête d'un groupe ouvre sa fiche : membres, renommer, ajouter des membres, nommer d'autres administrateurs, retirer quelqu'un, archiver. Un groupe archivé reste lisible mais plus personne n'y écrit ; il peut être désarchivé.

Chacun peut **quitter** un groupe. Ce choix est retenu : un groupe qui suit un groupe d'utilisateurs ne le remet pas dedans. Les groupes quittés et archivés sont repliés en bas de la liste des discussions, avec un bouton **Rejoindre** pour revenir. Quelqu'un retiré par un administrateur ne peut pas revenir de lui-même.

## Appels

Si l'administrateur a choisi un **service de visio** (Jitsi Meet), les boutons **Appel vocal** et **Appel vidéo** apparaissent dans l'en-tête d'une discussion directe ou d'un groupe (jamais dans le fil d'une fiche).

- L'appel s'ouvre dans une **fenêtre à part** chez le service : vous continuez à travailler dans Dolibarr. DoliTalk ne transporte ni la voix ni la vidéo et n'enregistre rien.
- Il laisse un message dans la discussion avec **Rejoindre**, valable 3 heures.
- Les membres connectés entendent une **sonnerie** d'environ 30 s, une seule fois, avec Rejoindre et Ignorer ; DoliTalk fermé, une notification système (si activée). Rien en Occupé, En congé, ou pour une discussion en sourdine.
- Le son « Appel » se règle comme les autres sons.

**Votre propre serveur Jitsi** : le dossier `dev/jitsi/` du module installe Jitsi Meet avec Docker sur un serveur de l'entreprise, de sorte que seuls les utilisateurs de Dolibarr ouvrent des salles (jeton signé). `dev/jitsi/jitsi.sh init https://meet.example.com`, `start`, puis `dolibarr` affiche ce qu'il faut saisir dans la configuration. Détails : `dev/jitsi/README.md`.

## Réglages de chacun

La roue dentée du panneau ouvre vos réglages :

- **Sons** : les couper, et régler le volume de chacun des trois sons : message direct, groupe et fil de fiche, mention de vous (bouton Écouter).
- **Notifications** : une notification du navigateur quand Dolibarr n'est pas au premier plan (le navigateur demande votre accord une fois). Rien avec le statut Occupé ou En congé.
- **Bulle** : la déplacer, la replier sur le bord, la remettre à sa place. Repliée, elle devient une languette au bord de l'écran : un clic ouvre la messagerie, on la fait glisser le long du bord pour la placer, et « Déplier la bulle » (clic droit) la remet en rond.

Maintenez la touche **Échap** : la bulle et la messagerie s'effacent le temps de voir la page, et reviennent au relâchement (rien n'est fermé).

Les mêmes actions sont dans le menu du **clic droit** sur la bulle (appui long sur un écran tactile). Pour déplacer : maintenez la bulle enfoncée un instant puis glissez-la, ou choisissez « Déplacer la bulle » puis glissez-la (ou utilisez les flèches, Entrée pour valider, Échap pour annuler). Elle s'accroche au coin le plus proche et garde sa place quand la fenêtre change de taille. Vos réglages vous suivent sur tous vos postes.

## Application

DoliTalk s'ouvre aussi en **application** : une fenêtre à lui, sans les menus de Dolibarr, avec son icône dans la barre des tâches et le nombre de messages non lus dessus.

- Menu de la bulle (clic droit) ou réglages : **Ouvrir l'application**, puis **Installer DoliTalk sur cet ordinateur** (Chrome ou Edge, sous Windows et Linux).
- **Installer sur mon téléphone** : un QR code à scanner avec l'appareil photo, valable une fois, 5 minutes. Le téléphone demande à se connecter et affiche un **nombre à 2 chiffres** ; votre ordinateur propose 3 nombres : touchez celui du téléphone (ou « Ce n'est pas mon téléphone »). Rien n'est connecté sans ce choix, et un mauvais nombre refuse le téléphone : si le QR code a été vu par quelqu'un d'autre (partage d'écran), votre téléphone n'affiche aucun nombre. Le téléphone n'ouvre ensuite **que DoliTalk**, sans session Dolibarr : une fiche (facture, devis...) s'ouvre dans le navigateur et demande la connexion habituelle. Il reste connecté tant qu'il sert (30 jours sans usage par défaut, 180 jours au plus) et tombe tout seul au changement de mot de passe, à la désactivation du compte ou au retrait de l'accès. Réglages, **Mes téléphones** : voir et déconnecter vos téléphones. Ensuite, Android propose « Installer » ; sur iPhone (iOS 16.4 ou plus), Safari, bouton Partager, puis « Sur l'écran d'accueil ». Sans le module Temps réel 1.3 (ou si l'administrateur a coupé les appareils de confiance), le QR code porte seulement l'adresse et le téléphone se connecte avec votre identifiant et votre mot de passe.
- Une fiche (#référence, fil de fiche) s'ouvre dans le navigateur, pas dans l'application.
- **Notifications même DoliTalk fermé** (avec le module Temps réel 1.2 ou plus) : réglages, section Notifications, « Me prévenir sur cet appareil, même DoliTalk fermé », un appareil à la fois (ordinateur, téléphone). Au choix : qui écrit et le début du texte (par défaut), qui écrit seulement, ou « Nouveau message » seulement. Une notification par discussion, remplacée par la suivante, fermée quand vous lisez la discussion ; un clic ouvre la discussion. Rien en Occupé ou En congé, ni pendant que vous utilisez Dolibarr. La notification passe, chiffrée, par le service de votre navigateur (Google, Apple ou Mozilla). Bouton « Envoyer un essai ».
- Limites : pas d'icône près de l'horloge ; il faut que le navigateur tourne (même sans fenêtre) ; sur iPhone, seulement depuis l'application ajoutée à l'écran d'accueil.

## Dans Inbox

Avec le module **Inbox**, DoliTalk a sa place dans le rail de gauche d'Inbox, juste au-dessus du changement de thème : un clic l'ouvre en pleine page (discussions à gauche, conversation à droite), aux couleurs d'Inbox, sans la bulle.

- Le nombre de messages non lus s'affiche sur l'icône (réglage : un simple point à la place).
- Qui vous écrit apparaît dans le rail, au-dessus de l'icône (3 portraits au plus), avec le début du message à côté ; un clic ouvre la discussion.
- Écran large : une troisième colonne **Détails** (bouton ⓘ de l'en-tête pour la masquer) montre la personne (fonction, statut, **Écrire un mail**, sa fiche si vous pouvez lire les utilisateurs), les pièces citées (#référence) et les 5 derniers fichiers partagés ; « Tous les fichiers (N) » les liste tous, et le bouton à côté d'un fichier mène à son message.
- Clic droit (ou appui long) sur l'icône : **Tout marquer comme lu** (quand il reste des non-lus), Ne pas déranger, Changer mon statut, Couper les sons, Réglages, **Retirer DoliTalk d'Inbox**.
- Retiré, DoliTalk disparaît d'Inbox pour vous seulement ; vos discussions restent dans la bulle des autres pages. Pour le remettre : réglages de DoliTalk, section **Inbox**, « Afficher DoliTalk dans Inbox ».
- Tant que vous êtes dans le courrier, DoliTalk se comporte comme la bulle fermée : les messages restent non lus et les sons jouent.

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
- **Conserver les messages des discussions et des groupes** (1 an par défaut) et **des fils des fiches** (sans limite par défaut) : chaque nuit, une tâche planifiée supprime les messages plus anciens et leurs fichiers ; une discussion vidée garde ses membres.
- **Les utilisateurs peuvent déplacer la bulle** : Non pour imposer sa place (chacun peut toujours la replier).
- **Aperçu des messages à côté des portraits** : le choix de départ de chacun (discussions directes et mentions par défaut) ; chacun peut le changer dans ses réglages.

## Droits

Aucun droit n'est donné par défaut. Accordez-les par utilisateur ou par groupe d'utilisateurs :

- **Utiliser la messagerie** : onglets Discussions et Collègues. Seuls les utilisateurs qui ont ce droit apparaissent dans Collègues et peuvent recevoir un message.
- **Utiliser les fils des fiches** : lire et écrire le fil des fiches que l'utilisateur peut ouvrir.
- **Créer des groupes** : bouton Nouveau groupe ; le créateur en est l'administrateur.
- **Gérer tous les groupes** : bouton Tous les groupes ; renommer, changer les membres et archiver tout groupe, sans lire ses messages quand on n'en est pas membre ; on ne s'y ajoute pas soi-même (un administrateur du groupe le fait).

Un utilisateur rattaché à un tiers (compte client ou fournisseur) n'a jamais accès, même avec un droit coché. Si un collègue perd son accès, la discussion reste lisible mais on ne peut plus y répondre.

## Confidentialité

- Texte seulement : rien n'est interprété comme du HTML.
- Les messages restent dans la base de Dolibarr. Le service temps réel ne transporte que des numéros, jamais le texte.
- Un administrateur n'a pas d'écran pour lire les messages des autres.
- Fil d'une fiche : il ne reste visible (liste, recherche, notifications) que pour qui peut encore lire la fiche. Pour les objets d'autres modules qui ne le disent pas eux-mêmes, il faut avoir ouvert la fiche depuis moins de 7 jours.

## Temps réel

Avec le module **Temps réel** (mode Rapide ou Instantané), les nouveaux messages apparaissent aussitôt. Sans lui, une discussion ouverte est rafraîchie toutes les 20 secondes et les non-lus toutes les minutes.

## Prérequis

Dolibarr 24 ou plus, ou Dolibarr 18 à 23 avec le module BackportDolContext.
