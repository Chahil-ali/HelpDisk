# Journal d'avancement — HelpDesk

Ce fichier explique, phase par phase et avec des mots simples, ce qui a été construit.

---

## Phase 1 — Installation et système de design ✅

**Ce que j'ai fait**

- Installé les paquets manquants : `symfony/workflow`, `symfony/ux-chartjs`, `endroid/qr-code`, `knplabs/knp-paginator-bundle`, `symfony/lock`, et pour le développement `doctrine-fixtures-bundle` et `zenstruck/foundry`.
- Ajouté les bibliothèques JavaScript avec **importmap** (sans Node.js) : `three`, `sortablejs`, et les polices Inter et JetBrains Mono.
- Écrit le **système de design** en CSS pur.
- Créé la mise en page commune avec la barre latérale.

**Fichiers importants**

| Fichier | Rôle |
|---|---|
| `assets/styles/tokens.css` | Toutes les couleurs, polices et tailles, déclarées une seule fois (variables CSS) |
| `assets/styles/components.css` | Boutons, formulaires, tableaux, fenêtres, messages |
| `templates/base.html.twig` | Squelette HTML + messages « toast » |
| `templates/layout.html.twig` | Barre latérale + contenu + fenêtre modale unique |
| `assets/controllers/` | Les contrôleurs Stimulus (petits scripts attachés au HTML) |
| `importmap.php` | Liste des bibliothèques JavaScript |

**Comment ça marche, en deux phrases.** AssetMapper sert les fichiers du dossier `assets/` directement au navigateur, sans étape de compilation. L'`importmap` dit au navigateur où trouver chaque bibliothèque quand un script écrit `import … from 'three'`.

**Décisions prises**

- *Barre latérale = ligne de métro.* Chaque lien du menu est une station : le thème du tableau se retrouve partout.
- *Un seul objet clair.* Tout l'écran est sombre, sauf la carte d'embarquement qui ressemble à du papier. C'est elle qu'on doit retenir.
- *Fuseau horaire.* XAMPP règle PHP sur Berlin. `APP_TIMEZONE` dans `.env` remplace ce réglage pour que les heures affichées soient celles de la machine.
- *`compose.yaml` supprimé.* Il lançait un PostgreSQL inutile : le projet utilise MySQL/MariaDB.
- *Références visuelles.* Les liens CodePen et Dribbble refusent la lecture automatique. Je suis parti des descriptions de l'énoncé : tout le code du projet est original, aucun extrait de CodePen n'a été repris.

---

## Phase 2 — Base de données et règles de priorité ✅

**Ce que j'ai fait**

- Les 6 **entités** (une classe PHP = une table) : `User`, `Department`, `Category`, `Ticket`, `Comment`, `TicketHistory`.
- Les 3 **enums** (listes fermées de valeurs) : `Priority`, `Status`, `HistoryAction`. Chaque valeur connaît son nom français et sa couleur.
- La **migration** qui crée les tables.
- Les services de calcul :
  - `PriorityCalculator` : impact × urgence → priorité.
  - `SlaCalculator` : date limite = date de création + délai de la priorité.
  - `ReferenceGenerator` : numéros `HD-2026-0001`, `HD-2026-0002`…
- Les **données de démonstration** : 5 services, 15 comptes, 60 tickets sur 30 jours.

**La matrice des priorités**

| Impact ↓ / Urgence → | 1 Peut attendre | 2 Gênant | 3 Bloquant |
|---|---|---|---|
| **1** Une personne | Basse | Basse | Moyenne |
| **2** Un service | Basse | Moyenne | Haute |
| **3** Toute l'entreprise | Moyenne | Haute | Urgente |

**Comment tester** : `php bin/console doctrine:fixtures:load -n` puis regarder les tables dans phpMyAdmin.

**Décisions prises**

- *`Priority` est un enum à valeurs entières (1 à 4).* Le même nombre sert à trier en SQL et à mesurer la charge d'un technicien (URGENTE = 4 … BASSE = 1).
- *`Status` est un vrai enum dans l'entité.* Depuis Symfony 7.4, le composant Workflow sait lire et écrire un enum : pas besoin de stocker une simple chaîne.
- *Champ ajouté : `User.lastAssignedAt`.* Il permet de départager deux techniciens à égalité (tourniquet) sans relire tout l'historique.
- *Champ ajouté : `Ticket.priorityOverridden`.* Il indique que le responsable a remplacé la priorité calculée.
- *La table des utilisateurs s'appelle `app_user`*, car `user` est un mot réservé dans plusieurs bases.
- *Vérification sur MariaDB.* MySQL n'était pas démarré sur la machine. J'ai testé les migrations sur une copie temporaire de MariaDB 10.4 (la version de XAMPP), lancée à part avec son propre dossier de données. Vos bases existantes n'ont pas été touchées.
- *Les tests utilisent SQLite* (`var/test.db`) : rapides, et rien à démarrer.

