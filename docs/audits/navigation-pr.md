# PR — Lot 06 : menu et navigation (et Bellaphone, 20e classe)

Branche `feature/navigation` → `main`. Spec : `docs/specs/06-navigation.md`. Captures : `docs/design/captures/navigation/`.

## Ce qui change

### La barre, rôle par rôle

| Qui | Avant | Après |
|---|---|---|
| Membre | Accueil · Statistiques · Roue ▾ | Accueil · **Membres** · Statistiques · Roues ▾ |
| Enrôleur, table ronde, Meneur | Accueil · Membres · Veille · Statistiques · Roue ▾ · Gestion ▾ | Accueil · Membres · **Outils ▾** · Statistiques ▾ · Roues ▾ |
| Dams | la même, plus GW2 ▾ | la même, plus GW2 ▾ |

- **Outils ▾** remplace « Gestion ».
  - Il contient Blacklist, La Veille (Bêta), Archivage depuis le log, Avertissements, Rangs de fonction et Utilisateurs.
  - Chaque outil affiche son compteur, venu de `GET /registre/outils/resume`.
  - La liste est la même que celle de la colonne des outils.
- **La Veille quitte la barre** et passe dans Outils ▾, avec son badge Bêta.
- **Statistiques ▾** contient Vue d'ensemble et Recrutement, qui s'appelait « Dashboard recrutement ».
- **Profil ▾** contient Mon profil, Thème et Déconnexion. Le bouton de thème reste dans la barre pour un visiteur.
- **La rubrique de la page en cours est surlignée**, sous-pages comprises.
- **Les menus** :
  - un seul est ouvert à la fois ;
  - ils se ferment avec Échap (le focus revient au bouton), au clic à côté et au changement de page.
- **Mobile** : les mêmes rubriques, une section par menu, avec des espacements réguliers.

### Une seule source

`frontend/src/utils/navigation.js` alimente la barre de bureau, le menu mobile et les tuiles « Outils » de l'accueil. Avant, il y avait deux menus écrits à la main et une liste à part pour l'accueil.

### Adresses en français

| Avant | Après |
|---|---|
| `/home` | `/accueil` |
| `/wheel`, `/wheel-classes`, `/wheel-numbers` | `/roue/membres`, `/roue/classes`, `/roue/nombres` (`/roue` mène à la roue des membres) |
| `/warnings-management`, `/warnings/:id/:pseudo` | `/avertissements`, `/avertissements/:id/:pseudo` |
| `/admin/users` | `/utilisateurs` |
| `/archivage-log` | `/archivage` |

- Chaque ancienne adresse redirige vers la nouvelle. Les liens, les favoris et les messages Discord déjà postés restent valables.
- Les adresses de l'API (`/admin/users`, `/warnings/…`) ne changent pas.
- Le lien des notifications Discord de comptes pointe maintenant vers `/utilisateurs`.

### Libellés

- **« Blacklist » partout**, jamais « liste noire » : colonne des outils, page Blacklist, alertes du livre d'inscription et des mules, aide du rôle Enrôleur.
- **« Archivage depuis le log »** remplace « Tri des inactifs » et « Archivage depuis logs ».
- **« Roue des membres / des classes / des nombres »** remplace « Roue Dofus » et « Roue des Membres ».

### Accueil

- Les tuiles « Outils » viennent de `navigation.js`.
- Un simple membre gagne la tuile Membres.

### Bellaphone, 20e classe

- Bellaphone apparaît partout où l'on choisit ou affiche une classe : registre, profil, roue des classes et statistiques.
- Le serveur l'accepte comme classe.
- Les visuels sont provisoires : un portrait et une figure en contour grisé.
- `utils/classes.js` devient la seule source des portraits. Le menu, le profil et l'inscription avaient chacun leur propre liste.
- Une classe inconnue affiche le portrait générique, au lieu de celui d'Iop ou de Crâ.

## Tests

- **Vitest** : 100 tests verts, dont 13 nouveaux pour la navigation (filtrage par rôle, rubrique active, tuiles) et ceux de Bellaphone.
- **PHPUnit** : 326 tests verts, dont le lien Discord `/utilisateurs` et `MemberFieldsClassTest`.
- **ESLint** : propre sur les fichiers modifiés. Les deux erreurs anciennes de la barre ont disparu avec le code mort.
- **Vérifications dans le navigateur** :
  - en Meneur et en simple membre (rôles simulés dans le navigateur seulement, sans écriture en base) ;
  - à 1440, 1024 et 375 px ;
  - chaque ancienne adresse redirige ;
  - Bellaphone apparaît dans le livre d'inscription et dans la roue des classes.

## Ce qui reste ouvert

- **La recherche rapide d'un membre** est renvoyée au lot 1.4 (Ctrl+K).
- **`/theme-demo`** est ouverte sans compte en production. La retirer serait une suppression : à décider à part.
- **Les vrais visuels de Bellaphone** : la marche à suivre est dans `docs/design/assets/README.md`.
  - Déposer `bellaphone.avif` et `perso-bellaphone.webp` suffit pour le portrait et la figure.
  - La salle 3D demande en plus de compléter l'atlas, puis de changer une ligne de `utils/classes.js`.

## Ce qu'il faut configurer

Rien, ni côté serveur ni dans n8n.
