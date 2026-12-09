# PR — Lot 2.5 : les outils du registre

Branche `feature/outils-registre` → `main`. Spec : `docs/specs/05-outils-registre.md`. Audit et décisions : `docs/audits/outils-registre-etape0.md`.

## Ce qui change

Les 7 pages d'administration liées au registre deviennent « les outils du registre » :

- **Un gabarit commun** (`RegistreToolsLayout`) :
  - colonne filtrée par rôle, avec un compteur par outil et le bouton « ← Le registre » ;
  - en-tête gravé ;
  - sous 1024 px, un sélecteur d'outil.
- **Des briques partagées** : `ToolTable` (cartes empilées sous 720 px), `ToolPanel`, `ToolConfirm`, `MemberCell` et `tools.css`.
- **Les sept pages** passent au style outil, aux toasts du registre et aux confirmations en dalle de pierre.
- **Aucune URL ne change** :
  - `/blacklist`, `/fantomes`, `/archivage-log`, `/warnings-management`, `/warnings/:id/:pseudo`, `/rangs-fonction` et `/admin/users` répondent comme avant ;
  - `/membres?fiche={id}` ouvre désormais la fiche d'un membre.

**Côté serveur** :

- **`GET /registre/outils/resume`** : les compteurs de la colonne.
  - Accès : `ROLE_ADMIN` et plus, chaque clé filtrée selon le rôle.
  - Lecture seule : l'appel n'ouvre ni ne clôt de manche fantôme.
- **`DELETE /ghost/votes/{id}`** : supprime le signalement d'un autre lead.
  - Réservé aux Meneurs.
  - Seulement dans la manche en cours ; une manche close renvoie 409.
- **Liste noire** : chaque entrée garde son auteur et sa date d'inscription (migration `Version20261209120000`).
- **Discord** :
  - le message d'inscription sur la liste noire nomme son auteur ;
  - les messages d'archivage d'un personnage ou d'une mule nomment qui archive ;
  - un personnage remis à « non archivé » n'envoie plus « a été archivé ».

## Tableau avant → après

Légende des droits : **A** = Enrôleur (`ROLE_ADMIN`), **TR** = table ronde (`ROLE_SUPER_ADMIN`), **M** = Meneur (`ROLE_OWNERS`). Aucune règle de droit côté serveur n'a changé, sauf les deux endpoints ajoutés.

### Commun

| Avant | Après |
|---|---|
| Pages isolées, ancien style, menu « Gestion » seul | Gabarit commun ; le menu « Gestion » et le menu « Outils du registre » du registre restent |
| Utilisateurs absent du menu du registre | Présent pour les Meneurs |
| Aucun compteur | Compteur par outil, renvoyé par le serveur selon le rôle |
| Notifications `NotificationCenter` | Toasts du registre |
| `ConfirmModal` | `ToolConfirm` : focus piégé, Échap, fermeture bloquée pendant l'envoi |

### Liste noire (`/blacklist`, A)

| Avant | Après |
|---|---|
| Recherche (pseudo, compte Ankama, personnages associés) | Gardée, avec « n sur total » |
| Inscrire : pseudo, compte, raison, personnages associés | Gardé, dans un panneau |
| Modifier | Gardé ; les personnages associés se gèrent dans le détail |
| Ajouter ou retirer un personnage associé | Gardé, dans le détail de la ligne |
| Supprimer, avec confirmation | « Retirer », avec le nombre de personnages associés |
| — | **Nouveau** : « Inscrit par X le … » (vide pour les entrées anciennes) |

### Membres fantômes (`/fantomes`, A ; seuil et clôture : M)

| Avant | Après |
|---|---|
| Badge Bêta | Gardé |
| Règle du seuil, « Clôturer maintenant » (M) | Dalle « Manche » ; les autres voient « réglés par les Meneurs » |
| Recherche pour signaler (20 résultats, sans soi-même, archivés, déjà signalés ni recrues de moins de 30 jours) | Gardée |
| Cartes : recruteur, mules, signalements, mon signalement, Modifier, Retirer | Dalle par membre, avec en plus le logo du rang, l'ancienneté, la barre « n / seuil » et les noms des leads qui ont signalé |
| « vu actif », réponses, suppression de son message ; le Meneur supprime le message d'un autre | Gardé |
| — | **Nouveau** (M) : supprimer le signalement d'un autre lead, avec confirmation |
| Mois précédents par membre | Gardé, chargé à la demande, avec « Réessayer » |
| « Archiver ce personnage » si à exclure | Gardé tel quel (`eligibleExclusion`) |
| Registre : trois colonnes | Trois onglets : Ce mois-ci, 3 derniers mois, Depuis toujours |
| Manches précédentes | Gardées, dans la colonne de droite |
| Pagination à 24 | Gardée |

