# MBALA — Application de gestion de boutique de vêtements


## 1. Technologies utilisées

- **PHP 8.4** : langage de programmation.
- **FlightPHP 3** : framework PHP.
- **SQLite** : système de gestion de base de données.
- **PDO** : connexion à la base de données.
- **Twig** : moteur de templates pour les vues.
- **Composer** : gestionnaire de dépendances.
- **HTML, CSS et JavaScript** : interface utilisateur.

## 2. Prérequis

Avant d'installer le projet, vérifier que les outils suivants sont disponibles :

- PHP 8.4 ou supérieur, avec les extensions `PDO` et `pdo_sqlite`.
- Composer.
- Git (facultatif, pour récupérer le projet).

Pour vérifier les installations :

```powershell
php -v
composer --version
php -m
```

Dans la liste des extensions PHP, vérifier la présence de `PDO` et `pdo_sqlite`.

## 3. Installation du projet

### Étape 1 — Récupérer le projet

Cloner le dépôt GitHub :

```powershell
git clone https://github.com/Mendrika13/Mbala.git
```

Entrer dans le dossier :

```powershell
cd Mbala
```

### Étape 2 — Installer les dépendances

Exécuter :

```powershell
composer install
```

Composer télécharge et installe les bibliothèques nécessaires dans le dossier `vendor/`.

### Étape 3 — Configurer l'environnement (facultatif)

Si le fichier `.env.example` est présent, créer le fichier `.env` :

```powershell
Copy-Item .env.example .env
```

Le fichier `.env` permet de configurer notamment l'environnement, l'adresse locale de l'application et le chemin de la base SQLite.

Ne jamais envoyer le fichier `.env` sur GitHub.

## 4. Initialisation de la base de données SQLite

Pour créer la base de données et charger le schéma ainsi que les données de démonstration :

```powershell
php database/init.php
```

La base SQLite est créée à l'emplacement :

```text
database/mbala.sqlite
```

**Attention :** cette commande supprime et recrée la base SQLite si elle existe déjà. Les données précédentes seront donc perdues.

L'application peut également initialiser automatiquement la base lors de son premier démarrage si celle-ci n'existe pas.

## 5. Lancement de l'application

Depuis la racine du projet, exécuter :

```powershell
php -S localhost:8000 -t public
```

Ouvrir ensuite le navigateur à l'adresse :

http://localhost:8000

Pour arrêter le serveur, utiliser `Ctrl + C` dans le terminal.

## 6. Comptes de démonstration

| Rôle | Adresse e-mail | Mot de passe |
|---|---|---|
| Administrateur | admin@mbala.mg | Admin123! |
| Gestionnaire | gestion@mbala.mg | Gestion123! |
| Utilisateur | employe@mbala.mg | Employe123! |

Ces comptes sont créés lors de l'initialisation de la base de données.

## 6.1 Commandes et tableau de bord

La gestion des commandes permet de créer, modifier, annuler, archiver et restaurer une commande. Les administrateurs peuvent aussi supprimer définitivement une commande déjà archivée. Les commandes annulées sont les seules qui peuvent être archivées ; leur historique est conservé sans modifier le stock.

Routes principales :

- `/commandes` : liste des commandes avec recherche, filtres, synthèse et pagination.
- `/commandes/creer` : création d'une commande.
- `/commandes/corbeille` : corbeille des commandes, réservée à l'administrateur.
- `/tableau-de-bord` : indicateurs et graphique quotidien de chiffre d'affaires.

Rôles :

- **Utilisateur** : voit uniquement ses commandes et peut créer ou modifier ses commandes en attente.
- **Gestionnaire** : voit toutes les commandes, peut changer les statuts, annuler et archiver.
- **Administrateur** : dispose des droits du gestionnaire et peut restaurer ou supprimer définitivement depuis la corbeille.

Comptes de démonstration :

| Rôle | Adresse e-mail | Mot de passe |
|---|---|---|
| Administrateur | admin@mbala.mg | Admin123! |
| Gestionnaire | gestion@mbala.mg | Gestion123! |
| Utilisateur | employe@mbala.mg | Employe123! |

Pour recréer entièrement la base SQLite avec les données de démonstration :

```powershell
php database/init.php
```

La date et l'heure des commandes sont enregistrées en UTC dans SQLite. La découpe par jour utilise cette heure UTC ; elle peut donc être décalée de trois heures par rapport à l'heure locale de Madagascar.

## 7. Exécution des tests

Pour exécuter les tests automatisés avec PHPUnit :

```powershell
composer test
```

Pour vérifier également l'analyse statique :

```powershell
composer analyse
```

## 8. Réinitialisation du mot de passe en développement

La demande est limitée à 3 fois par adresse et 10 fois par adresse IP sur une période de 15 minutes. La réponse affichée reste identique, que l'adresse existe ou non.

Pour cette version de démonstration, le lien de réinitialisation est écrit dans `app/log/password-reset-links.log`, un fichier ignoré par Git et situé hors du dossier public. En local, ouvrir le lien en ajoutant l'adresse de l'application, par exemple `http://localhost:8000`, avant le chemin enregistré. Ce mécanisme est réservé au développement ; le remplacer par un service d'envoi d'e-mail avant tout déploiement.

Les jetons sont conservés sous forme d'empreinte en base, expirent après une heure et ne peuvent être utilisés qu'une fois.

Sur une base existante, appliquer la migration en attente avec `php vendor/bin/runway migrate`. Ne pas relancer `php database/init.php` pour mettre à jour une base à conserver : cette commande la supprime et la recrée.

## 9. Structure principale du projet

```text
Mbala/
│
├── app/
│   ├── Controller/    # Contrôleurs de l'application
│   ├── Middleware/    # Middlewares de sécurité
│   ├── Model/         # Modèles et accès aux données
│   ├── Utils/         # Classes utilitaires
│   ├── config/        # Configuration et routes
│   └── views/         # Templates Twig
│
├── database/
│   ├── init.php       # Initialisation de la base
│   ├── seed.sql       # Données de démonstration
│   └── mbala.sqlite   # Base SQLite générée
│
├── migrations/
│   └── 001_schema.sql # Structure des tables
│
├── public/
│   ├── css/           # Feuilles de style
│   ├── js/            # Scripts JavaScript
│   └── index.php      # Point d'entrée de l'application
│
├── tests/             # Tests automatisés
│
├── vendor/            # Dépendances Composer
├── .env.example       # Exemple de configuration
├── composer.json      # Dépendances et configuration Composer
└── README.md          # Documentation du projet
```

## 9. Remarques

- Le dossier `vendor/` est généré par Composer et n'est pas versionné sur GitHub.
- La base `database/mbala.sqlite` est générée localement.
- Le fichier `.env` contient la configuration locale et ne doit pas être partagé.
- Les comptes de démonstration sont destinés aux essais de l'application.

