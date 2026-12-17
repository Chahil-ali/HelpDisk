<?php

namespace App\DataFixtures;

/**
 * Realistic demo tickets. Each line:
 * [status, late?, category, department, impact, urgency, title, description, last message of the technician].
 * The "last message" is the resolution (RESOLU, FERME), the reason for waiting (EN_ATTENTE) or a progress note (EN_COURS).
 */
final class TicketCatalog
{
    public const TICKETS = [
        // --- NOUVEAU: nobody works on them yet ---
        ['NOUVEAU', false, 'NET', 'DI', 3, 3, 'Plus aucun accès Internet dans tout le bâtiment', 'Depuis ce matin, aucune page ne s\'ouvre, ni en Wi-Fi ni en filaire. Tous les étages sont touchés.', ''],
        ['NOUVEAU', false, 'IMP', 'CO', 2, 2, 'L\'imprimante du 1er étage n\'imprime plus', 'Les documents partent dans la file d\'attente mais rien ne sort. Le voyant orange clignote.', ''],
        ['NOUVEAU', false, 'NET', 'RH', 1, 3, 'Impossible de se connecter au VPN', 'Le client VPN affiche « délai d\'attente dépassé » depuis mon domicile. Je télétravaille jusqu\'à vendredi.', ''],
        ['NOUVEAU', true, 'LOG', 'CO', 2, 3, 'Le logiciel de comptabilité se ferme au lancement', 'Dès que j\'ouvre un dossier client, la fenêtre se ferme sans message. Mes deux collègues ont le même problème.', ''],
        ['NOUVEAU', false, 'CPT', 'AC', 1, 2, 'Mot de passe expiré sur le poste d\'accueil', 'Windows demande un nouveau mot de passe mais refuse tous ceux que je propose.', ''],
        ['NOUVEAU', false, 'MAT', 'RH', 1, 1, 'Demande d\'un deuxième écran', 'Je compare souvent deux tableaux : un second écran m\'aiderait beaucoup.', ''],
        ['NOUVEAU', true, 'MAT', 'DI', 1, 3, 'Écran noir au démarrage', 'Le portable s\'allume, le ventilateur tourne, mais l\'écran reste noir. J\'ai une présentation à finir.', ''],
        ['NOUVEAU', false, 'AUT', 'AC', 1, 1, 'Badge d\'entrée parfois refusé', 'Il faut présenter le badge trois ou quatre fois avant que la porte s\'ouvre.', ''],
        ['NOUVEAU', false, 'LOG', 'IN', 1, 2, 'Extension de navigateur bloquée par la politique', 'L\'extension de capture d\'écran validée le mois dernier est de nouveau bloquée.', ''],
        ['NOUVEAU', false, 'IMP', 'DI', 1, 2, 'Scan vers e-mail : pièce jointe vide', 'Le multifonction envoie bien l\'e-mail, mais le PDF joint fait 0 Ko.', ''],
        ['NOUVEAU', false, 'CPT', 'RH', 2, 3, 'Trois comptes à créer pour les nouveaux arrivants', 'Les trois personnes commencent demain matin et n\'ont encore ni session ni messagerie.', ''],

        // --- EN_COURS ---
        ['EN_COURS', false, 'NET', 'CO', 3, 3, 'Serveur de fichiers inaccessible', 'Le lecteur réseau S: affiche « chemin introuvable » pour tout le monde. Personne ne peut travailler.', 'Le serveur répond de nouveau au ping. Je relance les partages un par un.'],
        ['EN_COURS', true, 'NET', 'AC', 2, 3, 'Wi-Fi qui coupe toutes les dix minutes à l\'accueil', 'La connexion tombe puis revient seule. Les visiteurs s\'en plaignent aussi.', 'J\'ai changé le canal de la borne, je surveille jusqu\'à ce soir.'],
        ['EN_COURS', false, 'MAT', 'CO', 1, 2, 'Clavier : plusieurs touches ne répondent plus', 'Les touches E, R et Entrée ne marchent qu\'une fois sur deux.', 'Je vous apporte un clavier de remplacement cet après-midi.'],
        ['EN_COURS', false, 'LOG', 'RH', 2, 2, 'Le logiciel de paie affiche des montants arrondis', 'Les centimes disparaissent à l\'export vers Excel.', 'Le format d\'export est en cause. Je teste un correctif sur une copie.'],
        ['EN_COURS', true, 'IMP', 'RH', 2, 2, 'Bourrage papier à répétition', 'Le bac 2 se bloque toutes les cinq pages environ.', 'Le rouleau d\'entraînement est usé. Je nettoie et je teste avec un autre papier.'],
        ['EN_COURS', false, 'CPT', 'DI', 1, 3, 'Compte verrouillé après trois essais', 'J\'ai un conseil d\'administration dans une heure et je ne peux plus ouvrir ma session.', 'Compte déverrouillé. Je vérifie d\'où viennent les tentatives échouées.'],
        ['EN_COURS', false, 'MAT', 'IN', 1, 1, 'Ventilateur bruyant sur la station de travail', 'Le bruit augmente avec la température, surtout l\'après-midi.', 'Dépoussiérage prévu entre midi et deux.'],
        ['EN_COURS', false, 'LOG', 'IN', 2, 3, 'L\'outil de sauvegarde échoue chaque nuit', 'Le rapport indique « espace disque insuffisant » depuis trois jours.', 'J\'ai libéré 200 Go, je relance une sauvegarde complète.'],
        ['EN_COURS', true, 'LOG', 'DI', 1, 3, 'Outlook ne reçoit plus les messages', 'L\'envoi fonctionne, mais aucun message n\'arrive depuis hier soir.', 'La boîte est pleine à 99 %. J\'archive les anciens messages.'],
        ['EN_COURS', false, 'MAT', 'RH', 2, 1, 'Vidéoprojecteur de la salle B flou', 'L\'image reste floue même après réglage.', 'Objectif nettoyé, je compare avec celui de la salle A.'],
        ['EN_COURS', false, 'CPT', 'CO', 1, 2, 'Accès refusé au dossier « Factures 2026 »', 'J\'avais l\'accès la semaine dernière, plus maintenant.', 'Vous n\'êtes plus dans le bon groupe. Je corrige les droits.'],
        ['EN_COURS', false, 'NET', 'IN', 2, 2, 'Lenteurs réseau entre 14 h et 16 h', 'Les copies de fichiers tombent à 1 Mo/s chaque après-midi.', 'Une sauvegarde tourne à ce moment-là. Je la déplace la nuit.'],
        ['EN_COURS', false, 'IMP', 'AC', 1, 3, 'Imprimante à badges en panne', 'Aucun badge visiteur ne sort depuis l\'ouverture.', 'La tête d\'impression est encrassée, nettoyage en cours.'],
        ['EN_COURS', false, 'AUT', 'DI', 1, 1, 'Téléphone de la salle du conseil sans tonalité', 'Le poste fixe s\'allume mais il n\'y a pas de tonalité.', 'Je teste la prise murale avec un autre poste.'],

        // --- EN_ATTENTE ---
        ['EN_ATTENTE', false, 'MAT', 'CO', 1, 2, 'Batterie de portable qui ne tient plus', 'Elle passe de 80 % à 0 % en vingt minutes.', 'Batterie commandée, livraison annoncée sous trois jours.'],
        ['EN_ATTENTE', true, 'IMP', 'DI', 2, 2, 'Toner couleur introuvable pour le multifonction', 'Les impressions sortent roses depuis lundi.', 'J\'attends le toner magenta du fournisseur.'],
        ['EN_ATTENTE', false, 'LOG', 'RH', 1, 1, 'Mise à jour d\'Acrobat demandée', 'Je ne peux pas signer les contrats avec la version actuelle.', 'J\'attends la validation du budget pour la licence.'],
        ['EN_ATTENTE', true, 'NET', 'RH', 2, 3, 'Prise réseau murale morte', 'Aucun voyant sur la prise, même avec un autre câble.', 'Le câblage doit être refait : j\'attends le passage de l\'électricien.'],
        ['EN_ATTENTE', false, 'CPT', 'AC', 1, 1, 'Changement de nom dans l\'annuaire', 'Mon nom de famille a changé, l\'annuaire et ma signature sont à corriger.', 'Merci de m\'envoyer le justificatif des RH pour que je fasse la modification.'],
        ['EN_ATTENTE', false, 'MAT', 'AC', 2, 2, 'Borne d\'accueil figée sur l\'écran de bienvenue', 'L\'écran tactile ne réagit plus, même après un redémarrage.', 'Dalle tactile sous garantie : j\'attends la réponse du constructeur.'],
        ['EN_ATTENTE', false, 'LOG', 'CO', 1, 3, 'Erreur de licence sur le module de facturation', 'Le message « licence expirée » s\'affiche à chaque ouverture.', 'Nouvelle clé demandée à l\'éditeur, réponse attendue dans la journée.'],

        // --- RESOLU: waiting for the employee's confirmation ---
        ['RESOLU', false, 'CPT', 'CO', 1, 3, 'Impossible d\'ouvrir ma session ce matin', 'Le mot de passe est refusé alors que je ne l\'ai pas changé.', 'Votre mot de passe avait expiré. Je l\'ai réinitialisé, tout fonctionne.'],
        ['RESOLU', false, 'IMP', 'RH', 2, 2, 'L\'imprimante sort des pages blanches', 'Toutes les pages sortent blanches depuis le changement de cartouche.', 'Le film de protection de la cartouche n\'avait pas été retiré. C\'est réglé.'],
        ['RESOLU', false, 'NET', 'DI', 3, 2, 'Visioconférences saccadées pour tout le monde', 'Le son se coupe dans toutes les réunions à distance.', 'J\'ai réservé de la bande passante pour la visio. Test concluant à cinq participants.'],
        ['RESOLU', false, 'LOG', 'AC', 1, 2, 'Excel n\'ouvre plus les fichiers du planning', 'Le message indique que le fichier est corrompu.', 'Fichier restauré depuis la sauvegarde de la veille, rien n\'est perdu.'],
        ['RESOLU', true, 'MAT', 'IN', 1, 3, 'Disque dur qui fait un bruit inquiétant', 'Un claquement régulier vient de la tour.', 'Disque remplacé et données copiées. Le poste est plus rapide qu\'avant.'],
        ['RESOLU', false, 'LOG', 'DI', 1, 1, 'Installer le lecteur de QR codes', 'J\'en ai besoin pour lire les codes des tickets.', 'Application installée et épinglée sur la barre des tâches.'],
        ['RESOLU', false, 'CPT', 'RH', 1, 2, 'Double authentification après un changement de téléphone', 'J\'ai un nouveau téléphone, les codes arrivent encore sur l\'ancien.', 'Nouveau téléphone associé, l\'ancien est retiré du compte.'],
        ['RESOLU', false, 'MAT', 'CO', 1, 1, 'Souris sans fil qui se déconnecte', 'Le curseur se fige plusieurs fois par jour.', 'Récepteur USB déplacé en façade et pile changée.'],
        ['RESOLU', true, 'NET', 'CO', 2, 2, 'Lecteur réseau lent à l\'ouverture', 'Il faut presque une minute pour afficher le contenu du dossier partagé.', 'L\'antivirus analysait tout le dossier à chaque ouverture. Une exception a été ajoutée.'],
        ['RESOLU', false, 'AUT', 'AC', 2, 2, 'Écran d\'affichage du hall éteint', 'L\'écran n\'affiche plus les réunions du jour.', 'Le mini-PC derrière l\'écran s\'était mis en veille. Veille désactivée.'],

        // --- FERME: confirmed by the employee ---
        ['FERME', false, 'CPT', 'RH', 1, 2, 'Réinitialiser le mot de passe de la messagerie', 'Je l\'ai changé vendredi et je ne m\'en souviens plus.', 'Mot de passe réinitialisé, à changer à la première connexion.'],
        ['FERME', false, 'MAT', 'AC', 1, 3, 'Téléphone de l\'accueil muet', 'Les appelants ne nous entendent pas.', 'Combiné remplacé, testé avec deux appels.'],
        ['FERME', false, 'LOG', 'CO', 2, 2, 'Mise à jour du logiciel de devis', 'La nouvelle version est demandée par un client.', 'Version 8.2 installée sur les quatre postes.'],
        ['FERME', false, 'NET', 'DI', 2, 3, 'Wi-Fi absent dans la salle du conseil', 'Aucun réseau visible depuis la table de réunion.', 'La borne était débranchée. Rebranchée et fixée au plafond.'],
        ['FERME', true, 'IMP', 'CO', 1, 2, 'Impression recto verso impossible', 'L\'option est grisée dans la fenêtre d\'impression.', 'Pilote remplacé par celui du constructeur, l\'option est revenue.'],
        ['FERME', false, 'MAT', 'RH', 1, 1, 'Support de portable demandé', 'Pour relever l\'écran à hauteur des yeux.', 'Support livré et installé.'],
        ['FERME', false, 'LOG', 'IN', 1, 2, 'Licence de l\'éditeur de code expirée', 'Le logiciel repasse en version d\'essai.', 'Licence renouvelée pour un an.'],
        ['FERME', false, 'NET', 'CO', 3, 3, 'Panne générale du réseau filaire', 'Plus aucun poste n\'est connecté, téléphones compris.', 'Le switch principal avait grillé. Remplacé par celui de secours.'],
        ['FERME', false, 'CPT', 'IN', 2, 1, 'Nettoyer les comptes des anciens stagiaires', 'Une dizaine de comptes sont encore actifs.', 'Onze comptes désactivés, liste envoyée aux RH.'],
        ['FERME', true, 'MAT', 'CO', 2, 3, 'Deux postes ne démarrent plus après l\'orage', 'Ils ne réagissent pas au bouton d\'alimentation.', 'Blocs d\'alimentation remplacés, onduleur installé.'],
        ['FERME', false, 'IMP', 'IN', 1, 1, 'Ajouter l\'imprimante couleur sur mon poste', 'Elle n\'apparaît pas dans la liste.', 'Imprimante ajoutée et définie par défaut.'],
        ['FERME', false, 'LOG', 'RH', 1, 3, 'Le fichier des congés ne s\'ouvre plus', 'Il est marqué comme verrouillé par un collègue absent.', 'Verrou supprimé sur le serveur, le fichier s\'ouvre.'],
        ['FERME', false, 'AUT', 'DI', 1, 2, 'Casque audio pour les visioconférences', 'Le micro du portable capte tout le bureau.', 'Casque avec réduction de bruit livré.'],
        ['FERME', false, 'NET', 'AC', 1, 2, 'Réseau invité : code refusé', 'Les visiteurs ne peuvent pas se connecter avec le code affiché.', 'Nouveau code généré et affiché à l\'accueil.'],
        ['FERME', false, 'LOG', 'DI', 2, 2, 'Le calendrier partagé ne se synchronise plus', 'Les réunions déplacées gardent leur ancienne heure.', 'Synchronisation relancée, calendrier recréé sur trois postes.'],
        ['FERME', false, 'MAT', 'IN', 2, 3, 'Onduleur de la salle serveur en alarme', 'Il bipe toutes les trente secondes.', 'Batteries remplacées, test de coupure réussi.'],
        ['FERME', false, 'CPT', 'DI', 1, 3, 'Accès à distance pour un déplacement', 'Je pars demain et je dois pouvoir ouvrir mes dossiers.', 'VPN configuré et testé avec un partage de connexion.'],
        ['FERME', true, 'IMP', 'AC', 2, 2, 'Traces noires sur toutes les impressions', 'Une ligne verticale apparaît sur chaque page.', 'Tambour remplacé et vitre du scanner nettoyée.'],
    ];
}
