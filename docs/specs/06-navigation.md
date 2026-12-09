# Lot 06 : menu et navigation

Branche `feature/navigation`. Statut : **validée par Damien** (9 décembre 2026), étapes 1 à 5 faites.

## 1. Pourquoi

- **Trois portes vers les mêmes outils**, avec des noms différents :
  - le menu « Gestion » de la barre ;
  - la colonne des outils du registre ;
  - les tuiles « Outils » de l'accueil.
- **Exemples de noms qui divergent** :
  - « Blacklist » ou « Liste noire » ;
  - « Tri des inactifs », « Archivage depuis logs » ou « Archivage depuis le log » ;
  - « Dashboard recrutement ».
- **Le menu mobile est une copie à la main du menu de bureau.** L'ordre et les libellés diffèrent, et chaque ajout se fait deux fois.
- **La Veille est en double** : dans la barre et dans les outils du registre.
- **« Membres » n'apparaît pas dans le menu d'un simple membre**, alors que la page `/membres` lui est ouverte.
- **Les adresses mélangent français et anglais** (`/home`, `/wheel`, `/warnings-management`, `/admin/users`).
- **Rien dans la barre ne montre la rubrique en cours** quand on est sur une page d'un sous-menu.

## 2. Décisions de Damien (9 décembre 2026)

1. Un simple membre voit « **Membres** » dans la barre, mais **pas** les outils du registre.
4. (complément du même jour, après l'étape 5) « **Membres** » reste un lien seul pour tout le monde, et les outils ont leur propre onglet « **Outils ▾** » au lieu d'un menu Registre.
2. Les adresses passent **en français**. Les anciennes redirigent : aucun lien ni favori ne casse.
3. On garde « **Blacklist** », jamais « Liste noire », dans toute l'interface.

## 3. La barre, rôle par rôle

Les rôles sont ceux du routeur. Le **serveur reste seul juge** (`access_control`, `IsGranted`) : la barre ne fait que masquer, et aucune règle de droit ne change.

| Qui | Barre |
|---|---|
| Visiteur | Thème · S'inscrire (sans changement) |
| Membre (`ROLE_USER`) | Accueil · **Membres** · Statistiques · Roues ▾ · Profil ▾ |
| Enrôleur, table ronde, Meneur | Accueil · **Membres** · **Outils ▾** · Statistiques ▾ · Roues ▾ · Profil ▾ |
| Dams | même barre que pour un Meneur, plus GW2 ▾ |

**Outils ▾** (enrôleurs et au-dessus) remplace « Gestion » ; « Membres » reste un lien seul :

| Entrée | Adresse | Qui | Compteur |
|---|---|---|---|
| Blacklist | `/blacklist` | enrôleurs et + | entrées |
| La Veille (Bêta) | `/veille` | enrôleurs et + | membres sous veille |
| Archivage depuis le log | `/archivage` | enrôleurs et + | — |
| Avertissements | `/avertissements` | table ronde, Meneurs | avertissements |
| Rangs de fonction | `/rangs-fonction` | Meneurs | porteurs |
| Utilisateurs | `/utilisateurs` | Meneurs | comptes |

- Les compteurs sont ceux de `GET /registre/outils/resume`, déjà servis à la colonne des outils. Un seul appel, à l'ouverture du menu.
- **La Veille quitte la barre** et passe dans Outils ▾, avec son badge Bêta et son compteur.

**Statistiques ▾** (enrôleurs et au-dessus) :
- Vue d'ensemble (`/statistiques`) ;
- Recrutement (`/recrutement`), qui remplace « Dashboard recrutement ».

Pour un membre, « Statistiques » reste un simple lien.

**Roues ▾** :
- Roue des membres (`/roue/membres`) ;
- Roue des classes (`/roue/classes`) ;
- Roue des nombres (`/roue/nombres`).

**Profil ▾** : Mon profil, Thème (le bouton quitte la barre pour un compte connecté), Déconnexion.

**GW2 ▾** (Dams) : sans changement.

**La rubrique en cours** reste surlignée : le parent (Outils, Statistiques, Roues) est marqué actif quand on est sur l'une de ses pages.

**Mobile** : les mêmes rubriques, avec un titre par section (Outils, Statistiques, Roues, GW2, Compte), dans le même ordre que sur bureau.

## 4. Les adresses

| Aujourd'hui | Demain | Ancienne adresse |
|---|---|---|
| `/home` | `/accueil` | redirige |
| `/wheel` | `/roue/membres` | redirige (`/roue` aussi) |
| `/wheel-classes` | `/roue/classes` | redirige |
| `/wheel-numbers` | `/roue/nombres` | redirige |
| `/warnings-management` | `/avertissements` | redirige |
| `/warnings/:id/:pseudo` | `/avertissements/:id/:pseudo` | redirige |
| `/admin/users` | `/utilisateurs` | redirige |
| `/archivage-log` | `/archivage` | redirige |

Ces adresses ne changent pas : `/membres`, `/veille`, `/blacklist`, `/rangs-fonction`, `/statistiques`, `/recrutement`, `/profil`, `/inscription`, `/gw2/*` et `/styleguide`.

⚠️ **Seules les adresses des pages changent, pas celles de l'API.** `/admin/users`, `/blacklist` et `/warnings/…` sont aussi des routes de l'API, protégées par `security.yaml` : elles restent telles quelles.

**Liens à mettre à jour** :
- côté front : barre, accueil, `registreTools.js`, avertissements, rangs de fonction, utilisateurs, roues, fiche du registre, `authStore` et `axios` (redirections après connexion) ;
- côté Discord : `AccountNotifier::PAGE`, qui passe de `/admin/users` à `/utilisateurs` (et son test). Le lien `/recrutement` du récap n8n ne change pas.

## 5. Les libellés, une fois pour toutes

- **Blacklist** partout :
  - la colonne des outils, le titre de la page et ses boutons (« Inscrire sur la blacklist », « Retirer X de la blacklist ? ») ;
  - les alertes du livre d'inscription et des mules (« … est sur la blacklist d'Erebor ») ;
  - l'aide des rôles dans Utilisateurs.

  Les noms internes et les commentaires ne changent pas.
