# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | Fabio |
| ETU 1 (numéro étudiant du membre 1) | 4309 |
| Membre 2 (nom, prénom) | Mendrika |
| ETU 2 (numéro étudiant du membre 2) | 4182 |
| Contexte choisi (gargote, papeterie, autre) | App de vente de ventements |
| Nom du projet | Mbala |
| Adresse du dépôt Git | https://github.com/Mendrika13/Mbala.git |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | Términé | 07/12/26 |
| 2 | Environnement installé | Términé | 07/12/26 |
| 3 | Premier « Hello » avec Flight | Términé | 07/12/26 |
| 4 | Cahier des charges lu et note de recherche commencée | Términé | 08/12/26 |
| 5 | Modèle de données et base SQLite | À faire | … |
| 6 | Première entité de bout en bout (clients) | À faire | … |
| 7 | Authentification et rôles | À faire | … |
| 8 | Maquettes et retours visuels | À faire | … |
| 9 | Jalon de fin de séance | À faire | … |

---

## Étape 1 : Organisation du binôme

- [X] Contexte et nom du projet choisis
- [X] Dépôt Git partagé créé, les deux membres y ont accès
- [X] `.gitignore` en place (au minimum `vendor/`)
- [X] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :** …

**Difficultés rencontrées :** … 

---

## Étape 2 : Environnement

- [X] PHP installé (version : 8.4.26)
- [X] Composer installé (version : 2.2.6)
- [X] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [ ] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** version du php et composer pas vraiment identiques, à vérifier si ça va marcher.

---

## Étape 3 : Premier « Hello » avec Flight

- [X] FlightPHP installé
- [X] Une première route répond dans le navigateur
- [X] Choix de départ : squelette (barrer la mention inutile)
- [ ] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**
Le navigateur envoie une requête HTTP vers l'URL configurée sur le serveur local. Puis, Le point d'entrée unique (`public/index.php`) intercepte la requête et le routeur de FlightPHP associe l'URL à la fonction ou route correspondante.
…

---

## Étape 4 : Cahier des charges et note de recherche

- [X] Cahier des charges lu par les deux membres
- [X] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [X] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| Consulter le catalogue | Oui | Oui | Oui | Oui |
| Gérer son panier | Non | Oui | Non | Non |
| Passer une commande sans paiement | Non | Oui | Non | Non |
| Consulter ses commandes | Non | Oui | Non | Non |
| Gérer produits, variantes et stocks | Non | Non | Oui | Oui |
| Gérer les commandes | Non | Non | Oui | Oui |
| Gérer les utilisateurs et les rôles | Non | Non | Non | Oui |

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Stockage sécurisé des mots de passe | On ne stocke jamais un mot de passe en clair dans la base de données. On utilise la fonction PHP password_hash() pour le transformer en une chaîne illisible (hachage sécurisé). | Documentation officielle PHP |

---

## Étape 5 : Modèle de données et base SQLite

- [ ] Attributs, types, clés et contraintes définis pour chaque entité
- [ ] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [ ] Fichier `schema.sql` écrit
- [ ] Fichier `seed.sql` avec des données de démonstration
- [ ] Base SQLite créée à partir des scripts
- [ ] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**
Entités prévues : `users`, `products`, `product_variants`, `carts`, `cart_items`, `orders` et `order_items`.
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
| 07/12/2026 | … | Vérification de PHP, Composer et pdo_sqlite ; intégration du squelette FlightPHP ; `composer install` ; serveur lancé ; page d'accueil et « Hello Mbala ! » validés ; cahier des charges rédigé | Poste du second membre ; règles Git ; note de recherche ; modèle et base SQLite ; entités | Erreur de syntaxe dans `routes.php` (commentaire non fermé), corrigée |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 | Cœur métier et données : modèle SQLite, migrations, modèles, catalogue, produits, variantes, stocks, panier, commandes et annulations (responsabilités prévues). |
| Membre 2 | Authentification et interface : besoins, maquettes, vues Twig, HTML/CSS/JS, inscription/connexion, middleware de rôles, navigation (responsabilités prévues). |

---

## Bilan du binôme

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Points à reprendre avec l'enseignant :** …
