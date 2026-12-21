# HTTP and application structure

`index.php` handles CORS and sends the request to the router in `app.php`. `bootstrap.php` loads Composer and environment variables, and `routes.php` maps HTTP methods and paths to controller methods.

| Layer | Path | Responsibility |
| --- | --- | --- |
| Controller | `app/Controllers/` | Read request fields, validate them, call a service, and return an HTTP response |
| Service | `app/Services/` | Apply business rules, such as checking duplicate users and hashing passwords |
| Repository | `app/Repository/` | Query or update data through the PDO-backed `Database` class |
| Model | `app/Models/` | Define table metadata and hydrate records and their relationships |

## Routes and controllers

Import the controller in `routes.php` and register the path without a leading slash. Static paths are checked before paths containing `{parameters}`. The router supports `get()`, `post()`, `put()`, `delete()` and `options()`. The HTTP entry point responds to `OPTIONS` preflight requests before route dispatch.

```php
use App\Controllers\ProductController;

/** @see ProductController::show() */
$app->get('products/{id}', [ProductController::class, 'show']);
```

```php
<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

class ProductController extends Controller
{
    /** Return the identifier captured in the route. */
    public function show(Request $request, Response $response): Response
    {
        return $response->success(['id' => $request->getRouteParam('id')]);
    }
}
```

The router sends the returned `Response`. A legacy controller method without arguments can return an array, which the router serializes to JSON. For requests through Apache rewrite, `/products/42` reaches the same controller as `/index.php?route=products/42`.

## Add a resource

1. Create the table with a migration and generate its model with `composer make:model Product`. Set the model's writable fields in `$fillable`.
2. Write a repository for persistence and a service for business rules, following the example user classes.
3. In the controller, read and validate the request, call the service, and return a `Response`.
4. Register the controller methods in `routes.php` and exercise the URLs with an HTTP client.

See the database guide for the [migration, repository, and model examples](database.md).

## Request sources

| Source | Helpers |
| --- | --- |
| Path parameters such as `{id}` | `getRouteParam()`, `getRouteParams()`, `hasRouteParam()` |
| Query string | `getAttribute()`, `getAttributes()`, `hasAttribute()` |
| JSON object or PHP-parsed form fields | `getParam()`, `getParams()`, `hasParam()` |
| Input filtering | `all()`, `only()`, `except()`, `validateRequired()` |
| Headers and request metadata | `getHeader()`, `getHeaders()`, `getMethod()`, `getUri()`, `getClientIp()`, `getUserAgent()`, `isAjax()`, `isJson()` |
| Raw body | `getRawInput()` |
| Validation | See [Validation and sanitization](validation.md) |

Use `getRouteParam()` for resource identifiers. `hasParam()` checks for a non-null body value. Use `array_key_exists($field, $request->getParams())` when you need to distinguish an explicit `null` from an omitted field. Send JSON with `Content-Type: application/json` and files with `multipart/form-data`.

## Response helpers

| Helper | Status | Body |
| --- | --- | --- |
| `success($data, $message)` | `200` | `success`, `message`, `data`, `timestamp` |
| `created($data, $message)` | `201` | Same structure as `success()` |
| `noContent()` | `204` | Empty |
| `error($message, $status, $errors)` | Defaults to `400` | `success`, `message`, `timestamp`, optional `errors` |
| `unauthorized()` / `forbidden()` | `401` / `403` | Error structure |
| `notFound()` | `404` | Error structure |
| `validationError($errors, $message)` | `422` | Error structure, with `errors` |
| `serverError()` | `500` | Error structure |

Use `json()`, `html()`, `text()` or `setContent()` to build a response with a custom body. `setHeader()` and `setHeaders()` add headers before the response is sent.

## CORS

The development origin allowlist lives in `index.php`. Add the exact origin of your front end, including its scheme and port. The entry point handles the preflight request. `Response::cors()` can also add CORS headers to a response.

## Session authentication and CSRF

`App\Core\Auth` provides `login($user)`, `check()`, `user()` and `logout()`. Call `login()` after your application's credential check. `check()` refreshes a session for up to four hours of inactivity. Call it on protected actions before reading `user()`.

```php
use App\Core\Auth;

if (!Auth::check()) {
    return $response->unauthorized();
}

if (!Auth::validateCsrfToken($request->getHeader('X-CSRF-Token'))) {
    return $response->forbidden('Invalid CSRF token');
}
```

Provide `Auth::getCsrfToken()` to your authenticated client and send it back on state-changing requests. For a cross-origin client that sends `X-CSRF-Token`, add it to the allowed headers in `index.php`. The framework's native validation middleware is called from your controller. The router registers controller handlers directly, so session and permission checks belong in your application, for example in a shared controller method.

The legacy [`UserSession`](../app/Utils/UserSession.php) class stores values in a PHP object for the current request. Use `Auth` for login state shared between requests.

## Logging

The front controller and bootstrap send PHP errors to the root `logs/` directory. `App\Utils\Logger` provides daily, application-level logging. Its current implementation points to `app/logs/` and has a file-initialization issue on fresh installs. The usage below shows its API.

```php
use App\Utils\Logger;

Logger::info(['event' => 'product_created', 'id' => 42], __METHOD__, 'Products_');
Logger::warning('Catalog refresh failed', __METHOD__, 'Products_');
Logger::error('Unable to save the product', __METHOD__, 'Products_');
```

The parameters are the message (a string or array), context string, and optional filename prefix. The example uses the filename `Products_<dd-mm-yyyy>.log`. The default prefix is `logErrors`.
