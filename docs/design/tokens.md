# Tokens de design (thème « Royaume »)

À implémenter en **variables CSS** (`:root` ou classe de thème), exposées à Tailwind via `theme.extend` (`colors`, `fontFamily`, `boxShadow`…), pour que les classes utilitaires et les composants utilisent les mêmes valeurs. Noms de variables proposés : ajuster à la convention du dépôt si elle existe.

## Couleurs

| Rôle | Variable | Valeur | Usage |
|---|---|---|---|
| Fond le plus profond | `--er-bg` | `#0e0809` | fond de page |
| Fond page (dégradé) | `--er-bg-glow` | `#3d1219` | halo radial en haut à droite : `radial-gradient(ellipse 80% 55% at 68% 18%, #3d1219 0%, #170b0d 45%, #0e0809 75%)` |
| Panneau | `--er-panel` | `#1c1012` | cartes et cadres (variante dégradée : `linear-gradient(160deg, #2a1518, #170c0e)`) |
| Panneau clair | `--er-panel-2` | `#241417` | en-têtes de cartes, survols |
| Or | `--er-gold` | `#d4a648` | bordures, boutons principaux, losanges de rang |
| Or clair | `--er-gold-light` | `#e8c46a` | liens, sur-titres (kickers), chiffres mis en avant |
| Or pâle | `--er-gold-pale` | `#f6dc97` | « toi » / état actif, survol des liens |
| Rouge Erebor | `--er-red` | `#8e1b2a` | boutons secondaires pleins, avatar, rang actuel |
| Rouge vif | `--er-red-bright` | `#b3263a` | losange du rang actuel, puces importantes |
| Texte | `--er-text` | `#f1e6d2` | texte principal |
| Texte doux | `--er-text-soft` | `#d9cbb2` | paragraphes secondaires |
| Texte discret | `--er-muted` | `#c2b39b` | légendes (contraste correct sur `--er-panel`) |
| Texte très discret | `--er-faint` | `#a8987f` | dates, mentions (petits textes : vérifier le contraste sur le fond réel) |
| Filet | `--er-line` | `rgba(212,166,72,.35)` | bordures de cartes |
| Filet léger | `--er-line-soft` | `rgba(212,166,72,.2)` | séparateurs internes |
| Braise | `--er-ember` | `#ffb070` (lueur `#e8622c`) | particules décoratives seulement |

**Graphiques** (spec 07, statistiques) : une couleur par rôle, validée sur `--er-panel` (`#1c1012`), lisible pour les daltoniens, contraste de 3:1 ou plus. **N'en ajouter aucune autre.** Déclarées dans `:root`, communes à tous les thèmes.

| Rôle | Variable | Valeur |
|---|---|---|
| Quantités (barres, arrivées) | `--er-chart-qty` | `#b98b2e` |
| Départs, ce qui part trop tôt | `--er-chart-out` | `#c8404f` |
| Taux (dégradé depuis le transparent) | `--er-chart-rate` | `#d6aa50` |

Les valeurs s'écrivent dans les couleurs du texte, jamais dans celles des séries.

**Podium** (tableau du recrutement, spec 07) : la couleur de la marche et du liseré du portrait. Ce ne sont pas des couleurs de graphique.

| Place | Variable | Valeur |
|---|---|---|
| 1re (or) | `--er-medal-gold` | `#e8c46a` |
| 2e (argent) | `--er-medal-silver` | `#c9ced6` |
| 3e (bronze) | `--er-medal-bronze` | `#c08a55` |

**Rangs franchis, actuel et à venir** (losanges, jalons, marches) :
- rang franchi : remplissage `--er-gold` ;
- rang actuel : remplissage `--er-red-bright` sur fond or, ou or pâle avec halo ;
- rang à venir : contour or, remplissage transparent.

## Typographies

| Rôle | Police | Graisse | Taille |
|---|---|---|---|
| Titre de page (h1) | **Cinzel** | 600 | `clamp(40px, 4.6vw, 62px)`, interligne 1.06, `text-wrap: balance` |
| Titre de section (h2) | Cinzel | 600 | 28 à 30 px |
| Titre de carte (h3) | Cinzel | 600 | 20 à 21 px |
| Sur-titre (kicker) | Cinzel | 500 | 12 à 14 px, MAJUSCULES, `letter-spacing: .2em` à `.3em`, couleur `--er-gold-light` |
| Navigation | Cinzel | 500 | 14 px, `letter-spacing: .08em` |
| Texte | **Alegreya Sans** | 400/500/700 | 17 px, interligne 1.5 (16 px dans les pages outils) |
| Petit texte | Alegreya Sans | 400 | 13 à 15 px |