---

## Phase 3 — Connexion, rôles et droits ✅

**Ce que j'ai fait**

- Page de connexion plein écran avec une carte de métro animée (SVG + CSS `offset-path`). Les cinq stations de la ligne violette sont les cinq statuts d'un ticket.
- Connexion, déconnexion, « Rester connecté » (une semaine), blocage après 10 mots de passe faux.
- Comptes de démonstration cliquables sur la page, **en mode dev seulement**.
- Hiérarchie des rôles : `ROLE_ADMIN` > `ROLE_TECH` > `ROLE_USER`.
- `TicketVoter` : toutes les règles « qui peut faire quoi sur ce ticket » sont dans ce seul fichier.

**Les règles du voter**

| Droit | Employé | Technicien | Responsable |
|---|---|---|---|
| `VIEW` voir | ses tickets | ses tickets assignés + non assignés + ceux qu'il a créés | tous |
| `EDIT` modifier | ses tickets encore « Nouveau » | idem | tous sauf fermés |
| `COMMENT` commenter | s'il voit le ticket, sauf fermé | idem | idem |
| `TAKE` prendre en charge | non | si le ticket n'est à personne | non |
| `ASSIGN` assigner | non | non | oui |
| `TRANSITION` faire avancer | non | ses tickets | tous |
| `CONFIRM` fermer / rouvrir | ses tickets | ses propres demandes | tous |

**Deux barrières.** `access_control` (dans `security.yaml`) filtre par adresse : `/admin` et `/dashboard`. Le voter décide ensuite ticket par ticket.

**Comment tester** : ouvrir `/login`, cliquer sur un compte de démonstration. Lancer `php bin/phpunit`.

**Décisions prises**

- *`TAKE` et `CONFIRM` ajoutés au voter.* L'énoncé donnait cinq droits. Séparer « travailler sur le ticket » et « confirmer la résolution » rend les règles plus faciles à lire.
- *Compte désactivé : le message n'apparaît qu'après un mot de passe correct*, pour ne pas révéler quels comptes existent.

---

## Phase 4 — Création, carte d'embarquement, statuts, assignation ✅

**Ce que j'ai fait**

- **Nouveau ticket** : formulaire avec un aperçu de la carte d'embarquement qui se remplit pendant la saisie. La case de la matrice impact × urgence s'allume en direct.
- **Impression** : après la création, la vraie carte sort d'une fente d'imprimante, puis la page du ticket s'ouvre.
- **Page du ticket** : carte d'embarquement avec QR code, messages façon chat, historique, boutons d'action.
- **Workflow** : les 6 transitions, avec leurs règles.
- **Assignation** : par le responsable, par le technicien (« Prendre en charge »), ou automatique.

**Qui fait quoi dans le code**

| Fichier | Rôle |
|---|---|
| `config/packages/workflow.yaml` | Le plan : quels statuts, quelles flèches entre eux |
| `src/EventSubscriber/TicketWorkflowSubscriber.php` | Les gardes (qui a le droit) et les effets (dates, historique) |
| `src/Service/TicketTransitioner.php` | La seule porte pour changer un statut. Exige un commentaire si besoin |
| `src/Service/TicketCreator.php` | Priorité, délai, numéro, première ligne d'historique |
| `src/Service/TicketAssigner.php` | Donne un ticket à un technicien |
| `src/Service/AutoAssigner.php` | Choisit le meilleur technicien |
| `src/Controller/TicketActionController.php` | Les routes. Elles répondent en JSON ou par une redirection |
| `templates/components/_boarding_pass.html.twig` | La carte d'embarquement |

**L'assignation automatique, à expliquer à l'oral**

