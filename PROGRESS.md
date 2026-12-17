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
