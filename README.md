# Simple API - PHP Micro Framework

A lightweight PHP micro-framework for small to medium REST APIs with a **Controller / Service / Repository / Model** architecture.

## Features

-  **Controller / Service / Repository / Model** layered architecture
-  **Routing** system with URL parameters (`{id}` syntax)
-  **Request / Response** objects with built-in helpers
-  **Database** singleton (MySQL & PostgreSQL) with PDO
-  **Migration** system (migrate, rollback, status, make)
-  **Seeder** system for test data
-  **Session-based Auth** with CSRF protection
-  **Native validation and sanitization** for request fields and uploads
-  **Model generator** via `composer make:model`
-  **Structured logging** utility
-  **Soft delete** support
-  **CORS** handling

## Development with Docker (optional)

With Docker and Docker Compose v2 installed, run this from the repository root:

```bash
docker compose up
```

Compose starts PHP 8.3 with Apache and MySQL 8.4. The API installs Composer
dependencies and runs pending migrations before Apache starts. The MySQL
service creates the two tables used by `/menus` when it initializes a fresh
database. No local PHP, Composer, MySQL or `.env` setup is required.

```bash
curl http://localhost:8080/hello-world
curl http://localhost:8080/menus
```

Source edits are picked up on the next request. The API listens on localhost
and MySQL is available only to services on the Compose network. Docker uses
`docker/dev.env` for local development, so your manual setup can use its own
`.env`. To change the published API port, set `SIMPLE_API_PORT` before starting
Compose.

```bash
docker compose exec api php migrate.php status
docker compose exec api php migrate.php migrate
docker compose exec api php seed.php seed
docker compose exec api composer install
docker compose down
```

Seeders are optional. `docker compose down` preserves the named volumes for
database data, Composer dependencies and application logs.

## Requirements

- PHP 8.2+
- Composer
- MySQL 5.7+ with `pdo_mysql`, or PostgreSQL 12+ with `pdo_pgsql`
- `fileinfo` for upload MIME validation
- For Apache, enable `mod_rewrite` and `mod_access_compat`. The PHP development server also works.

## Quick Start

### 1. Clone the repository

```bash
git clone --branch homolog https://github.com/AtanaelMendes/simple_api.git
cd simple_api
```

### 2. Install dependencies

```bash
composer install
```

### 3. Configure environment

```bash
cp .env.example .env
```

On PowerShell, use `Copy-Item .env.example .env`. Set your database credentials in `.env`. The connection requires a nonempty `DB_PASSWORD`.

```env
APP_DEBUG=true

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=simple_api
DB_USERNAME=simple_api
DB_PASSWORD=your-local-password
```

### 4. Create the database

With MySQL, create the database with `utf8mb4`.

```sql
CREATE DATABASE simple_api CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

With PostgreSQL, use `CREATE DATABASE simple_api;` and set `DB_CONNECTION=postgresql` and `DB_PORT=5432` in `.env`. Grant the configured user permission to connect and manage the schema.

### 5. Run migrations

```bash
php migrate.php migrate
```

### 6. (Optional) Run seeders

The current seeder history uses MySQL SQL. Run this after applying migrations to a MySQL development database.

```bash
php seed.php seed
```

### 7. Configure Apache

Point your Apache virtual host to the project folder, or place the project in a subdirectory of the document root. Enable overrides for the included [`.htaccess`](.htaccess), which rewrites requests such as `/simple_api/users/1`.

### PHP development server

Run this from the project root.

```bash
php -S 127.0.0.1:8080 -t . index.php
```

Check routing at `http://127.0.0.1:8080/hello-world`.

### Docker Compose on master

