# Integration helpers

## JWT for client session state

`App\Core\Jwt` exposes `generate(array $payload): string` and `verify(string $token): ?array`. The helper is separate from the example API routes, which use the framework's PHP session helpers when an application adds authentication.

Set `JWT_SECRET` to a strong, application-specific secret before using this helper. Include an `exp` Unix timestamp to give the token a lifetime. Keep sensitive values out of the payload because token contents are readable by the holder.

```php
use App\Core\Jwt;

$token = Jwt::generate([
    'sub' => (string) $userId,
    'exp' => time() + 900,
]);

$claims = Jwt::verify($token);
```

`verify()` returns the payload array, or `null` when verification fails or the supplied expiration has elapsed.

## Document editing and object storage

The source includes integration helpers that host applications can adapt. The router has no editor, webhook, or storage endpoints for these helpers.

| Helper | Current scope |
| --- | --- |
| [`OnlyOffice`](../app/Core/OnlyOffice.php) | Generates a document key, signs editor configuration, and verifies callback tokens using `ONLYOFFICE_SECRET`. An application supplies the editor configuration, the callback route, and the explicitly configured secret. |
| [`CollaboraHelper`](../app/Core/Collabora.php) | Encodes file IDs and provides session IDs and access tokens. This source expects an application configuration provider and WOPI endpoints. |
| [`UploadR2Helper`](../app/Core/UploadR2.php) | Implements object upload, signed URLs and moving objects to a trash prefix. This source expects the AWS SDK, an application configuration provider, its file validation helper, and a file-serving path if you use its proxy URL. |

See [Validation and sanitization](validation.md) to validate request uploads before passing them to an application storage adapter.
