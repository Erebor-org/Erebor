# Lot 11 v9 : « Construis ton équipe » (PR `feature/roues-equipe`)

Spec : `docs/specs/11-roues.md` § 5. Audit et plan : `docs/audits/roues-equipe-etape0.md`. Captures : `docs/design/captures/roues-equipe/`.

## Ce qui change

- **La roue des classes devient « Construis ton équipe »**, sur la même route `/roue/classes`. L'onglet s'appelle « Équipe », et la tuile de l'accueil a un nouveau libellé et une nouvelle description. Le hasard reste à la roue : aucun personnage n'est choisi dans une liste par le site.
  1. **La taille**, du solo au B8. Les tailles plus petites que le nombre de classes choisies sont inactives.
  2. **Les options** : « Une classe peut sortir plusieurs fois », « La roue tire aussi l'élément », et « But de l'équipe » (Polyvalente ou Farm, en B6 et plus).
  3. **La barre « Ta B4 = … »**.
  4. **L'étape 2**, « Tu as déjà des classes en tête ? » : les classes choisies, placées devant les classes tirées.
  5. **L'étape 3**, « La roue tire… parmi » : Toutes les classes, Toutes sauf…, Seulement…, avec des raccourcis par rôle.
- **La roue** tire chaque place restante, une par une (bouton ou Espace) ou en enchaînant les tirages. Comme avant :
  - le tirage est fait avant l'animation (`crypto`, rejet contre le biais) ;
  - la roue tourne à partir de 2 parts ;
  - elle se fige pendant un tirage ;
  - la part tirée passe en or à l'arrêt.
- **Les cartes** montrent :
  - le personnage en pied sur son socle, avec un sexe tiré au hasard et changeable ;
  - le titre, les étoiles et les rôles ;
  - l'élément conseillé selon le palier (Leveling ou Niveau 200). Un clic change l'élément et marque « ton choix ».
  - Les boutons de chaque carte : Fiche, Relancer, Retirer ou Vider.
- **La couverture des rôles** est donnée par 8 barres.
- **Le bilan**, une fois l'équipe complète, contient :
  - le verdict (« Il manque du soin ») ;
  - les points forts ;
  - les relances proposées, ou à défaut les classes à remettre sur la roue ;
  - la difficulté (moyenne des étoiles et alertes) ;
  - au plus 8 conseils sourcés (17 règles déclaratives) ;
  - le profil de l'équipe sur deux axes et le compte des éléments.
- **La fiche de classe**, un tiroir de 520 px, plein écran sur téléphone :
  - elle s'ouvre par « Fiche » sur une carte ou par le « i » des tuiles. Le focus va au titre ; Échap et ✕ rendent le focus au bouton d'origine ;
  - elle donne les 4 voies (ce qu'elles font, « Leveling », « À 200 ») et la note multi-élément ;
  - « Dans la guilde » donne le nombre de membres qui jouent la classe et jusqu'à 6 Dofusbook ;
  - « Pour aller plus loin » mène à Duffus, Yusonara et Dofusbook.
- **La nouvelle route `GET /roues/classes/{breedId}/stuffs`** (`WheelController`, `WheelClassStuffs`) :
  - réservée à `ROLE_USER` et scellée pendant Erebordle (`sealed_paths`) ;
  - elle compte les personnages principaux et les mules actifs de la classe, et renvoie 6 Dofusbook au plus, mules comprises, en `https://www.dofusbook.net/` seulement ;
  - jamais de pseudo Ankama ni d'archivé dans la réponse ; 404 sur une classe inconnue.
- **Les tokens** ajoutent `--er-el-multi` et les 8 couleurs de rôles `--er-role-*`, documentés dans `tokens.md`.
- **La sauvegarde** de l'équipe est gardée sur l'appareil (`erebor.roues.equipe.v1`). L'ancienne sauvegarde de la roue des classes (les classes retirées) est reprise en « Toutes sauf… », puis effacée.
- **Retirés** : `ClassResult.vue` et `utils/wheelClasses.js`, plus importés. Les routes `/roue/*` et les redirections `/wheel*` ne changent pas.
- **Spec mise à jour** :
  - § 4.5 : un ornement par rang ;
  - § 5.6 : les sources des conseils sans lien, 8 conseils ;
  - § 5.7 : le Bellaphone en Eau ou Feu en leveling ;
  - § 5.8 : ni stuffs d'XP en sagesse, ni liens Huzounet et Breakflip, et les mules comptées et montrées ;
  - § 9 : 8 conseils.

## Tests

- PHPUnit : `WheelApiTest`, qui couvre :
  - la fiche : compte, 6 au plus, ordre, mules, sans archivé ni pseudo Ankama, lien hors Dofusbook écarté ;
  - les codes 401, 423 et 404 ;
  - les tests de la roue des membres, qui n'ont pas changé.
- Vitest : `classRoles`, `teamState`, `teamReport`, `teamAdvice`, `teamProfile`, la vue (`teamView`) et la fiche (`classSheet`). Les tests de la roue des nombres sont gardés. Résultat : 42 fichiers et 338 tests, tous verts.
- Le test « 1 000 tirages » de `wheelMath` a désormais une limite de 20 s : il dépassait 5 s quand toute la suite tourne.

## Ce qui reste ouvert

- **Les mules** : « que les stuffs des mules » a été compris comme « les mules comptent, et l'on ne montre d'elles que leur stuff » (Dofusbook, élément, niveau, avec un badge « mule »). Si tu voulais au contraire n'afficher *que* des mules, c'est une ligne de SQL à changer.
- **Le Bellaphone à 200** reste « à venir » : le guide de Huzounet ne le couvre pas encore. Ses voies non plus.
- **Les liens « Pour aller plus loin »** pointent vers les pages générales de Duffus, Yusonara et Dofusbook. Ces sites n'ont pas d'adresse par classe que j'aie pu vérifier.
- **Sur téléphone**, les étapes 2 et 3 ne sont pas repliées : elles s'empilent sous la barre de composition, et la page est longue.
- **Les stuffs mis en avant** (lot 08.1) passeront en premier dans « Dans la guilde » quand ce lot existera.

## À configurer

- Rien. La nouvelle route est déjà couverte par `security.yaml` (`^/roues` → `ROLE_USER`) et par le verrou d'Erebordle (`services.yaml`).