### Archivage depuis le log (`/archivage-log`, A)

| Avant | Après |
|---|---|
| Coller, analyser, liste, confirmer, résultat | Trois étapes numérotées : Coller · Vérifier · Terminé |
| Retirer un personnage ou une mule ; ajouter à la main | Gardé ; les mules sont rangées sous leur personnage |
| Déjà archivés, introuvables, doublons | Gardés, avec un bouton pour copier les introuvables |
| Annuler | Revient à l'étape 1 **en gardant le texte collé** |
| Confirmation | Confirmation qui liste les personnages et les mules |

### Avertissements (`/warnings-management` et `/warnings/:id/:pseudo`, lecture : TR)

| Avant | Après |
|---|---|
| Deux pages (`ManageWarnings`, `ViewWarnings`) | Une seule vue ; les deux URL restent |
| « Retour aux membres » | « ← Tous les avertissements » et « Ouvrir sa fiche » |
| Recherche (pseudo, classe, description, auteur), tri par date | Gardés |
| Ajouter (M dans l'interface ; TR accepté par le serveur) | Ajouter ouvert à la table ronde (décision 6) |
| Modifier la description, supprimer (M) | Gardé ; bandeau « Lecture seule » pour les autres |
| Compteur n / 1000, « Inconnu » si l'auteur a été supprimé | Gardés |
| — | **Nouveau** : filtre par auteur, ligne de synthèse, motifs fréquents (partagés avec la fiche), « n au total » |

### Rangs de fonction (`/rangs-fonction`, M)

| Avant | Après |
|---|---|
| Un bloc par rang, changer, retirer, attribuer | Une dalle par rang avec son logo, sa description et son effectif |
| Retirer : choisir le rang d'ancienneté, celui de l'ancienneté par défaut | Gardé |
| Recherche (pseudo, compte Ankama), « Aucun résultat » | Gardés |
| Attribuer : recherche puis rang | Gardé ; le rang se choisit sur des cartes avec logos |

### Utilisateurs (`/admin/users`, M)

| Avant | Après |
|---|---|
| Recherche sur le compte | Sur le compte **ou le personnage lié** |
| Filtre par rôle (liste déroulante) | Puces avec effectifs |
| Changer le rôle ou le personnage, puis déconnexion forcée | Gardé ; on revient à l'état d'avant si le serveur refuse, **rôle compris** |
| Déconnecter, Supprimer | Gardés ; confirmation complétée |
| « Réinitialiser les filtres » | Gardé |
| Un compte Dams apparaissait comme « Utilisateur » | Il apparaît comme « Dams » ; le rôle n'est pas proposé |
| — | **Nouveau** : légende des rôles, compte sans personnage en rouge, personnage archivé lié affiché |

## Tests

- **PHPUnit, 319 tests, tous verts.** Nouveaux tests :
  - `RegistreToolsSummaryTest` : les quatre rôles et l'absence d'effet de bord ;
  - `GhostWorkflowTest` : la suppression d'un signalement (403, 404, 409) et le refus de la clôture à un lead ;
  - `ActionAuthorTest` : l'auteur dans les messages Discord et sur la liste noire ;
  - les deux nouvelles routes ajoutées à `MemberAccessTest`.
- **Vitest** : 85 tests verts. ESLint ne signale rien sur les fichiers touchés.
- **Captures** à 1440 et 375 px, prises dans le navigateur intégré (décision 11 : pas de Playwright dans le dépôt) : `docs/design/captures/outils-etape1/`, `outils-etape2/` et `outils-etape3/`.

## Ce qu'il faut configurer

- **Migration** : la migration `Version20261209120000` ajoute `blacklist.created_by_id` et `created_at`, sans perte de données.
  - **Attention** : sur la base de dev, `Version20261203120000` (purge fantômes v1) était aussi en attente, et je ne l'ai pas jouée. Un `doctrine:migrations:migrate` joue les deux.
  - Ne jamais utiliser `schema:update --force`.
- **n8n** :
  - l'événement `blacklist_added` porte maintenant `by` ;
  - `archivage_added` peut aussi arriver pour une mule (`{mule, by}`), par le même webhook.

  À vérifier dans le salon Discord au premier passage.

## Ce qui reste ouvert

- **Avertissements en lecture seule** (table ronde) : la logique est en place, mais la page n'a pas été vue avec un compte non-Meneur.
- **Cartes de fantômes** : vérifiées avec une réponse simulée dans le navigateur, faute de signalé dans la manche réelle.
- **Avertissements sur mobile** : la date et l'auteur ne se rangent pas côte à côte, car ils ne sont pas voisins dans le tableau. C'est lisible, mais un peu long.
- **Rangs de fonction** : `/admin/special-ranks` met plusieurs secondes à répondre en dev. Il faudra l'examiner à part.