1. On calcule la **charge** de chaque technicien : la somme des priorités de ses tickets ouverts (URGENTE = 4, HAUTE = 3, MOYENNE = 2, BASSE = 1).
2. On retire **3 points** si la catégorie du ticket est une de ses spécialités.
3. Le plus petit score gagne. À égalité, c'est celui qui a reçu un ticket il y a le plus longtemps.
4. Les absents ne sont jamais choisis.
5. L'historique garde l'explication : « Assigné automatiquement à Thomas Girard (charge : 14, spécialité : oui) ».

**Comment tester**

1. Se connecter en `user1`, créer un ticket, regarder l'aperçu changer.
2. Se connecter en `admin`, ouvrir le ticket, cliquer « Assigner automatiquement », « Démarrer », puis « Résoudre… ».
3. Le talon se déchire et le tampon RÉSOLU apparaît.
4. Se reconnecter en `user1` et cliquer « Confirmer et fermer ».

**Décisions prises**

- *Bonus de spécialité = 3 points*, soit un ticket de priorité haute. Assez pour préférer le spécialiste, pas assez pour le noyer.
- *Verrou sur la numérotation* (`symfony/lock`) : deux personnes qui créent un ticket au même instant reçoivent deux numéros différents.
- *La matrice est écrite une seule fois, en PHP.* Le JavaScript la reçoit : l'aperçu ne peut pas se tromper.
- *« Prendre en charge » assigne sans démarrer.* Le technicien clique ensuite sur « Démarrer » : l'heure de première réponse est exacte.
- *Tout marche sans JavaScript* : chaque bouton est un vrai formulaire.
- *Une page de modification* a été ajoutée. Une priorité imposée par le responsable n'est pas écrasée.

---

## Phase 5 — Tableau classique, filtres et export CSV ✅

**Ce que j'ai fait**

- Page « Tous les tickets » (« Mes tickets » pour un employé) : tableau paginé, 9 colonnes triables.
- Filtres : recherche, statut, priorité, technicien, catégorie, service, dates, retard. Ils s'appliquent tout seuls pendant la saisie.
- Export CSV de la liste **filtrée**, dans le même ordre qu'à l'écran.

**Comment ça marche**

- Les filtres sont dans l'adresse (`/tickets?priority=4&overdue=1`). On peut donc copier le lien ou revenir en arrière.
- `TicketRepository::visibleTo()` applique les droits directement en SQL : un employé ne reçoit jamais les tickets des autres.
- Les relations (catégorie, service, technicien) sont chargées dans la même requête : pas de problème « N+1 ».
- Seul le tableau est rechargé, grâce à un Turbo Frame.

**Comment tester** : `/tickets`, taper « imprimante », choisir un statut, cliquer sur un titre de colonne, exporter.

**Décisions prises**

- *CSV avec `;` et marque UTF-8* : il s'ouvre directement dans un Excel français.
- *Protection contre les formules* : un titre qui commence par `=` est exporté comme du texte, sinon Excel pourrait l'exécuter.
- *Valeur inconnue dans l'adresse* : elle est ignorée, la page ne plante pas.

---

## Phase 6 — La ligne de métro ✅

**Ce que j'ai fait**

- `/metro` : 5 stations reliées par une ligne en SVG. Chaque ticket est un wagon (référence, titre, couleur de priorité, initiales du technicien, lampe rouge si en retard).
- On glisse un wagon d'une station à l'autre. Les quais possibles s'allument pendant le geste.
- Si le déplacement est interdit, le wagon revient, tremble, et un message explique pourquoi.
- Si un commentaire est obligatoire (mise en attente, résolution), la fenêtre de commentaire s'ouvre d'abord.
- « Lignes par technicien » : une ligne à la couleur de chaque technicien, avec sa charge. Le responsable dépose un ticket sur une ligne pour l'assigner.
- Animation d'assignation automatique : le wagon se lève, une lumière passe sur les techniciens, les barres de charge se remplissent, l'avatar choisi brille et le wagon vole vers lui.

**Fichiers importants**

- `src/Service/MetroBoard.php` : range les tickets par station ou par technicien.
- `assets/controllers/metro_controller.js` : glisser-déposer (SortableJS).
- `assets/lib/auto_assign_animation.js` : l'animation (Web Animations API, sans bibliothèque).
- `assets/controllers/live_controller.js` : recharge le tableau toutes les 30 secondes.

**Comment ça marche**

