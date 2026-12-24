# Correctif des accès : le site est réservé aux membres actifs

Préalable du lot 16 (statuts et personnages). Branche `fix/acces-membres-actifs`.

## Le problème

`User::getRoles()` donne `ROLE_USER` à tout compte, et rien ne regardait si le personnage relié était
encore en guilde. Un ancien membre, ou un compte créé sans personnage, lisait donc le registre, les
statistiques, les événements et l'entraide.

## Ce qui change

- **Serveur** : `App\Security\MemberAccess` dit qui est membre, c'est-à-dire un compte relié à un
  personnage non archivé, ou un rôle d'administration (`ROLE_ADMIN` et au-dessus, `ROLE_DAMS`
  compris). `MemberAccessListener` répond 403 `not_member` aux autres, sur toute l'API.
- **Tout est fermé par défaut** : seule la liste `app.member_access.open_paths`
  (`config/services.yaml`) reste ouverte. Elle contient la connexion, l'inscription, le retour de
  Discord, le mot de passe, les images publiques et le compte lui-même. Un test balaie toutes les
  routes du routeur : une route ajoutée plus tard est fermée sans qu'on y pense.
- **Tout de suite, et sans reconnexion** : le statut est lu en base à chaque appel (une requête par
  clé primaire). Archiver ferme l'accès, réactiver le rouvre, avec le même jeton.
- **Page `/sans-membre`** (maquette V8 du lot 16) : elle dit quoi faire et propose « Se déconnecter ».
  Elle relit le compte au retour sur l'onglet et chaque minute, et rouvre le site seule.
- `/user/profile`, la connexion et l'inscription renvoient un champ `member`.

## Choix validés par Damien (24 décembre 2026)

- **Un animateur d'événements sans membre actif perd l'accès** : `ROLE_ANIMATEUR` n'est pas un rôle
  d'administration.
- **Un compte avec un rôle d'administration garde tous ses droits même si son personnage est
  archivé.** Quand un lead ou un enrôleur part, il faut donc aussi lui retirer son rôle dans la page
  Utilisateurs.

## Avant de mettre en ligne

Aucune migration, aucune variable à configurer. Pour savoir quels comptes seront fermés :

```sql
SELECT u.id, u.username, u.roles, c.pseudo, c.is_archived
FROM "user" u LEFT JOIN characters c ON c.id = u.character_id
WHERE (c.id IS NULL OR c.is_archived)
  AND u.roles::text !~ 'ROLE_(ADMIN|SUPER_ADMIN|OWNERS|DAMS)';
```

Un membre actif qui y figure doit être relié à sa fiche dans la page Utilisateurs.

## Tests

- `tests/Controller/ActiveMemberAccessTest.php` : balayage de l'API, archivage puis retour, rôles
  d'administration, compte sans personnage, visiteur. Les tests qui utilisaient un compte sans
  personnage comme simple membre lui donnent maintenant un personnage.
- `RewardTest::testOmegaAndRankTitles` échoue déjà sur `main` : il dépend de la date du jour, sans
  rapport avec ce correctif.
- Écran vérifié à 1440 et 375 px avec des réponses d'API simulées, pas avec un vrai compte archivé.
