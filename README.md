# Simple API

Simple API is a PHP microframework for REST APIs. It includes a router, HTTP request and response helpers, native validation and sanitization, a lightweight model layer, and database migration and seeding commands.

## Quick start

Use PHP 8.0 or newer, Composer, and a MySQL or PostgreSQL database with its matching PDO driver (`pdo_mysql` or `pdo_pgsql`). Enable `fileinfo` if your application validates uploaded files by MIME type.

```bash
git clone --branch homolog https://github.com/AtanaelMendes/simple_api.git
cd simple_api
composer install
cp .env.example .env
```

On PowerShell, use `Copy-Item .env.example .env`. Create a database and configure `.env` with a database user that can connect and manage its schema. The connection expects a nonempty `DB_PASSWORD`.

```dotenv
APP_DEBUG=true
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=simple_api
DB_USERNAME=simple_api
DB_PASSWORD=your-local-password
```

For PostgreSQL, use `DB_CONNECTION=postgresql`, set `DB_PORT=5432`, and supply your PostgreSQL credentials.

```bash
php migrate.php migrate
php -S 127.0.0.1:8080 -t . index.php
```

In another terminal, run `curl http://127.0.0.1:8080/hello-world`. To use Apache for local development, enable `mod_rewrite` and `mod_access_compat` and allow the overrides used by the repository’s `.htaccess`.

The `master` branch also provides an optional Docker Compose environment. See the [Docker setup on master](https://github.com/AtanaelMendes/simple_api/blob/master/README.md#development-with-docker-optional).

## Example API

| Method | Route | Action |
| --- | --- | --- |
| `GET` | `/hello-world` | Check that routing works |
| `GET` | `/users` | List active users |
| `GET` | `/users/{id}` | Show an active user |
| `POST` | `/users` | Create a user |
| `PUT` | `/users/{id}` | Update supplied user fields |
| `DELETE` | `/users/{id}` | Soft-delete a user |

```bash
curl http://127.0.0.1:8080/users \
  -H 'Content-Type: application/json' \
  -d '{"user_name":"Alex Duarte","user_email":"alex@example.com","user_password":"example-password"}'
```

The user service hashes passwords and omits the stored hash from responses. The example routes are public. See the HTTP guide to require authentication on routes in your application.

## Guides

| Guide | Includes |
| --- | --- |
| [HTTP and application structure](docs/http.md) | Route registration, controllers, requests, responses, CORS, session authentication, and logging |
| [Validation and sanitization](docs/validation.md) | Native validation middleware, field normalization, dates, CPF, and file uploads |
| [Database and CLI](docs/database.md) | Migrations, seeders, repositories, the model layer, and Composer commands |
| [Integration helpers](docs/integrations.md) | JWT helper and the current state of the document editing and object storage adapters |

Run `php test/validation.php` for validation and sanitization checks without a database. The [HTTP request examples](test/helloworld.http) target your local API. Set their `@host` variable to the URL you are using.

## License

[MIT](LICENSE)