Le JavaScript ne décide de rien. Il appelle la même route que les boutons (`/tickets/{id}/transition/...`), et c'est le *workflow* Symfony qui accepte ou refuse. Impossible donc de tricher en modifiant la page.

**Comment tester**

1. Responsable → `/metro` : glisser un ticket « Nouveau » vers « Résolu » (refusé), puis vers « En cours ».
2. Cliquer sur l'éclair d'un wagon, puis sur « Assigner tous les nouveaux tickets ».
3. Au clavier : `Tab` jusqu'aux trois points d'un wagon, puis `Entrée` (les mêmes actions, sans souris).

**Décisions prises**

- *L'ordre des wagons est fixe* (priorité, puis délai) : sur un quai, le plus urgent est toujours devant.
- *La station « Fermé » montre les 8 derniers tickets* avec un lien vers la liste complète.
- *Le menu d'un wagon est chargé quand on l'ouvre* : la page est beaucoup plus rapide.
- *`php.ini` à la racine* : lu par `symfony serve` pour ce projet seulement. Il active OPcache, et une page passe d'environ 0,7 s à 0,26 s sur cet ordinateur.

---

## Phase 7 — Tableau de bord ✅

**Ce que j'ai fait**

- `/dashboard` (technicien et responsable ; un employé reçoit une erreur 403).
- 6 chiffres clés qui comptent jusqu'à leur valeur.
- Un radar : chaque point est un ticket ouvert. Centre = récent, bord = ancien, taille et couleur = priorité, anneau rouge = en retard. On survole pour lire la référence, on clique pour ouvrir.
- Deux listes : les tickets urgents à assigner, et les tickets ouverts depuis le plus longtemps.
- 6 graphiques : statuts, priorités, catégories, charge par technicien, créés/résolus sur 30 jours, délais respectés.
- Mise à jour automatique toutes les 30 secondes, sans recharger la page.

**Fichiers importants**

- `src/Service/DashboardStats.php` : calcule les nombres. `src/Service/DashboardCharts.php` : en fait des graphiques.
- `assets/controllers/radar_controller.js` : dessine le radar sur un `<canvas>`.
- `assets/controllers/charts_controller.js` : style commun des graphiques.

**Comment ça marche**

- Les comptages sont faits par la base de données (`COUNT`, `GROUP BY`). Un test vérifie que le nombre de requêtes n'augmente pas quand il y a plus de tickets.
- La page est dans un Turbo Frame en mode « morph » : Turbo compare l'ancien et le nouveau HTML et ne change que les différences. Le radar continue donc de tourner pendant la mise à jour.

**Comment tester** : se connecter en responsable, laisser `/dashboard` ouvert, changer un ticket dans un autre onglet et attendre 30 secondes.

**Décisions prises**

- *Les moyennes portent sur 30 jours* : c'est plus utile qu'une moyenne depuis toujours.
- *La durée moyenne est calculée en PHP* : chaque base de données a sa propre fonction pour soustraire des dates, et les tests utilisent SQLite.
- *Chaque graphique affiche aussi ses nombres* : les couleurs de priorité (vert, jaune, orange, rouge) sont difficiles à distinguer pour une personne daltonienne.

---

## Phase 8 — Le bâtiment en 3D ✅

**Ce que j'ai fait**

- `/building` : le bâtiment de l'entreprise en 3D, en plein jour. Un étage par service, avec ses bureaux et son nom.
- Chaque ticket ouvert est une boule lumineuse au-dessus du bon bureau. Les urgents battent, ceux en retard ont un anneau rouge.
- Survoler un étage affiche « Comptabilité — 3 tickets ouverts ». Cliquer fait voler la caméra vers l'étage. Cliquer sur une boule ouvre la carte d'embarquement.
- Les techniciens sont de petits personnages à leur couleur. Quand un ticket leur est assigné, ils marchent jusqu'au bureau, en prenant l'ascenseur si besoin.
- Un plan 2D (SVG) montre exactement les mêmes informations. Il s'affiche tout seul si la 3D est impossible ou si l'utilisateur a réduit les animations.
- Le bâtiment est aussi dans le tableau de bord.

**Fichiers importants**

- `src/Service/BuildingMap.php` : calcule les positions. Utilisé par l'API **et** par le plan 2D.
- `assets/lib/building/models.js` : construit les objets (étages, bureaux, personnages) avec des formes simples.
- `assets/lib/building/scene.js` : caméra, lumière, souris et boucle d'animation.
- `assets/controllers/building_controller.js` : relie la scène à la page et choisit entre 3D et 2D.

