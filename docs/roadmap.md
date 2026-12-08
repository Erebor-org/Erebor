# Roadmap de la refonte d'erebor-dofus.fr

> Tenue à jour par Claude Code : cocher un lot quand sa PR est fusionnée, et ajouter la date. Une case = une branche = une PR = une mise en production.

## Décisions

- **Direction artistique** : thème « Royaume » (noir bordeaux, rouge et or, Cinzel, cadres à coins dorés), avec la montagne comme métaphore de progression.
- **Relief** : fausse 3D partout (SVG isométrique et CSS), **au plus une scène en vraie 3D par page**, avec Three.js. Pour l'instant : la montagne de l'accueil.
- **Thème** : clair, sombre et royaume (par défaut). La personnalisation des couleurs (`/theme-customizer`) est retirée (décision du 7 décembre 2026).
- **En pause** : le voyage d'arrivée et la salle du trône.
- **Aucune fonctionnalité existante supprimée.**

## Phase 0 : cadrage (fait avec Claude, hors dépôt)

- [x] 0.1 Direction artistique
- [x] 0.2 Maquette de l'accueil
- [ ] 0.3 Design system complet (complété au fil des lots)
- [ ] 0.4 Modèle de données des nouveautés (événements, entraide, titres, journal)

## Phase 1 : socle visuel

- [x] 1.1 Tokens, polices, fond et ornements (avec le lot 01) (7 décembre 2026)
- [x] 1.2 Header, footer, structure de page (avec le lot 01) (7 décembre 2026)
- [x] 1.3 Composants de base et page `/styleguide` (avec le lot 01) (7 décembre 2026)
- [ ] 1.4 Recherche globale Ctrl+K et aide « ? »
- [ ] 1.5 Bouton « ! » Signaler / Proposer, envoyé vers Discord via n8n

## Phase 2 : nouveau style pour l'existant, et nouveautés sans nouvelles données

- [x] 2.1 **Accueil avec la montagne 3D** : spec `docs/specs/01-accueil.md` (7 décembre 2026)
- [ ] 2.2 Membres (fiches et tableau)
- [ ] 2.3 Fiche publique du membre et Chemin des rangs
- [ ] 2.4 Le Conseil
- [ ] 2.5 Pages admin au style outil
- [ ] 2.6 Tableau de bord de la direction et dashboard recruteur
- [ ] 2.7 Gazette et chronologie d'un membre (le journal `GuildEvent` et le fil d'activité existent déjà : il reste les pages)
- [ ] 2.8 Statistiques et Roues

## Phase 3 : nouvelles données communautaires

- [ ] 3.1 Événements et inscriptions (remplace la carte « bientôt » de l'accueil). ⚠️ Des tables non mappées `events` et `event_participants` contiennent des données : les étudier avant de concevoir le modèle.
- [ ] 3.2 Annuaire d'entraide (remplace la carte « bientôt » de l'accueil)
- [ ] 3.3 Parcours du nouveau membre

## Phase 4 : gamification

- [ ] 4.1 Titres de guilde
- [ ] 4.2 Classements bienveillants
- [ ] 4.3 Titres débloqués (parcours, participation)

## Phase 5 : vitrine et immersion (en pause)

- [ ] 5.1 Page publique « Rejoindre Erebor »
- [ ] 5.2 Salle du trône
- [ ] 5.3 Décorations de saison
- [ ] 5.4 Ressources et veille Dofus
- [ ] 5.5 Teaser des prochaines fonctionnalités

## Correctifs hors lots

- [x] Sécurité de l'API personnages (R4, R6a, R6b, R6c) : registre complet réservé aux comptes, liste d'inscription minimale, doublon `/characters/lead` retiré, mules au format explicite, rang classique à l'import, routes brutes `/characters/all` et `/characters/with-recruiters` supprimées (8 décembre 2026)
