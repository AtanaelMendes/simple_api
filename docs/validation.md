# Native validation and sanitization

Use `App\Core\Request` to read a body field and build a chain of rules. Text, numeric, date and similar chains return the framework's `App\Core\RespectValidationMiddleware`. File chains return `App\Core\FileValidationMiddleware`. The classes ship with Simple API and use PHP's built-in functions.

## Validate a JSON or form field

```php
use App\Core\ValidationException;

try {
    $name = $request->getStringVal('user_name')
        ->invalidType('Enter a name as text.')
        ->strMaxLength(100, 'Use at most 100 characters.')
        ->required('Enter your name.');

    $email = $request->getEmailVal('user_email')
        ->invalidType('Enter a valid email address.')
        ->strMaxLength(150)
        ->required('Enter your email address.');

    $password = $request->getRawStringVal('user_password')
        ->invalidType('Enter a password as text.')
        ->strMinLength(6, 'Use at least 6 characters.')
        ->required('Enter a password.');
} catch (ValidationException $exception) {
    return $response->validationError([
        $exception->getField() => $exception->getMessage(),
    ]);
}
```

`required()` returns the validated value and throws when the field has no value. End an optional chain with `->value`. Chain `invalidType()` to reject a supplied value that fails type conversion. Use `getRawStringVal()` when spaces or other characters must be preserved exactly. The example user service hashes the password before storing it.

On a partial update, use `hasParam()` to apply rules to each supplied non-null field.

```php
if ($request->hasParam('user_email')) {
    $changes['user_email'] = $request->getEmailVal('user_email')
        ->invalidType()
        ->strMaxLength(150)
        ->required();
}
```

A validation exception identifies the field and the failed rule. `Response::validationError()` returns HTTP `422` using the usual error response structure. In the example user API, `POST /users` collects field errors into an object, and `PUT /users/{id}` returns the first invalid field's error message.

## Field helpers and rules

| Request helper | Result |
| --- | --- |
| `getString()` / `getStringVal()` | Normalized text |
| `getRawStringVal()` | Original string |
| `getInt()` / `getIntVal()` | Integer |
| `getFloat()` / `getFloatVal()` | Float, including Brazilian decimal input |
| `getBoolean()` / `getBooleanVal()` | Boolean |
| `getEmail()` / `getEmailVal()` | Validated email address |
| `getDate()` / `getDataVal()` | Date as `YYYY-MM-DD` |
| `getCellPhone()` / `getCellPhoneVal()` | Brazilian mobile number as eleven digits |
| `getIntArrayVal()` / `getArrayIntenger()` | List of integers from an array or a JSON-encoded list |
| `getFile()` / `getFileVal()` | Single upload |

| Rule | Effect |
| --- | --- |
| `invalidType($message)` | Reject a supplied value that cannot be converted to the requested type |
| `required($message)` | Require and return a value |
| `requiredIfEmpty($fields, $message)` | Require this field when all listed fields are empty |
| `requiredIfNotEmpty($fields, $message)` | Require this field when any listed field has a value |
| `strMinLength($min)`, `strMaxLength($max)` | Check string length in Unicode characters |
| `minVal($min)`, `maxVal($max)` | Check inclusive numeric bounds |
| `minDate($min)`, `maxDate($max)`, `betweenDate($from, $to)` | Check inclusive date or date-time bounds |
| `notMenorQue($min)`, `notMaiorQue($max)` | Aliases for `minDate()` and `maxDate()` |
| `equal($expected)` | Compare to the expected value with strict equality |

Rules accept a custom message as the final argument. A required value can be `0` or `false`. Conditional rules inspect other body fields. For example, `$request->getEmailVal('email')->invalidType()->requiredIfEmpty(['phone'])->value` requires an email when the phone field is empty. Date rules accept absolute limits and `today`/`hoje`, `yesterday`/`ontem`, and `tomorrow`/`amanhã` as bounds. The request date helper validates date-time input and uses the calendar date for comparisons. To retain the time, call `$sanitizer->parseDateValue($value)`.