- **Archivage depuis le log** remplace « Tri des inactifs » et « Archivage depuis logs ».
- **Recrutement** remplace « Dashboard recrutement ».
- **Roue des membres / des classes / des nombres**, en minuscules, remplace « Roue Dofus » et « Roue des Membres ».

## 6. Sous le capot

- **`frontend/src/utils/navigation.js`** devient la seule source de navigation : rubriques, entrées, adresses, rôles et compteurs. La barre de bureau, le menu mobile et les tuiles de l'accueil la lisent. Les outils du registre restent dans `registreTools.js`, que `navigation.js` réutilise.
- **`NavigationBar.vue`** est **restylé, pas réécrit** (voir `composants.md`) : on garde le style Royaume, `ThemeToggle`, les conditions de rôle et la section GW2. Les deux listes écrites à la main sont remplacées par des boucles sur `navigation.js`.
- **Menus déroulants** : ils s'ouvrent au clic, se ferment avec Échap ou un clic à côté, gardent `aria-expanded` et rendent le focus au bouton.
- **Aucune animation** gênante : `prefers-reduced-motion` est respecté.

## 7. Hors lot

- **Recherche rapide d'un membre (🔍)** : renvoyée au lot 1.4 (recherche globale Ctrl+K, déjà à la roadmap), qui pourra ouvrir `/membres?fiche=…`.
- **`/theme-demo`** est ouverte sans compte en production. La retirer serait une suppression : à décider à part.

## 8. Plan (un commit par sous-étape)

1. **`navigation.js`** et ses tests vitest : le filtrage par rôle (un membre voit Membres mais pas Outils ▾), les libellés et l'ordre.
2. **Adresses en français** : routes, redirections, liens internes, `AccountNotifier` et son test PHPUnit.
3. **La barre**, bureau et mobile, branchée sur `navigation.js` : rubrique active, compteurs, thème dans Profil ▾.
4. **Accueil et libellés** : tuiles générées depuis `navigation.js`, « Blacklist » partout.
5. **Vérification** dans le navigateur, à 1440 et 375 px, pour trois rôles (membre, enrôleur, Meneur), avec captures. Les rôles sont simulés dans le navigateur seulement, sans écriture en base.
6. **Clôture** : roadmap cochée, texte de PR (avant → après), PR vers `main`.

## 9. Ce qui reste à configurer

Rien côté serveur ni dans n8n. Les anciens liens déjà postés dans Discord (`/admin/users`) continueront de marcher grâce aux redirections.