Chargement : de préférence en auto-hébergé (paquets `@fontsource/cinzel` et `@fontsource/alegreya-sans`), sinon Google Fonts. Polices de repli : `Georgia, serif` pour Cinzel, `'Trebuchet MS', sans-serif` pour Alegreya Sans.

## Espacements, rayons, ombres

- **Grille de page** : conteneur `max-width: 1340px`, marges latérales 40 px (16 à 20 px sur mobile).
- **Espaces verticaux** : 40 px entre les sections de l'accueil, 22 à 24 px dans une section, 24 px de marge intérieure dans les cartes.
- **Rayons** : **0** sur les cadres, cartes et boutons (le style est taillé, pas arrondi). Seuls les avatars et pastilles sont ronds.
- **Ombres** :
  - au repos : aucune, ou `0 30px 60px rgba(0,0,0,.45)` pour les grands panneaux ;
  - au survol : `0 24px 40px rgba(0,0,0,.55), 0 0 0 1px #d4a648` ;
  - texte sur visuel : `0 4px 24px rgba(0,0,0,.6)`.

## Ornements

- **Coins dorés** : chaque panneau encadré porte deux équerres dorées, en haut à gauche et en bas à droite (18 × 18 px, trait de 2 px, `--er-gold`), en pseudo-éléments `::before` et `::after`. C'est la signature visuelle du thème.
- **Losange** : un carré tourné de 45°, avec une bordure de 2 px en or. Il sert d'icône de rang, de puce de liste et de séparateur.
- **Emblème** : une montagne et une couronne au trait doré (voir la maquette, en-tête).

## Pierre (thème Royaume, lot 2.1b)

Le fond de page et les cartes « dalle » ne s'appliquent **qu'en thème Royaume** (`[data-theme="royaume"]`). Les thèmes clair et sombre gardent leurs fonds unis. Royaume est le thème par défaut : le 8 décembre 2026, la clé d'enregistrement est passée à `theme-v2`, si bien que tout le monde y est revenu une fois, puis chacun garde son nouveau choix (`stores/themeStore.js`, `index.html`).

| Rôle | Variable ou classe | Valeur |
|---|---|---|
| Lueur de page | `--er-stone-glow` | `radial-gradient(ellipse 80% 40% at 60% 12%, rgba(90,24,32,.55) 0%, rgba(23,11,13,.2) 50%, transparent 75%)` |
| Fond de page | `#app` (Royaume) | lueur, puis `textures/pierre-sombre.webp` en mosaïque de 512 px, sur `--er-bg` |
| Montagnes du bas de page | `.er-peaks-bottom` (posé dans `App.vue`) | `textures/montagnes.webp`, calé en bas, 640 px de haut, opacité .55, sans souris |
| Montagnes du haut (registre) | `.rg-page` (`RegistreView.vue`) | `textures/montagnes.webp`, centré, 2400 px de large, derrière le titre et la salle (maquette `.realm`) |
| Voile de la dalle | `--er-slab-tint` | `linear-gradient(165deg, rgba(84,34,38,.62), rgba(18,9,11,.92) 72%)` sur `textures/pierre.webp` (380 px) |
| Liseré de la dalle | `--er-slab-line` / `--er-slab-line-hover` | or à 30 % / 70 % |
| Biseau | `--er-slab-shadow` / `--er-slab-shadow-hover` | ombres internes (lumière en haut, ombre en bas) ; au survol, filet or et halo `rgba(212,166,72,.22)` |
| Titre gravé | `.er-carved`, `--er-carved` | `linear-gradient(180deg, #fbe7b0, #e2b65a 45%, #a8772a)` en texte, ombre portée noire ; or uni hors Royaume |

- **Carte dalle** : `FramePanel variant="pierre"`. Double équerre dorée aux **4 angles** (au lieu de 2 pour les autres variantes). Combinable avec `lift` sur les vitrines. Hors Royaume, elle s'affiche comme `variant="gradient"`.
- **Textures** : `frontend/src/assets/textures/` (`pierre-sombre.webp` 9 Ko, `pierre.webp` 20 Ko, `montagnes.webp` 27 Ko).

## La Taverne (lot 10)

Déclarées dans `:root`, communes à tous les thèmes.

| Rôle | Variable | Valeur |
|---|---|---|
| Case « identique » (dégradé) | `--er-guess-good` → `--er-guess-good-deep` | `#2a6e41` → `#1d4d2d`, texte `--er-on-red` (4,9:1) |
| Case « différent » (dégradé) | `--er-guess-bad` → `--er-guess-bad-deep` | `#a3233a` → `#7a1626`, texte `--er-on-red` |
| Case « proche » | `--er-gold-light` → `--er-gold` | texte `--er-on-gold` |
| Rareté Commun, Rare, Épique, Légendaire | `--er-rarity-commun`, `-rare`, `-epique`, `-legendaire` | `#c9c2b4`, `#6fa8dc`, `#b48ad8`, `#e8c46a` : pastilles seulement, toujours suivies du nom |

