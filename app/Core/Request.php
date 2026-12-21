<?php

namespace App\Core;

/** HTTP input and field-level access to the native validation middleware. */
class Request
{
    private Sanitizer $sanitizer;
    private $attributes; // GET parameters
    private $params;     // POST parameters
    private $routeParams; // Route parameters (from URL patterns)
    private $headers;    // Request headers
    private $method;     // HTTP method
    private $uri;        // Request URI

    public function __construct()
    {
        $this->sanitizer = new Sanitizer();
        $this->attributes = $_GET;
        $this->params = $this->parsePostData();
        $this->routeParams = [];
        $this->headers = $this->parseHeaders();
        $this->method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $this->uri = $_SERVER['REQUEST_URI'] ?? '/';
    }

    /**
     * Parse POST data (supports JSON and form data)
     * 
     * Enhanced with comprehensive detection and debugging
     */
    private function parsePostData()
    {
        // Check for JSON data already parsed in global scope (index.php)
        if (isset($_REQUEST['_raw_json']) && is_array($_POST) && !empty($_POST)) {
            return $_POST;
        }

        // Check content type in all possible places
        $contentType = $this->getContentType();

        // First try: Standard php://input parsing
        // We do this for all POST/PUT/PATCH requests regardless of content type
        if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['POST', 'PUT', 'PATCH'])) {
            $input = file_get_contents('php://input');

            if (!empty($input)) {
                $decoded = json_decode($input, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return $decoded;
                } else {
                    $firstChar = trim($input)[0] ?? '';
                    if ($firstChar == '{' || $firstChar == '[') {
                        error_log("Request::parsePostData - WARNING: Input looks like JSON but failed to parse");
                    }
                }
            } else {
                error_log("Request::parsePostData - Empty request body");
            }
        }

        // Second try: If Content-Type is JSON but $_POST is empty,
        // check if raw data was stored in a global variable
        if (strpos($contentType, 'application/json') !== false && empty($_POST) && isset($_REQUEST['_raw_json'])) {
            $raw = $_REQUEST['_raw_json'];
            $decoded = json_decode($raw, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }

    /**
     * Get content type from all possible sources
     */
    private function getContentType()
    {
        // Check standard location
        if (isset($_SERVER['CONTENT_TYPE'])) {
            return $_SERVER['CONTENT_TYPE'];
        }

        // Check alternate location
        if (isset($_SERVER['HTTP_CONTENT_TYPE'])) {
            return $_SERVER['HTTP_CONTENT_TYPE'];
        }

        // Check all headers
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (isset($headers['Content-Type'])) {
                return $headers['Content-Type'];
            }
            if (isset($headers['content-type'])) {
                return $headers['content-type'];
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'CONTENT_TYPE') !== false) {
                return $value;
            }
            if (strpos($key, 'HTTP_CONTENT_TYPE') !== false) {
                return $value;
            }
        }

        return '';
    }

    /**
     * Parse request headers
     */
    private function parseHeaders()
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $header = str_replace('HTTP_', '', $key);
                $header = str_replace('_', '-', $header);
                $header = strtolower($header);
                $headers[$header] = $value;
            }
        }
        $contentType = $this->getContentType();
        if ($contentType !== '') {
            $headers['content-type'] = $contentType;
        }

        return $headers;
    }

    /**
     * Get all GET parameters
     */
    public function getAttributes()
    {
        return $this->attributes;
    }

    /**
     * Get all POST parameters
     */
    public function getParams()
    {
        return $this->params;
    }

    /**
     * Get specific GET parameter
     */
    public function getAttribute($key, $default = null)
    {
        $value = $this->attributes[$key] ?? $default;
        return $this->sanitize($value);
    }

    /**
     * Get specific POST parameter
     */
    public function getParam($key, $default = null)
    {
        $value = $this->params[$key] ?? $default;
        return $this->sanitize($value);
    }

    /**
     * Get GET parameter as integer
     */
    public function getAttributeInt($key, $default = null)
    {
        $value = $this->attributes[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int)$value : $default;
    }

    /**
     * Get POST parameter as integer
     */
    public function getParamInt($key, $default = null)
    {
        $value = $this->params[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int)$value : $default;
    }

    /**
     * Get GET parameter as float
     */
    public function getAttributeFloat($key, $default = null)
    {
        $value = $this->attributes[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_FLOAT) !== false ? (float)$value : $default;
    }

    /**
     * Get POST parameter as float
     */
    public function getParamFloat($key, $default = null)
    {
        $value = $this->params[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_FLOAT) !== false ? (float)$value : $default;
    }

    /**
     * Get GET parameter as boolean
     */
    public function getAttributeBool($key, $default = null)
    {
        $value = $this->attributes[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * Get POST parameter as boolean
     */
    public function getParamBool($key, $default = null)
    {
        $value = $this->params[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * Get GET parameter as email
     */
    public function getAttributeEmail($key, $default = null)
    {
        $value = $this->attributes[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : $default;
    }

    /**
     * Get POST parameter as email
     */
    public function getParamEmail($key, $default = null)
    {
        $value = $this->params[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : $default;
    }

    /**
     * Sanitize input value
     */
    public function sanitize($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'sanitize'], $value);
        }

        if (is_string($value)) {
            // Remove tags HTML/PHP
            $value = strip_tags($value);
            // Remove caracteres especiais
            $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            // Trim whitespace
            $value = trim($value);
        }

        return $value;
    }

    /**
     * Apply legacy string escaping.
     *
     * @deprecated Use prepared statements with bound parameters for database writes.
     */
    public function sanitizeForDb($value)
    {
        $value = $this->sanitize($value);

        if (is_string($value)) {
            $value = addslashes($value);
        }

        return $value;
    }

    /**
     * Check if parameter exists in GET
     */
    public function hasAttribute($key)
    {
        return isset($this->attributes[$key]);
    }

    /**
     * Check if parameter exists in POST
     */
    public function hasParam($key)
    {
        return isset($this->params[$key]);
    }

    /**
     * Get HTTP method
     */
    public function getMethod()
    {
        return $this->method;
    }

    /**
     * Get request URI
     */
    public function getUri()
    {
        return $this->uri;
    }

    /**
     * Get request headers
     */
    public function getHeaders()
    {
        return $this->headers;
    }

    /**
     * Get specific header
     */
    public function getHeader($key, $default = null)
    {
        $key = strtolower($key);
        return $this->headers[$key] ?? $default;
    }

    /**
     * Check if request is AJAX
     */
    public function isAjax()
    {
        return $this->getHeader('x-requested-with') === 'XMLHttpRequest';
    }

    /**
     * Check if request is JSON
     */
    public function isJson()
    {
        $contentType = $this->getHeader('content-type', '');
        return strpos($contentType, 'application/json') !== false;
    }

    /**
     * Get client IP address
     */
    public function getClientIp()
    {
        $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];

        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                // Se houver múltiplos IPs, pegar o primeiro
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                return $ip;
            }
        }

        return '0.0.0.0';
    }

    /**
     * Get user agent
     */
    public function getUserAgent()
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }

    /**
     * Validate required parameters
     */
    public function validateRequired($params, $source = 'params')
    {
        $missing = [];
        $data = $source === 'params' ? $this->params : $this->attributes;

        foreach ($params as $param) {
            if (!isset($data[$param]) || empty($data[$param])) {
                $missing[] = $param;
            }
        }

        return empty($missing) ? true : $missing;
    }

    /**
     * Get raw input (useful for JSON)
     */
    public function getRawInput()
    {
        return file_get_contents('php://input');
    }

    /**
     * Get all data (GET + POST combined)
     */
    public function all()
    {
        return array_merge($this->attributes, $this->params);
    }

    /**
     * Get only specified keys from request
     */
    public function only($keys, $source = 'all')
    {
        $data = [];
        $sourceData = $source === 'params' ? $this->params : ($source === 'attributes' ? $this->attributes : $this->all());

        foreach ($keys as $key) {
            if (isset($sourceData[$key])) {
                $data[$key] = $sourceData[$key];
            }
        }

        return $data;
    }

    /**
     * Get all except specified keys
     */
    public function except($keys, $source = 'all')
    {
        $sourceData = $source === 'params' ? $this->params : ($source === 'attributes' ? $this->attributes : $this->all());

        return array_diff_key($sourceData, array_flip($keys));
    }

    /**
     * Set a route parameter
     */
    public function setParam($key, $value)
    {
        $this->routeParams[$key] = $value;
        return $this;
    }

    /**
     * Get route parameter (from URL patterns like /users/{id})
     */
    public function getRouteParam($key, $default = null)
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * Check if route parameter exists
     */
    public function hasRouteParam($key)
    {
        return isset($this->routeParams[$key]);
    }

    /** Check whether a body field is present, ignoring frontend null placeholders. */
    public function has(string $key): bool
    {
        $value = $this->params[$key] ?? null;

        return array_key_exists($key, $this->params)
            && (!is_string($value) || !in_array(strtolower(trim($value)), ['null', 'undefined', 'nan'], true));
    }

    /**
     * Get all route parameters
     */
    public function getRouteParams()
    {
        return $this->routeParams;
    }

    /**
     * Convert a body field before applying rules. A default only replaces
     * missing or empty input. Invalid nonempty input remains distinguishable.
     *
     * @param callable(mixed): mixed $convert
     */
    private function validateField(
        string $key,
        callable $convert,
        mixed $default = null,
        bool $literal = false
    ): RespectValidationMiddleware {
        $raw = $this->params[$key] ?? null;
        $missing = $raw === null || $raw === ''
            || (!$literal && (!$this->has($key) || (is_string($raw) && trim($raw) === '')));

        if ($missing) {
            return new RespectValidationMiddleware($key, $raw, $default, true, $this->params);
        }

        $value = $convert($raw);

        return new RespectValidationMiddleware($key, $raw, $value, $value !== null, $this->params);
    }

    /** Validate an integer body field. */
    public function getInt(string $key, ?int $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, [$this->sanitizer, 'getInt'], $default);
    }

    /** Validate a string body field with SofDoc-style whitespace normalization. */
    public function getString(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, [$this->sanitizer, 'getString'], $default);
    }

    /** Validate a string verbatim for credentials and other opaque values. */
    public function getRawStringVal(string $key): RespectValidationMiddleware
    {
        return $this->validateField($key, static fn ($value) => is_string($value) ? $value : null, null, true);
    }

    /** Validate a decimal body field. */
    public function getFloat(string $key, ?float $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, [$this->sanitizer, 'getFloat'], $default);
    }

    /** Validate a boolean body field. */
    public function getBoolean(string $key, ?bool $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, function ($value): ?bool {
            return $this->sanitizer->isBoolean($value) ? $this->sanitizer->getBoolean($value) : null;
        }, $default);
    }

    /** Validate an email address and preserve its spelling. */
    public function getEmail(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, [$this->sanitizer, 'getEmail'], $default);
    }

    /** Validate a date and expose it as YYYY-MM-DD. */
    public function getDate(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, function ($value): ?string {
            return $this->sanitizer->parseDateValue($value)?->format('Y-m-d');
        }, $default);
    }

    /** Validate a Brazilian mobile number and expose its eleven national digits. */
    public function getCellPhone(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->validateField($key, static function ($value): ?string {
            if ((!is_string($value) && !is_int($value)) || preg_match('/^[0-9() .+-]+$/D', (string) $value) !== 1) {
                return null;
            }

            $digits = preg_replace('/\D/', '', (string) $value);

            return strlen($digits) === 11 ? $digits : null;
        }, $default);
    }

    /** Validate a list of integers received as a PHP array or JSON array. */
    public function getIntArrayVal(string $key, ?array $default = []): RespectValidationMiddleware
    {
        return $this->validateField($key, function ($value): ?array {
            $items = is_string($value) ? json_decode($value) : $value;

            if (!is_array($items) || array_values($items) !== $items) {
                return null;
            }

            $integers = [];
            foreach ($items as $item) {
                $integer = $this->sanitizer->getInt($item);
                if ($integer === null) {
                    return null;
                }
                $integers[] = $integer;
            }

            return $integers;
        }, $default);
    }

    /** Validate one multipart upload while distinguishing absence from upload errors. */
    public function getFile(string $key, ?array $default = null): FileValidationMiddleware
    {
        return new FileValidationMiddleware($key, $_FILES[$key] ?? $default, true);
    }

    /** Normalize and filter single or multiple uploads. */
    public function getFiles(string $key = 'all', int $maxSizeMb = 10, array $allowedMime = []): array
    {
        return $this->sanitizer->getFiles($key, $maxSizeMb, $allowedMime);
    }

    /** Return normalized uploads grouped by their multipart field names. */
    public function getAllFiles(int $maxSizeMb = 10, array $allowedMime = []): array
    {
        return $this->sanitizer->getAllFiles($maxSizeMb, $allowedMime);
    }

    /** Return normalized uploads for one multipart field. */
    public function getSingleFile(string $key, int $maxSizeMb = 10, array $allowedMime = []): array
    {
        return $this->sanitizer->getSingleFile($key, $maxSizeMb, $allowedMime);
    }

    /** Normalize a supplied filename for display or use as metadata. */
    public function sanitizeFileName(string $name): string
    {
        return $this->sanitizer->sanitizeFileName($name);
    }

    /** Parse a supplied date value without discarding its time. */
    public function parseDateValue(mixed $value): ?\DateTime
    {
        return $this->sanitizer->parseDateValue($value);
    }

    /** Format a supplied CPF with punctuation. */
    public function getCpfFormatado(string $cpf): ?string
    {
        return $this->sanitizer->getCpfFormatado($cpf);
    }

    /** Format a supplied CPF using digits alone. */
    public function getCpfSemFormatacao(string $cpf): ?string
    {
        return $this->sanitizer->getCpfSemFormatacao($cpf);
    }

    /** Alias for the SofDoc integer validator. */
    public function getIntVal(string $key, ?int $default = null): RespectValidationMiddleware
    {
        return $this->getInt($key, $default);
    }

    /** Alias for the SofDoc string validator. */
    public function getStringVal(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->getString($key, $default);
    }

    /** Alias for the SofDoc decimal validator. */
    public function getFloatVal(string $key, ?float $default = null): RespectValidationMiddleware
    {
        return $this->getFloat($key, $default);
    }

    /** Alias for the SofDoc boolean validator. */
    public function getBooleanVal(string $key, ?bool $default = null): RespectValidationMiddleware
    {
        return $this->getBoolean($key, $default);
    }

    /** Alias for the SofDoc email validator. */
    public function getEmailVal(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->getEmail($key, $default);
    }

    /** Alias for the SofDoc date validator. */
    public function getDataVal(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->getDate($key, $default);
    }

    /** Alias for the SofDoc mobile number validator. */
    public function getCellPhoneVal(string $key, ?string $default = null): RespectValidationMiddleware
    {
        return $this->getCellPhone($key, $default);
    }

    /** Alias for the SofDoc multipart upload validator. */
    public function getFileVal(string $key, ?array $default = null): FileValidationMiddleware
    {
        return $this->getFile($key, $default);
    }

    /** Preserve the original SofDoc spelling for existing consumers. */
    public function getArrayIntenger(string $key, ?array $default = []): RespectValidationMiddleware
    {
        return $this->getIntArrayVal($key, $default);
    }

    /** Check whether a body field is a valid email address. */
    public function isEmail(mixed $key): bool
    {
        return $this->sanitizer->isEmail($this->params[$key] ?? null);
    }

    /** Check whether a body field contains a string. */
    public function isString(string $key): bool
    {
        return $this->has($key) && is_string($this->params[$key]);
    }

    /** Check whether a body field can be converted to a number. */
    public function isNumeric(mixed $key): bool
    {
        return $this->sanitizer->isNumeric($this->params[$key] ?? null);
    }

    /** Check whether a body field can be converted to a boolean. */
    public function isBoolean(mixed $key): bool
    {
        return $this->sanitizer->isBoolean($this->params[$key] ?? null);
    }

    /** Check whether a body field contains an array. */
    public function isArray(mixed $key): bool
    {
        return is_array($this->params[$key] ?? null);
    }

    /** Check whether a body field is present and explicitly null. */
    public function isNull(mixed $key): bool
    {
        return array_key_exists($key, $this->params) && $this->params[$key] === null;
    }

    /** Check whether a body field contains a valid date. */
    public function isDate(mixed $key): bool
    {
        return $this->sanitizer->isDate($this->params[$key] ?? null);
    }

    /** Check whether a body field contains a valid Brazilian CPF. */
    public function isCpf(mixed $key): bool
    {
        return $this->sanitizer->isCpf($this->params[$key] ?? null);
    }
}