The `master` branch provides an optional Docker Compose setup with PHP, Apache and MySQL. See its [Docker setup and examples](https://github.com/AtanaelMendes/simple_api/blob/master/README.md#development-with-docker-optional).

## Project Structure

```text
simple_api/
├── index.php              # Entry point: CORS, autoloader, route dispatch
├── bootstrap.php          # Loads Composer, parses .env, defines DEBUG
├── app.php                # App class: route registration & dispatch
├── routes.php             # Route definitions
├── composer.json          # Composer dependencies, autoload and scripts
├── composer.lock          # Resolved Composer dependency versions
├── migrate.php            # CLI: migration commands
├── seed.php               # CLI: seeder commands
├── .env.example           # Environment template
├── .htaccess              # Apache rewrite rules
│
├── app/
│   ├── Controllers/       # Request handlers (validation, HTTP concerns)
│   │   ├── Controller.php         # Base controller
│   │   ├── HelloWorldController.php
│   │   └── UserController.php     # Example CRUD
│   │
│   ├── Services/          # Business logic layer
│   │   ├── Service.php
│   │   └── UserService.php
│   │
│   ├── Repository/        # Data access layer (SQL queries)
│   │   ├── Repository.php
│   │   └── UserRepository.php
│   │
│   ├── Models/            # Table mirrors (structure definition)
│   │   ├── Model.php
│   │   └── UserModel.php
│   │
│   ├── Core/              # Framework core
│   │   ├── Auth.php       # Session authentication
│   │   ├── Database.php   # PDO singleton (MySQL/PostgreSQL)
│   │   ├── Migration.php  # Migration engine
│   │   ├── Request.php    # HTTP request wrapper
│   │   ├── Response.php   # HTTP response builder
│   │   ├── Seeder.php     # Seeder engine
│   │   ├── Sanitizer.php
│   │   ├── Validator.php
│   │   ├── RespectValidationMiddleware.php
│   │   ├── FileValidator.php
│   │   ├── FileValidationMiddleware.php
│   │   ├── ValidationException.php
│   │   ├── Jwt.php
│   │   ├── Collabora.php
│   │   ├── OnlyOffice.php
│   │   └── UploadR2.php
│   │
│   ├── config/             # Environment.php and legacy connection adapters
│   ├── Exceptions/         # Database exception types
│   │
│   └── Utils/
│       ├── Logger.php      # File-based logger
│       └── UserSession.php # Legacy session helper
│
├── database/
│   ├── migrations/        # Migration files
│   └── seeds/             # Seeder files
│
├── docs/                  # HTTP, database, validation and integration guides
├── logs/                  # PHP error logs from index.php and bootstrap.php
├── scripts/
│   └── make-model.php      # Composer model generator
└── test/
    ├── helloworld.http    # HTTP request examples
    └── validation.php     # Native validation regression checks
```

## Request Lifecycle

The entry point in `index.php` loads `bootstrap.php` and dispatches the endpoint registered in `routes.php`. The router in `app.php` calls the controller with a `Request` and `Response`. The controller validates input and calls the service, which delegates persistence to the repository. The repository uses model metadata and the PDO-backed `Database` to read or write data. The controller returns the response to the router.

### Layer Responsibilities

| Layer          | Folder             | Responsibility                                                    |
|----------------|--------------------|-----------------------------------------------------------------|
| **Controller** | `app/Controllers/` | HTTP concerns: receive request, validate input, return response  |
| **Service**    | `app/Services/`    | Business logic: rules, transformations, password hashing         |
| **Repository** | `app/Repository/`  | Data access: SQL queries, reads and writes to the database       |
| **Model**      | `app/Models/`      | Table mirror: defines table name, primary key, fillable columns  |

## Example: User CRUD

The template includes a routing check and a complete user CRUD example. The commands use the PHP development server. For Apache, adjust the base URL to match your virtual host or subdirectory.

| Method | Endpoint        | Description       |
|--------|-----------------|-------------------|
| GET    | `/hello-world`  | Check routing     |
| POST   | `/users`        | Create user       |
| GET    | `/users`        | List all users    |
| GET    | `/users/{id}`   | Get user by ID    |
| PUT    | `/users/{id}`   | Update user       |
| DELETE | `/users/{id}`   | Soft delete user  |

### Create a user

```bash
curl -X POST http://127.0.0.1:8080/users \
  -H "Content-Type: application/json" \
  -d '{"user_name": "John Doe", "user_email": "john@example.com", "user_password": "secret123"}'
```

### List users

```bash
curl http://127.0.0.1:8080/users
```

### Get a user

```bash
curl http://127.0.0.1:8080/users/1
```

Use the ID returned on creation if it differs from `1`.

### Update a user

```bash
curl -X PUT http://127.0.0.1:8080/users/1 \
  -H "Content-Type: application/json" \
  -d '{"user_name": "Jane Doe"}'
```

### Delete a user (soft delete)

```bash
curl -X DELETE http://127.0.0.1:8080/users/1
```

The user service hashes passwords and omits the hash from responses. Protect these example routes in your application using the [authentication guide](docs/http.md#session-authentication-and-csrf).

## How to Add a New Resource

### 1. Create a migration

```bash
php migrate.php make create_products_table
```

Edit the generated file in `database/migrations/`. This walkthrough uses a `products` table with `id`, `name` and a nullable `deleted_at`. See the [complete migration example](docs/database.md#migrations).

### 2. Run the migration

```bash
php migrate.php migrate
```

### 3. Create a Model

Generate `app/Models/ProductModel.php` with Composer.

```bash
composer make:model Product
```

The generated class extends `App\Models\Model` and uses `products` as the table and `id` as the primary key. Set the writable fields to match your migration.

```php
<?php

namespace App\Models;

class ProductModel extends Model
{
    protected $table = 'products';
    protected $primaryKey = 'id';
    protected $fillable = ['name'];
}
```

To specify a different table and primary key when generating a model, pass both as arguments. See [models, relations and repositories](docs/database.md#models-relations-and-repositories).

### 4. Create a Repository

Create `app/Repository/ProductRepository.php` to query active products.

```php
<?php

namespace App\Repository;

use App\Core\Database;
use App\Models\ProductModel;

class ProductRepository
{
    private Database $db;
    private ProductModel $model;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->model = new ProductModel();
    }

    public function findAll(): array
    {
        $table = $this->model->getTable();
        return $this->db->select("SELECT * FROM {$table} WHERE deleted_at IS NULL");
    }

    public function findById(string $id): ?array
    {
        $table = $this->model->getTable();
        $pk = $this->model->getPrimaryKey();
        $result = $this->db->select(
            "SELECT * FROM {$table} WHERE {$pk} = :id AND deleted_at IS NULL LIMIT 1",
            ['id' => $id]
        );
        return $result[0] ?? null;
    }

    // ... add create, update, softDelete methods
}
```

### 5. Create a Service

Create `app/Services/ProductService.php` to keep business rules outside the controller.

```php
<?php

namespace App\Services;

use App\Repository\ProductRepository;

class ProductService extends Service
{
    private ProductRepository $repository;

    public function __construct()
    {
        $this->repository = new ProductRepository();
    }

    public function getAll(): array
    {
        return $this->repository->findAll();
    }

    public function getById(string $id): ?array
    {
        return $this->repository->findById($id);
    }

    // ... add create (with validations), update, delete methods
}
```

### 6. Create a Controller

Create `app/Controllers/ProductController.php` to handle requests and return responses.

```php
<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ProductService;

class ProductController extends Controller
{
    private ProductService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new ProductService();
    }

    public function index(Request $request, Response $response): Response
    {
        $products = $this->service->getAll();
        return $response->success($products, 'Products retrieved');
    }

    public function show(Request $request, Response $response): Response
    {
        $product = $this->service->getById($request->getRouteParam('id'));

        if ($product === null) {
            return $response->notFound('Product not found');
        }

        return $response->success($product, 'Product retrieved');
    }
}
```

### 7. Register routes

Import the controller and register its implemented actions in `routes.php`.

```php
use App\Controllers\ProductController;

/** @see ProductController::index() */
$app->get('products', [ProductController::class, 'index']);

/** @see ProductController::show() */
$app->get('products/{id}', [ProductController::class, 'show']);
```

The router also resolves short class names under `App\Controllers\`. To add write operations, implement `store()`, `update()` and `destroy()` and register them with `post()`, `put()` and `delete()`. See the [user routes](routes.php) and [user controller](app/Controllers/UserController.php) for working examples.

## Response Helpers

Controller actions can receive `Request` and `Response` objects. Return a response using the helper that matches the result.

```php
return $response->success($data, "Message");          // 200
return $response->created($data, "Created");           // 201
return $response->error("Message", 400);               // 400
return $response->validationError($errors);            // 422
return $response->notFound("Not found");               // 404
return $response->unauthorized("Unauthorized");        // 401
return $response->forbidden("Forbidden");              // 403
return $response->noContent();                         // 204
```

## Database Methods

```php
use App\Core\Database;

$db = Database::getInstance();

$db->select("SELECT * FROM users WHERE id = :id", ['id' => 1]);   // returns array of rows
$db->insert("INSERT INTO users (...) VALUES (...)", $params);      // returns last insert ID
$db->update("UPDATE users SET ... WHERE ...", $params);            // returns affected rows
$db->delete("DELETE FROM users WHERE ...", $params);               // returns affected rows
$db->execute("CREATE TABLE ...");                                  // DDL statements
```

Bind external values with SQL placeholders. The [PDO reference](docs/database.md#pdo-helpers) also covers transactions and connection methods.

## Validation

The native `Request` field helpers return a chainable validator. Use `required()` to require and return a value, or `->value` to read an optional field. Use `invalidType()` to reject a supplied value of the wrong type.

```php
use App\Core\ValidationException;

try {
    $email = $request->getEmailVal('user_email')
        ->invalidType('Enter a valid email address.')
        ->strMaxLength(150)
        ->required('Enter an email address.');
} catch (ValidationException $exception) {
    return $response->validationError([
        $exception->getField() => $exception->getMessage(),
    ]);
}
```

Use `getRawStringVal()` for passwords and other values whose bytes must be preserved. See [validation and sanitization](docs/validation.md) for the available rules, standalone sanitizer and upload middleware.

## Logger

The entry point and bootstrap write PHP errors to the root `logs/` directory. The application logger `App\Utils\Logger` offers three levels and uses date-stamped filenames. It currently targets `app/logs/` and has a file-initialization issue on fresh installs. See [logging behavior](docs/http.md#logging).

### Signature

```php
Logger::error($message, $context, $filePrefix);
Logger::warning($message, $context, $filePrefix);
Logger::info($message, $context, $filePrefix);
```

| Parameter     | Type            | Description                                                                 |
|---------------|-----------------|-----------------------------------------------------------------------------|
| `$message`    | String or array | The log message. Arrays are converted to JSON.                              |
| `$context`    | `string`        | Context info — typically file name and line number.                          |
| `$filePrefix` | `string`        | Defaults to `"logErrors"`. Filenames follow `{prefix}{dd-mm-YYYY}.log`.       |

### Log File Format

Application log entries include a level, timestamp, context and message.

```
ERROR [2026-03-05 14:30:00] UserController.php linha-> 34 Connection refused

WARNING [2026-03-05 14:30:01] UserController.php linha-> 35 Slow query detected

INFO [2026-03-05 14:30:02] UserController.php linha-> 36 User created successfully
```

### Usage in Controllers

```php
use App\Utils\Logger;

try {
    // ... your logic
} catch (\Exception $e) {
    // Log error with file name, line number, and a file prefix for grouping
    Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
    return $response->error('Something went wrong');
}
```

### Log Levels

```php
// ERROR — Exceptions, critical failures
Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");

// WARNING — Non-critical issues, degraded performance
Logger::warning("Slow query: 3.2s", basename(__FILE__)." linha-> ".__LINE__, "UserController_");

// INFO — General events, auditing
Logger::info("User #5 updated profile", basename(__FILE__)." linha-> ".__LINE__, "UserController_");
```

### Logging Arrays

Arrays are serialized as pretty-printed JSON.

```php
Logger::info(['action' => 'login', 'user_id' => 5], basename(__FILE__)." linha-> ".__LINE__, "AuthController_");
// The message contains the action and user ID in JSON.
```

### Grouping Logs by File Prefix

Use the third parameter to group logs by controller or feature.

```php
// UserController_05-03-2026.log
Logger::error($msg, $ctx, "UserController_");

// AuthController_05-03-2026.log
Logger::error($msg, $ctx, "AuthController_");

// logErrors05-03-2026.log (default)
Logger::error($msg, $ctx);
```

## CLI Commands

### Migrations

```bash
php migrate.php migrate          # Run pending migrations
php migrate.php rollback         # Roll back the latest batch
php migrate.php rollback 3       # Roll back the latest three batches
php migrate.php status           # Show migration status
php migrate.php make <name>      # Create new migration file
```

### Seeders

```bash
php seed.php seed                # Run all pending seeders
php seed.php run <name>          # Run a specific seeder
php seed.php status              # Show seeder status
php seed.php reset               # Clear seeder history without deleting seeded rows
```

### Composer model generator

```bash
composer make:model Product
composer make:model ProductCategory product_categories category_id
```

Run these commands from the project root. See the [database and CLI guide](docs/database.md) for migration callbacks, seeder examples and model configuration.

## Authentication

Session-based authentication uses a four-hour inactivity timeout.

```php
use App\Core\Auth;

Auth::login($user);   // Store user in session
Auth::check();         // Returns bool
Auth::user();          // Returns current user or null
Auth::logout();        // End session
```

Call `Auth::check()` before reading the user on a protected action. Issue a CSRF token with `Auth::getCsrfToken()` and validate it on state-changing requests with `Auth::validateCsrfToken($token)`. See [session authentication and CSRF](docs/http.md#session-authentication-and-csrf).

## Guides and tests

| Guide | Topics |
| --- | --- |
| [HTTP and application structure](docs/http.md) | Routes, requests, responses, authentication, CORS and logging |
| [Validation and sanitization](docs/validation.md) | Native middleware, field normalization, dates, CPF and uploads |
| [Database and CLI](docs/database.md) | Migrations, seeders, repositories, model relationships and Composer scripts |
| [Integration helpers](docs/integrations.md) | JWT and the current scope of the document editing and object storage helpers |

Run `php test/validation.php` for the database-independent validation checks. The [HTTP examples](test/helloworld.http) run against your local API.

## License

[MIT](LICENSE)