Les cases des essais ne se distinguent jamais par la couleur seule : chaque case porte aussi ✓, ≈ ou ×, et les flèches disent de quel côté est la réponse. Sur la fiche (parchemin), la courbe de la Renommée des jeux est en `--er-ink-red` et celle de l'entraide en `--er-ink-partant`, en pointillés.

## Profil d'entraide (lot 08)

**Les trois états d'un donjon** se distinguent par la teinte, **la clarté** et l'icône, jamais par la teinte seule. Bouton actif : fond de l'état et texte `--er-on-state`.

| État | Variable | Royaume | Sombre | Clair | Icône |
|---|---|---|---|---|---|
| Partant pour y aller | `--er-state-partant` | `#a9cdee` (le plus clair) | `#c3dcf3` | `#3679bd` | ✓ |
| Je fais passer | `--er-state-carry` | `--er-gold` | `--er-gold` | `#7a5418` | ★ |
| Je cherche | `--er-state-cherche` | `#c8697a` (le plus sombre) | `#c8697a` | `#8c2440` | loupe |
| Texte sur un état | `--er-on-state` | `#1a0e0a` | `#1a0e0a` | `#ffffff` | |

Contrastes du texte sur l'état actif : 5:1 au moins dans chaque thème.

**Sur le parchemin** de la fiche (identique dans tous les thèmes), les états reprennent les valeurs du thème clair : `--er-ink-partant` `#3679bd`, `--er-ink-carry` `#7a5418`, `--er-ink-cherche` `#8c2440`. Ils colorent l'icône et le filet de chaque colonne ; le texte reste à l'encre.

**Discord**, identique dans tous les thèmes : `--er-discord` `#4f5bd5` (le bleu de la marque `#5865f2`, assombri pour un texte blanc à 5,3:1), `--er-discord-hover` `#4752c4`, `--er-on-discord` `#ffffff`.

**Éléments** (pastilles décoratives, toujours accompagnées du nom) : `--er-el-terre` `#9a6b3a`, `--er-el-feu` `#d0533a`, `--er-el-eau` `#3f86d1`, `--er-el-air` `#4fae6a`, `--er-el-neutre` `#9a9a9a`, `--er-el-multi` `#e8c46a` (lot 11 : « Construis ton équipe »).

**Rôles des classes** (lot 11, spec 11 § 5.1), communs à tous les thèmes. Badges et barres sur fond sombre, toujours accompagnés du nom et d'une icône, jamais distingués par la teinte seule :

| Rôle | Variable | Valeur | Icône |
|---|---|---|---|
| Dégâts | `--er-role-degats` | `#f08a7a` | épée |
| Tank | `--er-role-tank` | `#d2a679` | rempart |
| Protection | `--er-role-protection` | `#8fb6d8` | bouclier |
| Soin | `--er-role-soin` | `#9be07a` | cœur et croix |
| Placement | `--er-role-placement` | `#f6dc97` | flèches |
| Entrave | `--er-role-entrave` | `#c9a2ee` | cadenas |
| Amélioration | `--er-role-amelioration` | `#f2a65a` | flèche montante |
| Invocation | `--er-role-invocation` | `#7fd8cc` | étincelle |

## Parchemin (fiche du registre, lot 2.2)

La fiche d'un membre est un parchemin clair, identique dans les trois thèmes (encre sombre sur papier). Variables communes, déclarées dans `:root` :

| Rôle | Variable | Valeur |
|---|---|---|
| Papier | `--er-parchment` | `#ead8b0` |
| Reflet clair | `--er-parchment-light` | `rgba(255,250,232,.55)` |
| Tache | `--er-parchment-stain` | `rgba(122,74,30,.3)` |
| Pli | `--er-parchment-fold` | `rgba(90,55,25,.18)` |
| Filet | `--er-parchment-line` | `rgba(90,55,25,.45)` |
| Encre | `--er-ink` | `#3a2414` |
| Encre douce | `--er-ink-soft` | `#6a4c30` |
| Encre discrète | `--er-ink-muted` | `#7a5a34` |
| Encre rouge | `--er-ink-red` | `#7a1422` |
| Encre or | `--er-ink-gold` | `#a87a2c` |
| Cire du sceau | `--er-wax` | dégradé radial `#c2384a` → `#8e1b2a` → `#5c0f1a` |
| Texte sur la cire | `--er-wax-text` | `#f3c7b0` |
| Voile des dialogues | `--er-overlay` | `rgba(8,4,5,.72)` |

Bords déchirés par `clip-path`, grain par un filtre SVG `feTurbulence` en surimpression (`mix-blend-mode: multiply`).

