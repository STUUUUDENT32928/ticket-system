# Ticket System (Symfony)

Système de tickets / helpdesk basé sur Symfony — configuration de développement et comptes de test.

## Prérequis
- PHP >= 8.2
- Composer
- Base de données (MySQL/Postgres/SQLite)
- XAMPP (optionnel pour environnement local sous Windows)

## Installation rapide
1. Ouvrir une console dans c:\xampp\php\ticket-system
2. Installer les dépendances :
   ```bash
   composer install
   ```
3. Copier l'env et configurer DATABASE_URL si nécessaire :
   ```bash
   copy .env .env.local
   ```
4. Créer la base et exécuter les migrations :
   ```bash
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate
   ```
5. Charger les fixtures de test :
   ```bash
   php bin/console doctrine:fixtures:load --no-interaction
   ```
6. Lancer le serveur de développement :
   ```bash
   symfony serve -d
   # ou
   php -S localhost:8000 -t public
   ```

## Comptes de test (fixtures)
- Admin : admin@ticketsystem.local / admin123  
- Techniciens : jean.dupont@ticketsystem.local / tech123  
- Utilisateur exemple : alice.rousseau@ticketsystem.local / user123

(Voir src/DataFixtures/AppFixtures.php pour les détails)

## Structure utile
- Controllers : src/Controller/  
- Entities : src/Entity/  
- Formulaires : src/Form/  
- Fixtures : src/DataFixtures/AppFixtures.php  
- Frontend : public/js/  
- Config services : config/services.yaml  
- Variables d'environnement : .env / .env.local

## Commandes utiles
- Vider le cache : php bin/console cache:clear
- Recharger fixtures : php bin/console doctrine:fixtures:load --no-interaction
- Exécuter tests (si présents) :
  ```bash
  vendor/bin/phpunit
  ```

## Remarques
- Le service IA (simulé) est configuré via la variable d'environnement (OPENAI_API_KEY) si utilisé.
- Adapter les valeurs de .env.local pour la base et l'URL d'application.
- Consulter src/DataFixtures/AppFixtures.php pour exemples et comptes créés.