**Comment ça marche**

1. La page demande les données à `GET /api/building` (JSON).
2. Three.js dessine la scène. Aucun modèle 3D n'est téléchargé : tout est créé par le code.
3. Toutes les 30 secondes, la page redemande les données et ne change que les différences.

**Performances** : rien n'est dessiné quand la scène est hors de l'écran ou que rien ne bouge. La résolution baisse toute seule sur un ordinateur lent. La mémoire de la carte graphique est libérée quand on quitte la page (vérifié : chaque scène quittée est bien libérée).

**Décisions prises**

- *Les positions sont calculées en PHP* : la 3D et le plan 2D ne peuvent donc pas se contredire.
- *Un employé ne voit que ses propres tickets dans le bâtiment*, comme partout ailleurs. C'est vérifié par un test.
- *Les techniciens absents ne sont pas dans le bâtiment.*
- *Les étages sont aussi des boutons* : on peut utiliser la vue 3D au clavier.

---

## Phase 9 — Administration et finitions ✅

**Ce que j'ai fait**

- **Administration** (`/admin/users`, réservée au responsable) : créer, modifier et supprimer des utilisateurs, des services et des catégories.
- **Pages d'erreur** en français : 404 « Cette station n'existe pas », 403 « Accès réservé » et une page pour les autres erreurs.
- **Téléphone** : les tableaux deviennent des cartes faciles à lire. J'ai vérifié toutes les pages à 375 px de large : aucune ne déborde.
- **Accessibilité** : vérification automatique des noms de boutons, des titres, des contrastes et du cadre visible au clavier. Deux défauts trouvés et corrigés.

**Fichiers importants**

