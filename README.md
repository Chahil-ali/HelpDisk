# HelpDesk

Application de suivi des tickets informatiques d'une entreprise, faite avec **Symfony 7.4** et **PHP 8.2**.

Un employé signale un problème. Le responsable donne le ticket à un technicien, ou laisse l'application choisir. Chacun suit l'avancement jusqu'à la fermeture.

Trois vues originales, qui ont toutes une version simple (tableau, boutons, plan 2D) :

| Vue | Idée |
|---|---|
| **Carte d'embarquement** | Chaque ticket ressemble à un billet d'avion : service, bureau, technicien, délai, QR code |
| **Ligne de métro** | Les tickets sont des wagons, les statuts sont des stations |
| **Bâtiment 3D** | Chaque étage est un service, chaque point lumineux est un ticket ouvert |

---

## 1. Installation

### Ce qu'il faut

- PHP 8.2 ou plus (XAMPP convient), avec `pdo_mysql`
- [Composer](https://getcomposer.org) et la [CLI Symfony](https://symfony.com/download)
- MySQL ou MariaDB (celui de XAMPP convient)
- Une connexion Internet au premier `composer install`. **Node n'est pas nécessaire.**

### Étapes

Démarrez d'abord **MySQL** dans le panneau de contrôle XAMPP, puis, dans le dossier du projet :

```bash
composer install
```

Créez le fichier `.env.local` si votre MySQL n'a pas les réglages par défaut de XAMPP (utilisateur `root` sans mot de passe) :

```dotenv
DATABASE_URL="mysql://UTILISATEUR:MOT_DE_PASSE@127.0.0.1:3306/helpdesk?serverVersion=10.4.32-MariaDB&charset=utf8mb4"
```

Puis :

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
php bin/console asset-map:compile
symfony serve
```

Ouvrez l'adresse affichée (en général <http://127.0.0.1:8000>).

> **`asset-map:compile`** prépare le CSS et le JavaScript. Les pages s'ouvrent bien plus vite, ce qui est utile pendant une démonstration.
> Si vous modifiez un fichier de `assets/`, supprimez le dossier `public/assets` (ou relancez la commande), sinon vos changements ne se voient pas.

### Sans MySQL

SQLite suffit pour essayer l'application. Dans `.env.local` :

```dotenv
DATABASE_URL="sqlite:///%kernel.project_dir%/var/helpdesk.db"
```

Les migrations sont écrites pour MySQL. Avec SQLite, remplacez les deux premières commandes par `php bin/console doctrine:schema:create`.

### Remettre les données de démonstration à zéro

```bash
php bin/console doctrine:fixtures:load -n
```

Faites-le **juste avant une démonstration** : les dates des tickets sont calculées à partir de ce moment.

---

## 2. Comptes de démonstration

Le mot de passe est `password` pour tous. En développement, la page de connexion les propose en un clic.

| Rôle | Adresse | Ce qu'il peut faire |
|---|---|---|
| Responsable | `admin@helpdesk.test` | Tout : voir, assigner, changer les priorités, administrer |
| Technicien | `tech1@helpdesk.test` à `tech4@…` | Ses tickets et ceux que personne n'a pris. `tech4` est absent |
| Employé | `user1@helpdesk.test` à `user10@…` | Créer des tickets, suivre les siens, confirmer ou rouvrir |

> Chrome peut afficher « mot de passe trouvé dans une fuite de données », car `password` est un mot de passe très connu. Ce n'est pas un problème de l'application : cliquez sur OK.

---

## 3. Fonctionnalités

**Tickets**
- Création avec aperçu en direct de la carte d'embarquement
- Priorité calculée : impact × urgence. Seul le responsable peut la changer ensuite
- Délai selon la priorité : urgente 4 h, haute 24 h, moyenne 72 h, basse 7 jours
- Messages entre l'employé et le technicien, notes internes invisibles pour l'employé
- Historique complet, QR code, export CSV

**Suivi**
- Ligne de métro avec glisser-déposer, ou les mêmes actions dans un menu
- Liste avec recherche, filtres, tri et pages
- Tableau de bord : chiffres, graphiques, charge de l'équipe, radar des retards
- Bâtiment 3D et plan 2D
- Mise à jour automatique toutes les 30 secondes, ou instantanée avec Mercure

**Assignation automatique** (`src/Service/AutoAssigner.php`)

```
score = charge du technicien − 3 s'il est spécialiste de la catégorie
charge = pour chaque ticket ouvert : urgente 4, haute 3, moyenne 2, basse 1
```

Le score le plus bas gagne. En cas d'égalité, on choisit celui qui a reçu un ticket il y a le plus longtemps. Les absents sont ignorés. Pour assigner dès la création, mettez `APP_AUTO_ASSIGN_ON_CREATE=1` dans `.env.local`.

**Administration** : utilisateurs, services et catégories.

**Sécurité** : droits vérifiés par un *Voter*, jeton CSRF sur chaque action, nombre d'essais de connexion limité, comptes désactivés déconnectés aussitôt.

**Accessibilité** : tout fonctionne au clavier, sans glisser-déposer et sans 3D. Les animations s'arrêtent si l'utilisateur l'a demandé dans son système.

---

## 4. Architecture

### Les données

```mermaid
erDiagram
    DEPARTMENT ||--o{ USER : "emploie"
    DEPARTMENT ||--o{ TICKET : "concerne"
    CATEGORY   ||--o{ TICKET : "classe"
    CATEGORY   }o--o{ USER : "spécialités"
    USER       ||--o{ TICKET : "crée (createdBy)"
    USER       |o--o{ TICKET : "traite (assignedTo)"
    TICKET     ||--o{ COMMENT : "messages"
    TICKET     ||--o{ TICKET_HISTORY : "historique"
    USER       ||--o{ COMMENT : "écrit"
    USER       |o--o{ TICKET_HISTORY : "agit"

    TICKET {
        string reference "HD-2026-0001"
        enum status "NOUVEAU … FERME"
        enum priority "BASSE … URGENTE"
        int impact "1 à 3"
        int urgency "1 à 3"
        datetime dueAt "date limite"
    }
    USER {
        string email
        json roles
        bool isAvailable "présent"
        bool isActive "peut se connecter"
        string avatarColor
    }
    DEPARTMENT {
        string name
        int floor "étage"
        int desks "bureaux"
    }
```

### La vie d'un ticket

```mermaid
stateDiagram-v2
    [*] --> NOUVEAU
    NOUVEAU --> EN_COURS : Démarrer
    EN_COURS --> EN_ATTENTE : Mettre en attente (message obligatoire)
    EN_ATTENTE --> EN_COURS : Reprendre
    EN_COURS --> RESOLU : Résoudre (message obligatoire)
    RESOLU --> EN_COURS : Rouvrir (message obligatoire)
    RESOLU --> FERME : Confirmer et fermer
    FERME --> [*]
```

Ce schéma est écrit dans `config/packages/workflow.yaml`. Symfony refuse tout autre passage, même si quelqu'un modifie la page.

### Le chemin d'une action

```
Navigateur ──> Contrôleur ──> Voter (a-t-on le droit ?)
                   │
                   └──> Service (la règle métier) ──> Workflow ──> Base de données
                              │
                              ├──> HistoryLogger : écrit l'historique
                              └──> TicketChanged : prévient les autres écrans
```

### Les dossiers

| Dossier | Contenu |
|---|---|
| `src/Controller` | Reçoit la demande et choisit la page. Le moins de code possible |
| `src/Service` | Toutes les règles : priorité, délai, assignation, statistiques… |
| `src/Entity`, `src/Enum` | Les données et leurs valeurs possibles |
| `src/Security` | Qui a le droit de faire quoi (`TicketVoter`) |
| `src/EventSubscriber` | Ce qui se passe à chaque changement de statut |
| `src/DataFixtures` | Les données de démonstration |
| `templates` | Les pages (Twig) |
| `assets/controllers` | Le JavaScript (Stimulus), un fichier par comportement |
| `assets/lib/building` | Le bâtiment 3D (three.js) |
| `assets/styles` | Le CSS, sans framework |
| `tests` | Les tests automatiques |

---

## 5. Démonstration en 5 minutes

Avant de commencer : rechargez les données, puis ouvrez deux fenêtres (une normale et une privée).

1. **Créer (1 min).** Connectez-vous avec `user1`. Cliquez sur *Nouveau ticket*. Changez l'impact et l'urgence : la carte d'embarquement et la priorité changent en direct. Validez : le billet s'imprime.
2. **Assigner (1 min).** Dans l'autre fenêtre, connectez-vous avec `admin`. Ouvrez *Ligne de métro*. Sur un wagon de la station « Nouveau », cliquez sur *Assigner automatiquement* : l'application compare les techniciens et explique son choix.
3. **Traiter (1 min).** Faites glisser un wagon vers « En cours », puis vers « Résolu » : un message est demandé. Essayez un déplacement interdit (« Nouveau » vers « Fermé ») : le wagon revient à sa place.
4. **Voir (1 min).** Ouvrez *Bâtiment 3D*. Survolez les étages, cliquez sur l'un d'eux, puis sur un point lumineux. Montrez ensuite le *Plan 2D*.
5. **Piloter (1 min).** Ouvrez le *Tableau de bord* : chiffres, graphiques et radar des retards. Pour finir, montrez l'historique d'un ticket.

**Questions fréquentes du jury**

| Question | Réponse courte |
|---|---|
| Pourquoi un *workflow* ? | Les statuts possibles sont écrits à un seul endroit et Symfony bloque le reste |
| Pourquoi des *Voters* ? | La même règle protège les pages, les boutons et les actions |
| Pourquoi des *services* ? | Une règle est écrite une fois et se teste sans navigateur |
| Et si le glisser-déposer ou la 3D ne marche pas ? | La liste, les menus et le plan 2D permettent de faire la même chose |

---

## 6. Tests

```bash
php bin/phpunit
```

Les tests utilisent une base SQLite séparée : ils ne touchent jamais vos données et n'ont pas besoin de MySQL.

---

## 7. Mises à jour instantanées (facultatif)

Sans rien faire, la ligne de métro, le tableau de bord et le bâtiment se mettent à jour **toutes les 30 secondes**.

Avec un serveur [Mercure](https://mercure.rocks), les changements des autres apparaissent **tout de suite**. Le plus simple est Docker :

```bash
docker run --rm -p 3000:80 -e SERVER_NAME=":80" -e MERCURE_PUBLISHER_JWT_KEY="une-longue-cle-secrete-de-32-caracteres" -e MERCURE_SUBSCRIBER_JWT_KEY="une-longue-cle-secrete-de-32-caracteres" dunglas/mercure:v0 caddy run --config /etc/caddy/dev.Caddyfile
```

Puis, dans `.env.local` :

```dotenv
MERCURE_URL=http://127.0.0.1:3000/.well-known/mercure
MERCURE_JWT_SECRET=une-longue-cle-secrete-de-32-caracteres
```

- La clé doit être la même des deux côtés. Gardez la version `v0` : la version 1 utilise un autre format de clé.
- Le message envoyé dit seulement « quelque chose a changé ». Chaque page redemande ensuite à Symfony ce que son utilisateur a le droit de voir.
- Si Mercure s'arrête, l'application continue et revient aux 30 secondes.

---

## 8. Problèmes fréquents

| Problème | Solution |
|---|---|
| `Connection refused` | MySQL n'est pas démarré dans XAMPP |
| Un changement de CSS ou de JavaScript ne se voit pas | Supprimez le dossier `public/assets` |
| Des fichiers répondent « 502 » de temps en temps | Sous Windows, PHP redémarre souvent pendant le développement. Lancez `php bin/console asset-map:compile` |
| L'heure affichée est décalée | Ajoutez `APP_TIMEZONE=Europe/Paris` (ou votre zone) dans `.env.local` |
| Le QR code ne s'ouvre pas sur le téléphone | Lancez `symfony serve --allow-all-ip` et ouvrez le site avec l'adresse de votre ordinateur (ex. `http://192.168.1.20:8000`) |

Le journal du projet, phase par phase, est dans [PROGRESS.md](PROGRESS.md).

## Crédits

Bibliothèques : Symfony, Turbo, Stimulus, Chart.js, three.js, SortableJS, endroid/qr-code, KnpPaginator. Le design, les animations et le bâtiment 3D ont été créés pour ce projet.
