<?php

declare(strict_types=1);

use App\Controllers\UserController;
use App\Core\FileValidationMiddleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Sanitizer;
use App\Core\ValidationException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    }
});

/** Verify a result using strict comparison, even when PHP assertions are disabled. */
function expectSame(mixed $expected, mixed $actual, string $case): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($case . ' failed. Received ' . var_export($actual, true));
    }
}

/** Verify that a failing rule identifies the field and keeps the custom message. */
function expectValidationError(callable $rule, string $field, string $message): void
{
    try {
        $rule();
    } catch (ValidationException $error) {
        expectSame([$field, $message], [$error->getField(), $error->getMessage()], 'Validation error details');
        return;
    }

    throw new RuntimeException('Expected a validation error for ' . $field);
}

$_GET = ['page' => '2'];
$_POST = [
    'count' => '0',
    'active' => 'false',
    'amount' => '1.234,56',
    'name' => '  Érica   Lima  ',
    'email' => 'not-an-email',
    'date' => '29/02/2024',
    'invalid_date' => '29/02/2023',
    'password' => '  minha & senha  ',
    'ids' => ['1', '-02', 0],
    'invalid_ids' => [1, 'two'],
];
$_REQUEST = [];
$_FILES = ['broken' => ['error' => UPLOAD_ERR_PARTIAL]];
$request = new Request();

expectSame(2, $request->getAttributeInt('page'), 'Legacy query parameter reader');
expectSame(0, $request->getIntVal('count')->minVal(0)->required(), 'Required zero');
expectSame(false, $request->getBooleanVal('active')->required(), 'Required false');
expectSame(1234.56, $request->getFloatVal('amount')->required(), 'Brazilian decimal');
expectSame('Érica Lima', $request->getStringVal('name')->strMaxLength(10)->required(), 'UTF-8 length');
expectSame($_POST['password'], $request->getRawStringVal('password')->required(), 'Exact password bytes');
expectSame('2024-02-29', $request->getDataVal('date')->maxDate('29/02/2024')->required(), 'Inclusive date bound');
expectSame(null, $request->getStringVal('missing')->value, 'Missing optional field');
expectSame(null, $request->getStringVal('missing')->requiredIfEmpty(['count'])->value, 'Zero satisfies a conditional requirement');
expectSame([1, -2, 0], $request->getIntArrayVal('ids')->required(), 'Integer list normalization');
expectValidationError(fn () => $request->getStringVal('missing')->required('Required field'), 'missing', 'Required field');
expectValidationError(fn () => $request->getStringVal('missing')->requiredIfNotEmpty(['active'], 'Dependent field required'), 'missing', 'Dependent field required');
expectValidationError(fn () => $request->getEmail('email', 'fallback@example.test')->invalidType('Invalid email'), 'email', 'Invalid email');
expectValidationError(fn () => $request->getDate('invalid_date')->invalidType('Invalid date'), 'invalid_date', 'Invalid date');
expectValidationError(fn () => $request->getIntVal('count')->minVal(1, 'Positive count required'), 'count', 'Positive count required');
expectValidationError(fn () => $request->getIntArrayVal('invalid_ids')->invalidType('Invalid integer list'), 'invalid_ids', 'Invalid integer list');

expectSame(
    ['flags' => [false, 0, null], 'name' => 'Ana & Rui'],
    Sanitizer::sanitize([' flags ' => [' false ', '0', 'undefined'], 'name' => ' Ana & Rui ']),
    'Recursive sanitizer'
);

expectSame(null, $request->getFileVal('missing')->value, 'Missing optional upload');
expectValidationError(fn () => $request->getFileVal('broken')->invalidType('Upload failed'), 'broken', 'Upload failed');

$temporaryFile = tempnam(sys_get_temp_dir(), 'simple-api-');
if ($temporaryFile === false) {
    throw new RuntimeException('Could not create the temporary upload fixture');
}

try {
    $content = "A plain text fixture.\n";
    file_put_contents($temporaryFile, $content);
    $metadata = [
        'name' => 'note.txt',
        'type' => 'application/octet-stream',
        'tmp_name' => $temporaryFile,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($content),
    ];
    $upload = new FileValidationMiddleware('attachment', $metadata, true);
    expectSame($metadata, $upload->mimeType(['text/plain'])->extension(['txt'])->required(), 'Upload validation uses detected MIME');
} finally {
    unlink($temporaryFile);
}

// Invalid requests are rejected before the controller needs a database connection.
$controller = (new ReflectionClass(UserController::class))->newInstanceWithoutConstructor();
$_POST = ['user_name' => 'Ana', 'user_email' => 'invalid', 'user_password' => '123456'];
$response = $controller->store(new Request(), new Response());
$body = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
expectSame(422, $response->getStatusCode(), 'User creation returns validation status');
expectSame(false, $body['success'], 'User creation returns the error envelope');
expectSame(true, isset($body['errors']['user_email']), 'User creation identifies the invalid field');

echo "Native validation regression checks passed.\n";