- `src/Service/AdminManager.php` : les règles (ce qu'on a le droit de supprimer ou de désactiver).
- `src/Controller/Admin/` et `src/Form/Admin/` : une page et un formulaire par élément.
- `templates/bundles/TwigBundle/Exception/` : les pages d'erreur.
- `src/Entity/User.php`, méthode `isEqualTo()` : déconnecte tout de suite un compte désactivé.

**Comment tester**

1. Connectez-vous avec `admin@helpdesk.test`, ouvrez *Administration*.
2. Créez un technicien. Sa ligne apparaît dans *Ligne de métro → Lignes par technicien*.
3. Essayez de supprimer une catégorie utilisée : l'application refuse et explique pourquoi.
4. Pour voir les pages d'erreur en développement : `/_error/404` et `/_error/403`.

**Décisions prises**

- *On ne supprime jamais quelque chose qui est utilisé par un ticket* : l'historique resterait incomplet. On désactive le compte à la place.
- *Un technicien qui a des tickets ouverts ne peut pas être désactivé* : ses tickets seraient oubliés.
- *Le responsable ne peut pas changer son propre rôle ni se désactiver*, sinon plus personne ne pourrait administrer l'application.

---

## Phase 10 — Le README ✅

**Ce que j'ai fait** : `README.md`, le mode d'emploi complet du projet en français.

- Installation pas à pas, avec une solution sans MySQL (vérifiée avec SQLite)
- Comptes de démonstration et liste des fonctionnalités
- Deux schémas : les données et la vie d'un ticket (visibles sur GitHub, ou dans VS Code avec une extension Mermaid)
- Un scénario de démonstration de 5 minutes et des réponses aux questions du jury
- Les problèmes fréquents et leurs solutions

**Décision prise** : le README explique *comment utiliser* le projet, et ce fichier explique *comment il a été construit*.

---

## Phase 11 — Mises à jour en direct ✅

**Ce que j'ai fait**

- Par défaut : la ligne de métro, le tableau de bord et le bâtiment se rafraîchissent toutes les 30 secondes.
- En option : avec un serveur Mercure, le changement d'un collègue apparaît tout de suite. Le README explique comment l'activer.

**Fichiers importants**

- `src/Mercure/LiveUpdates.php` : après chaque changement, envoie un message « quelque chose a changé ».
- `src/Mercure/HubToken.php` : la clé d'accès signée que Mercure demande.
- `assets/controllers/live_source_controller.js` : écoute Mercure, ou utilise la minuterie.

**Décisions prises**

- *J'utilise `symfony/mercure` et pas `symfony/mercure-bundle`* : le bundle a besoin de l'extension PHP `sodium`, qui n'est pas activée dans XAMPP. `composer install` aurait échoué. La seule partie manquante, la clé signée, tient en quelques lignes.
- *Le message ne contient aucune donnée* : un employé ne peut donc rien apprendre sur les tickets des autres.
- *Un seul message par action*, même si dix tickets sont assignés en même temps.
- *Une panne de Mercure ne bloque jamais le travail* : le ticket est déjà enregistré. C'est vérifié par un test.

**Ce qui a été vérifié, et ce qui ne l'a pas été** : j'ai testé avec deux navigateurs et un petit serveur que j'ai écrit pour imiter Mercure (même format de messages, clé contrôlée). Je n'ai pas lancé le vrai serveur Mercure. Si vous voulez le montrer pendant la présentation, essayez-le avant.

---

## Phase 12 — Vérification finale ✅

**Ce que j'ai vérifié**

- Installation complète dans un dossier neuf, en suivant seulement le README.
- Base de données effacée, recréée, puis remplie avec les données de démonstration.
- 66 tests automatiques : tous réussis.
- La vie complète d'un ticket avec trois comptes : créer, assigner, démarrer, mettre en attente, reprendre, résoudre, rouvrir, résoudre, fermer. Elle fonctionne aussi **sans JavaScript**.
- Les pages autorisées et interdites pour chaque rôle.
- Le bâtiment en 3D, puis le plan 2D quand la 3D est impossible ou les animations réduites.
- Toutes les pages à la largeur d'un téléphone.

### Liste des fonctionnalités

| | Fonctionnalité | Où la voir |
|---|---|---|
| ✅ | Connexion avec 3 rôles, nombre d'essais limité | `/login` |
| ✅ | Menu différent selon le rôle | Barre de gauche |
| ✅ | Création d'un ticket avec aperçu en direct et impression | *Nouveau ticket* |
| ✅ | Priorité calculée (impact × urgence) et délai | *Nouveau ticket* |
| ✅ | Changement de priorité par le responsable | Page d'un ticket |
| ✅ | Carte d'embarquement avec QR code | Page d'un ticket |
| ✅ | Messages et notes internes | Page d'un ticket |
| ✅ | Historique complet | Page d'un ticket |
| ✅ | Statuts protégés par le workflow | Page d'un ticket, métro |
| ✅ | Assignation manuelle, « Prendre en charge » et automatique | Page d'un ticket, métro |
| ✅ | Assigner tous les nouveaux tickets | *Ligne de métro* (responsable) |
| ✅ | Ligne de métro avec glisser-déposer et menu | *Ligne de métro* |
| ✅ | Une ligne par technicien | *Ligne de métro* |
| ✅ | Recherche, filtres, tri, pages et export CSV | *Tous les tickets* |
| ✅ | Tableau de bord, graphiques et radar des retards | *Tableau de bord* |
| ✅ | Bâtiment 3D avec techniciens qui marchent | *Bâtiment 3D*, *Tableau de bord* |
| ✅ | Plan 2D | *Bâtiment 3D → Plan 2D* |
| ✅ | Administration : utilisateurs, services, catégories | *Administration* |
| ✅ | Mise à jour toutes les 30 secondes | Métro, tableau de bord, bâtiment |
| ✅ | Mise à jour instantanée avec Mercure (en option) | README, section 7 |
| ✅ | Pages d'erreur en français | `/_error/404`, `/_error/403` |
| ✅ | Téléphone, clavier, animations réduites | Partout |

### Ce qu'il faut savoir

- **MySQL de XAMPP était arrêté pendant le développement.** J'ai utilisé une base MariaDB temporaire de la même version (10.4.32). Votre base `helpdesk` n'existe donc pas encore : les commandes ci-dessous la créent.
- **Le vrai serveur Mercure n'a pas été lancé** (voir la phase 11). Sans lui, tout fonctionne avec la mise à jour toutes les 30 secondes.
- **Le QR code** contient l'adresse du site. Avec `127.0.0.1`, un téléphone ne peut pas l'ouvrir : voir le README, section 8.

### Commandes pour lancer le projet

Démarrez MySQL dans XAMPP, puis :

```bash
composer install
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
php bin/console asset-map:compile
symfony serve
```

Ouvrez <http://127.0.0.1:8000> et connectez-vous avec `admin@helpdesk.test` / `password`.