## Standalone sanitizer

Use `App\Core\Sanitizer` outside the HTTP layer for explicit normalization. This example converts the quantity and boolean text to typed values.

```php
use App\Core\Sanitizer;

$input = Sanitizer::sanitize([
    ' quantity ' => '12',
    'enabled' => 'false',
    'notes' => ['  first line  ', ''],
]);
// ['quantity' => 12, 'enabled' => false, 'notes' => ['first line', null]]

$sanitizer = new Sanitizer();
$price = $sanitizer->getFloat('R$ 1.234,56');
$date = $sanitizer->parseDateValue('31/12/2026');
```

| Helper | Behavior |
| --- | --- |
| `sanitize($array)`, `sanitizeValue($value)` | Trim recursively, map empty strings and `null`, `undefined`, `nan` text to `null`, and convert `true`/`false` and representable numeric strings |
| `getString($value)` | Trim and normalize whitespace, drop ASCII control characters, and limit to 5,000 UTF-8 characters |
| `getInt($value)`, `getFloat($value)` | Convert valid values to the requested numeric type |
| `getBoolean($value)` | Convert booleans, `0`/`1`, `true`/`false`, `yes`/`no`, and `on`/`off` |
| `getEmail($value)`, `isEmail($value)` | Read or check an email address |
| `parseDateValue($value)`, `isDate($value)` | Read or check a calendar date in `DD/MM/YYYY`, `YYYY-MM-DD` or `DD-MM-YYYY`, with optional time. ISO date-time inputs can include an offset. |
| `isNumeric()`, `isBoolean()`, `isArray()`, `isNull()` | Inspect a value |
| `isCpf()`, `getCpfFormatado()`, `getCpfSemFormatacao()` | Check a CPF or normalize it with or without punctuation |
| `sanitizeFileName($name)` | Normalize a client filename for metadata or display |

Bulk normalization converts numeric strings such as `"0012"` to numbers. Keep original strings for passwords, codes and identifiers that include leading zeros. Escape user content for the context where you render it and bind data values in SQL queries.

## File validation

Send files as `multipart/form-data` and use `getFileVal()` to validate a single uploaded file.

```php
try {
    $attachment = $request->getFileVal('attachment')
        ->invalidType('The upload failed.')
        ->maxFileSize('10mb')
        ->mimeType(['application/pdf'])
        ->extension(['pdf'])
        ->required('Attach a PDF.');
} catch (\App\Core\ValidationException $exception) {
    return $response->validationError([
        $exception->getField() => $exception->getMessage(),
    ]);
}
```

| File rule | Effect |
| --- | --- |
| `invalidType()` | Check PHP's upload status and single-file metadata |
| `maxSize($bytes)` | Limit file size in bytes |
| `maxSize([$width, $height])` | Limit image dimensions in pixels |
| `maxFileSize('10mb')` | Limit file size using bytes, `kb`, `mb`, or `gb` |
| `mimeType([...])` | Detect the content MIME type and check it against the allowlist |
| `extension([...])` | Check the filename extension without regard to case |
| `required()` | Require and return the file's PHP upload data |

Use `->value` for an optional single upload. Apply MIME checks with `fileinfo` enabled. Configure PHP's `upload_max_filesize` and `post_max_size` for the intended request limits.

For a multi-file input named `attachments[]`, call `$request->getFiles('attachments', 10, ['application/pdf'])`. It returns the accepted files with `name`, `tmp`, `size`, `type`, `error` and `ext`. `getFiles()` with no field groups the accepted uploads by field in parallel `$_FILES`-style lists. The list helpers omit files that fail the filter. The file validation chain reports failures to the controller for a single upload.

`getSingleFile($field, ...)` and `getAllFiles(...)` also expose the two list formats directly on `Request` and `Sanitizer`.
