# PR : la Taverne, lot 10.1 : les retours du 15 décembre

Branche `feature/taverne-retours` → `main`. Titre proposé : « Taverne 10.1 : les retours du 15 décembre ».

Spec `docs/specs/10.1-retours-taverne.md`. Audit, plan et décisions : `docs/audits/taverne-retours-etape0.md` (section 5). Captures : `docs/design/captures/taverne-retours-etape1/` à `etape7/`.

## Ce qui a changé

**Étape 1 : des cibles complètes, et des saisies justes**
- **Éligibilité** (`Taverne/Draw/Eligibility`) : une cible sans visuel ou sans les données d'un retour ou d'un indice n'est jamais tirée, proposée à l'autocomplétion ni acceptée. La réponse d'une énigme déjà en cours reste acceptée. La nuit (`app:taverne:nuit`) compte les cibles écartées par jeu.
- La table ronde voit, dans les outils du registre (`/registre/outils/erebordle`), les fiches de membres à compléter pour Erebordle.
- **Dofusdle Normal = les boss de donjon** seulement. Les textes du jeu ont été mis à jour.
- **Erebordle** : l'autocomplétion montre la classe, le mois d'arrivée et le recruteur, jamais le rang, les métiers ni les mules. Le métier n'est pas requis.
- **Panoplie** : saisie libre, rapprochée côté serveur (Damerau-Levenshtein, tolérance selon la longueur). Aucune liste de candidats ne part vers le navigateur. Limiteur `taverne_probe` : 10 essais de rapprochement par minute.

**Étape 2 : une Chaîne d'artisan explicite**
- Les deux recettes du maillon sont à l'écran, avec leurs ressources communes masquées.
- Le retour se fait par recette : dans les deux, dans A seulement, dans B seulement, ou dans aucune.
- Indices par maillon : les métiers, le type d'une ressource commune, puis sa première lettre.
- Mode **Difficile** en partie libre : les recettes sont masquées.

**Étape 3 : les récompenses**
- Les ornements ne jouent leur animation qu'une fois.
- Chaque récompense dit **comment la débloquer** (au survol dans l'Apparence, et dans son panneau), avec sa rareté, la progression (« 3 sur 5 ») et un lien vers l'endroit où la gagner. Les récompenses secrètes gardent un texte vague.

**Étape 4 : la page `/classements`**
- Une page à part, dans la navigation principale. `/taverne/classements` y **redirige**.
- **L'Ascension** : la Renommée du mois, la seule qui fait des champions.
- **La Précision** : les points obtenus sur les points possibles, lissés vers la moyenne de la guilde. Le seuil est de 10 énigmes jouées et C = 10, tous deux en paramètres.
- Le podium, la liste, « Mon classement », l'option de masquer son pseudo, et une bulle « ? » qui explique chaque classement. Une seule requête SQL par classement.

**Étape 5 : l'accueil**
- **Les sorties du jour** : les demandes d'entraide du jour, avec les filtres « Tout », « Me correspond » et « Ce soir ». « Je viens » ouvre la demande.
- **Le podium du mois** en fausse 3D : l'Ascension et la Précision alternent (en pause avec `prefers-reduced-motion`). Si le mois précédent est vide, on voit les premiers du mois en cours. Réponse en cache 5 minutes.

**Étape 6 : la fiche partout**
- Un clic sur un portrait ouvre la fiche du membre, partout : classements, Taverne, accueil, entraide, recrutement, statistiques, veille, recruteur dans la fiche.
- C'est la **même** fiche qu'au registre (`memberSheetStore`, `MemberSheetHost` monté dans `App.vue`), avec `?fiche=` dans l'adresse. L'identifiant Discord reste visible de la table ronde seulement.

**Étape 7 : les champions du mois**
- Table `season_champion`, migration `Version20261215180000`, avec reprise des saisons déjà closes. La clôture du 1er y écrit les 3 premiers de l'Ascension avec leur Renommée figée.
- Une clôture rejouée ne double ni les Gargandyas ni la cloche.
- **La cloche « Champion »** : « Tu finis 3ᵉ de l'Ascension en novembre : l'ornement Gargandyas #3 et la couronne sont à toi jusqu'au 31 décembre. » Elle remplace, pour les Gargandyas, la cloche générique des récompenses.
- **La couronne** (or, argent, bronze, rang gravé) se pose à droite du pseudo pendant tout le mois suivant, dans : le registre (fiches et tableau), le titre de la fiche, les classements (liste et podium), la Taverne, l'accueil (podium et ligne « Champions de novembre ») et l'entraide. Au survol et au focus : « Couronne de novembre : 1ʳᵉ place de l'Ascension ». Rien ne bouge, et rien ne s'affiche quand le pseudo est masqué.
- **Le palmarès** dans l'onglet Taverne de la fiche, et **le Panthéon** dans l'onglet Records de `/classements` (le mois en cours en pointillés, le plus couronné, le nombre de champions différents).

**Docs**
- `docs/roadmap.md` (case cochée le 15 décembre 2026).
- `docs/specs/10-mini-jeux.md` : décisions, jeux, API et écrans.

## Tests

- **Serveur** : 585 tests OK, 1 ignoré. Nouveaux tests : éligibilité, rapprochement de Panoplie et limiteur, Chaîne d'artisan, « comment le débloquer », Ascension et Précision, podium de l'accueil, champions (couronne du 1er au dernier jour du mois suivant, jamais pour la Précision, couronne dans les API, palmarès, Panthéon, cloche, clôture rejouée).
- **Front** : 201 tests vitest OK, `vite build` sans erreur. `jsdom` et `@vue/test-utils` sont ajoutés en dépendances de dev.

## Ce qu'il faut configurer à la mise en ligne

1. Lancer `doctrine:migrations:migrate` : migration `Version20261215180000` (`season_champion`).
2. Paramètres facultatifs : `app.taverne.precision_prior` (C, 10 par défaut) et `app.taverne.precision_min` (seuil, 10 énigmes), dans `config/services.yaml`.
3. Le limiteur `taverne_probe` (10 par minute) utilise le stockage des limiteurs existant : rien à créer.
4. Après le déploiement, lancer `app:taverne:nuit` une fois (ou attendre minuit) pour voir le rapport des cibles écartées. Il peut aussi servir à repérer les fiches à compléter.

## Ce qui reste ouvert

- **La cloche n'affiche pas la couronne** : ses messages sont du texte, sans pseudo structuré.
- **L'entraide** n'a pas pu être capturée en dev, faute de demandes. La couronne et la fiche y sont branchées, mais vérifiées par les tests seulement.
- **La fiche partout** : quelques portraits restent sans clic, volontairement (sa propre carte dans l'Apparence, les personnages d'illustration, la cloche). La liste est dans le commit de l'étape 6.
- **Chaîne d'artisan** : on masque aussi les ressources des maillons suivants (« later »), ce qui est plus strict que la spec. L'indice 1 (les métiers) est presque redondant maintenant que les deux recettes sont à l'écran : à revoir après quelques jours de jeu.
- Sur la base de dev, aucun champion n'existe tant que novembre est vide. Pour les captures de l'étape 7, une ligne a été ajoutée puis retirée.
- Les duels (10c) et les skins animés (10d) restent à faire.
