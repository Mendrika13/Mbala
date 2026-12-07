# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | … |
| ETU 1 (numéro étudiant du membre 1) | … |
| Membre 2 (nom, prénom) | … |
| ETU 2 (numéro étudiant du membre 2) | … |
| Contexte choisi (gargote, papeterie, autre) | … |
| Nom du projet | … |
| Adresse du dépôt Git | … |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | À faire | … |
| 2 | Environnement installé | À faire | … |
| 3 | Premier « Hello » avec Flight | À faire | … |
| 4 | Cahier des charges lu et note de recherche commencée | À faire | … |
| 5 | Modèle de données et base SQLite | À faire | … |
| 6 | Première entité de bout en bout (clients) | À faire | … |
| 7 | Authentification et rôles | À faire | … |
| 8 | Maquettes et retours visuels | À faire | … |
| 9 | Jalon de fin de séance | À faire | … |

---

## Étape 1 : Organisation du binôme

- [ ] Contexte et nom du projet choisis
- [ ] Dépôt Git partagé créé, les deux membres y ont accès
- [ ] `.gitignore` en place (au minimum `vendor/`)
- [ ] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :** …

**Difficultés rencontrées :** …

---

## Étape 2 : Environnement

- [ ] PHP installé (version : …)
- [ ] Composer installé (version : …)
- [ ] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [ ] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** …

---

## Étape 3 : Premier « Hello » avec Flight

- [ ] FlightPHP installé
- [ ] Une première route répond dans le navigateur
- [ ] Choix de départ : minimal / squelette (barrer la mention inutile)
- [ ] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

…

---

## Étape 4 : Cahier des charges et note de recherche

- [ ] Cahier des charges lu par les deux membres
- [ ] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [ ] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| … | … | … | … | … |

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| … | … | … |

---

## Étape 5 : Modèle de données et base SQLite

- [ ] Attributs, types, clés et contraintes définis pour chaque entité
- [ ] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [ ] Fichier `schema.sql` écrit
- [ ] Fichier `seed.sql` avec des données de démonstration
- [ ] Base SQLite créée à partir des scripts
- [ ] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**

…

**Difficultés rencontrées :** …

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [ ] | … | … |
| Pagination | [ ] | … | … |
| Détail | [ ] | … | … |
| Page 404 pour un identifiant inexistant | [ ] | … | … |
| Formulaire de création avec validation côté serveur | [ ] | … | … |
| Modification | [ ] | … | … |
| Suppression avec confirmation | [ ] | … | … |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

…

---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [ ] | … | … |
| Connexion avec mot de passe haché | [ ] | … | … |
| Déconnexion | [ ] | … | … |
| Protection des pages selon le rôle | [ ] | … | … |
| Contrôle des droits sur chaque route | [ ] | … | … |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

…

---

## Étape 8 : Maquettes et retours visuels

- [ ] Croquis ou maquettes des écrans principaux ajoutés au dépôt
- [ ] Messages de succès et d'erreur présents
- [ ] État « liste vide » présent
- [ ] Indicateur de chargement ou retour après une action

**Décisions de design prises (couleurs, polices, composants) :** …

---

## Étape 9 : Jalon de fin de séance

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` expliquant comment installer et lancer le projet
- [ ] Base SQLite créée par script
- [ ] Liste des clients affichée depuis la base

**Adresse du dernier commit : …**

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| … | … | … | … | … |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 | … |
| Membre 2 | … |

---

## Bilan du binôme

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Points à reprendre avec l'enseignant :** …