## Logos des rangs

- 8 logos d'ancienneté et 5 de fonction (Enrôleur, Troubadour, Conseiller, Main du roi, Vieux roi), dorés à contour sombre, détail bordeaux pour les rangs de fonction. Fichiers : `frontend/src/assets/rangs/rang-*.svg`, atlas `rangs-atlas.png` (8 cases) et `rangs-tous-atlas.png` (13 cases).
- **Toujours passer par `utils/rankTiers.js`** : `getRankVisual(rank).img` (reconnaissance par nom, variantes d'accents comprises), `rankLogo(rank, index)` (repli sur le logo du palier), `SENIORITY_LOGOS`. Un rang inconnu garde un glyphe générique.
- Tailles : 22 px dans les badges et la légende des paliers, 30 px sur l'escalier. Lisibles sur fond clair grâce au contour sombre.

## Logo d'Erebor

- Source : `frontend/src/assets/logo/logo-erebor-512.png`. Les tailles servies (menu 46 px en 1x/2x/3x, page d'inscription, favicons 16/32/48, icônes Apple et Android) sont produites par `node scripts/generate-favicons.js` (redimensionnement `sips`, macOS).

## Animations

| Nom | Effet | Durée |
|---|---|---|
| `lift` | Carte au survol : `perspective(900px) rotateX(5deg) translateY(-6px)` + ombre de survol | 250 ms |
| `bob` | Repère flottant (étiquette « toi ») : monte et descend de 7 px | 2,4 s en boucle |
| `drift` | Nuages : translation horizontale de ±40 px | 14 à 21 s en boucle |
| `rise` | Braises : montent de 300 px en s'estompant | 5 à 9 s en boucle |

Toutes s'arrêtent avec `@media (prefers-reduced-motion: reduce)`. Les pages outils n'utilisent que les transitions courtes (survol, focus).

## Intégration au thème existant (`themeStore.js`, `index.css`, `tailwind.config.js`)

Le site a déjà un système de thème : des variables `--bg`, `--card`, `--primary`, `--accent`, etc., des palettes clair et sombre, une personnalisation via `/theme-customizer` (**retirée dans le lot 01**), et les classes Tailwind `theme-*`. **On s'appuie dessus, on ne le remplace pas.**

**1. Ajouter une palette `royaume`** à côté de `light` et `dark` dans `themeStore.js` et `index.css`, en renseignant les variables existantes :

| Variable existante | Valeur « royaume » |
|---|---|
| `--bg` | `#0e0809` |
| `--bg-muted` | `#170b0d` |
| `--card` | `#1c1012` |
| `--card-hover` | `#241417` |
| `--border` | `rgba(212,166,72,.35)` (ou `#4a3520` si une couleur pleine est nécessaire) |
| `--border-hover` | `#d4a648` |
| `--text` | `#f1e6d2` |
| `--text-muted` | `#c2b39b` |
| `--primary` | `#8e1b2a` |
| `--primary-hover` | `#b3263a` |
| `--accent` | `#d4a648` |
| `--accent-hover` | `#e8c46a` |
| `--link` | `#e8c46a` |
| `--ring` | `#e8c46a` |
| `--success`, `--warning`, `--error` | reprendre ceux du thème sombre actuel |

Les variables `-rgb` correspondantes sont à ajouter aussi.

**2. Ajouter les variables propres au thème**, qui n'existent pas aujourd'hui :
- `--er-gold-light` (`#e8c46a`), `--er-gold-pale` (`#f6dc97`), `--er-red-bright` (`#b3263a`), `--er-faint` (`#a8987f`) ;
- `--er-bg-glow`, la valeur du dégradé de page ;
- `--er-line-soft`.

Les définir pour **chaque** palette (clair, sombre, royaume), afin que les nouveaux composants restent lisibles quel que soit le thème choisi. En thème clair, l'or sur fond blanc doit rester contrasté : utiliser un or foncé, par exemple `#8a6220`.

**3. Les nouveaux composants n'utilisent que des variables**, existantes ou `--er-*`, jamais de couleurs en dur. Exception : **la scène de la montagne**, qui reste une « fenêtre » sombre dans tous les thèmes (fond sombre dans son cadre). En v2, son ciel crépuscule est la variable locale `--m3d-sky` de `Mountain3D.vue`, reprise de la maquette.

**4. Thème par défaut** (validé le 7 décembre 2026, avec le retrait de la personnalisation des couleurs) : **« royaume » par défaut** pour les nouveaux visiteurs. Ceux qui ont déjà choisi clair ou sombre (stocké dans `localStorage`) gardent leur choix. Le sélecteur de thème propose les trois, et la personnalisation des couleurs continue de fonctionner par-dessus. **À valider avec Damien à l'étape 0.**
