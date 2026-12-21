# Database and CLI

`App\Core\Database::getInstance()` opens a PDO connection using `.env`. Configure `DB_CONNECTION=mysql` or `DB_CONNECTION=postgresql` and set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. Run CLI commands from the project root.

## Migrations

Place one migration per schema change in `database/migrations/`. Each migration returns an array with `up` and `down` callbacks that receive the `Database` instance. Include a matching `down` callback when the migration is reversible.

| Command | Effect |
| --- | --- |
| `php migrate.php make create_products_table` | Creates a timestamped template for the configured database |
| `php migrate.php status` | Lists local migrations and shows which have run |
| `php migrate.php migrate` | Applies pending migrations in filename order and records them in the `migrations` table |
| `php migrate.php rollback` | Runs the `down` callbacks for the latest batch in reverse order |
| `php migrate.php rollback 2` | Reverts the latest two batches |

The migration command connects to the database and initializes the history table, including when creating a template. A batch contains the migrations applied during one invocation of `migrate`. A `down` callback that drops a table also deletes its data.

The migration below creates a table on MySQL or PostgreSQL and drops it on rollback.

```php
<?php

use App\Core\Database;

return [
    'description' => 'Create the products table',
    'up' => static function (Database $db): void {
        $primaryKey = getenv('DB_CONNECTION') === 'postgresql'
            ? 'SERIAL PRIMARY KEY'
            : 'INT AUTO_INCREMENT PRIMARY KEY';

        $db->execute("CREATE TABLE products (
            id {$primaryKey},
            name VARCHAR(100) NOT NULL,
            deleted_at TIMESTAMP NULL
        )");
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS products');
    },
];
```

## Seeders

Create `database/seeds/002_products.php` and return a callable that receives the `Database` instance. Use numeric filename prefixes to control order. The current seeder history implementation uses MySQL SQL.

```php
<?php

use App\Core\Database;

return static function (Database $db): void {
    $existing = $db->select('SELECT id FROM products WHERE name = :name', [
        'name' => 'Demo product',
    ]);

    if ($existing === []) {
        $db->insert('INSERT INTO products (name) VALUES (:name)', [
            'name' => 'Demo product',
        ]);
    }
};
```

| Command | Effect |
| --- | --- |
| `php seed.php status` | Shows which seeder files have run |
| `php seed.php seed` | Runs pending seeders in filename order |
| `php seed.php run 002_products` | Runs the named file even if the history already contains it |
| `php seed.php reset` | Clears seeder history without deleting seeded rows |

Run the migrations before the seeders. Make seed data safe to insert more than once when the seed may be rerun with `run` or after `reset`.

## Models, relations and repositories

Run `composer make:model` from the project root.

```bash
composer make:model Product
composer make:model ProductCategory product_categories category_id
```

The first command writes `app/Models/ProductModel.php`, extending `App\Models\Model`. The optional positional arguments set the table and primary key. The defaults use the model name in `snake_case` followed by `s`, and the key `id`. `ProductModel` is also accepted as the model name. The command runs without connecting to the database and exits if the target file exists. The equivalent CLI is `php scripts/make-model.php Product`.

Set `$fillable` to the columns your repository should accept for writing. The model's `fill()` hydrates a record from an array, `toArray()` returns the hydrated fields, and properties such as `$product->id` read those fields. Use `getFillable()` as a repository allowlist when building a write from input. `fill()` itself populates all the supplied fields.

Expose protected `belongsTo()` and `hasMany()` through methods on your model. Both query for rows with `deleted_at IS NULL`, so the related tables need that column.

```php
<?php

namespace App\Models;

class ProductModel extends Model
{
    protected $table = 'products';
    protected $fillable = ['name', 'category_id'];

    /** Return the active category for this product. */
    public function category(): ?ProductCategoryModel
    {
        return $this->belongsTo(ProductCategoryModel::class, 'category_id');
    }
}
```

On `ProductCategoryModel`, the inverse relationship can return `$this->hasMany(ProductModel::class, 'category_id')`. It returns an array of models. `belongsTo()` returns one model or `null`. When declaring these relationships, add the corresponding foreign key to your migrations and use table and column names defined by your application.

Repositories use `Database` for queries and writes. A `findById()` method can fetch a product row and hydrate the model with `fill()`.

```php
use App\Core\Database;
use App\Models\ProductModel;

$rows = Database::getInstance()->select(
    'SELECT * FROM products WHERE id = :id AND deleted_at IS NULL',
    ['id' => $id]
);

return isset($rows[0]) ? (new ProductModel())->fill($rows[0]) : null;
```

Soft deletion is a repository convention. Set `deleted_at` on deletion and filter it on active reads. The example user repository applies this convention to the user CRUD.

## PDO helpers

| Methods | Use |
| --- | --- |
| `select($sql, $params)` | Return rows as associative arrays |
| `insert($sql, $params)` | Insert rows and return PDO's last insert ID |
| `update($sql, $params)`, `delete($sql, $params)` | Return affected row counts |
| `execute($sql, $params)` | Execute SQL, including DDL, and return PDO's success flag |
| `prepare($sql)`, `getConnection()` | Access a prepared statement or the underlying PDO connection |
| `beginTransaction()`, `commit()`, `rollback()`, `inTransaction()` | Group database operations into transactions |
| `testConnection()`, `getConnectionInfo()` | Check connectivity and see connection metadata |
| `showTables()`, `describeTable($table)`, `getDatabaseInfo()` | Inspect tables and server metadata on MySQL |

Bind external values through SQL placeholders. Table names, column names, and SQL expressions come from application code or explicitly allowed values.

## Configuration and legacy adapters

`App\Config\Environment` loads `.env` and exposes `get($key, $default)`, `has($key)` and `set($key, $value)`. The CLI and the normal database connection use this environment configuration.

The repository also contains standalone connection adapters in [`app/config/`](../app/config/). `PostgresConn` uses `PG_HOST`, `PG_PORT`, `PG_DATABASE`, `PG_USERNAME` and `PG_PASSWORD`. The `MyslConn.php` legacy file defines `MySqlConn`, a separate adapter that reads `DB_*`. New framework features use `App\Core\Database`, which is the connection wired to the migration, seeder, and model APIs.
