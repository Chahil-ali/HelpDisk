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
