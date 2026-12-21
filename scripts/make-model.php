<?php

declare(strict_types=1);

/**
 * Gera um model para o ORM da Simple API.
 *
 * Uso: php scripts/make-model.php Nome[Model] [tabela] [chave_primaria]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$usage = 'Uso: php scripts/make-model.php Nome[Model] [tabela] [chave_primaria]';
$name = $argv[1] ?? '';

if (in_array($name, ['-h', '--help'], true)) {
    fwrite(STDOUT, $usage . PHP_EOL);
    exit(0);
}

if ($argc > 4 || !preg_match('/\A[A-Z][a-zA-Z0-9]*\z/', $name)) {
    fwrite(STDERR, $usage . PHP_EOL);
    exit(1);
}

$modelName = str_ends_with($name, 'Model') ? substr($name, 0, -5) : $name;
if ($modelName === '') {
    fwrite(STDERR, 'Informe o nome do recurso, por exemplo Product ou ProductModel.' . PHP_EOL);
    exit(1);
}

$className = $modelName . 'Model';
$snakeCase = preg_replace(['/([A-Z]+)([A-Z][a-z])/', '/([a-z0-9])([A-Z])/'], '$1_$2', $modelName);
$table = $argv[2] ?? (strtolower($snakeCase) . 's');
$primaryKey = $argv[3] ?? 'id';
$identifierPattern = '/\A[a-zA-Z_][a-zA-Z0-9_]*\z/';

if (!preg_match($identifierPattern, $table) || !preg_match($identifierPattern, $primaryKey)) {
    fwrite(STDERR, 'Use apenas identificadores SQL simples para a tabela e a chave primária.' . PHP_EOL);
    exit(1);
}

$source = <<<PHP
<?php

namespace App\Models;

/**
 * Define a tabela, a chave primária e os campos graváveis do recurso.
 */
class {$className} extends Model
{
    protected \$table = '{$table}';
    protected \$primaryKey = '{$primaryKey}';
    protected \$fillable = [];
}

PHP;

$relativePath = 'app/Models/' . $className . '.php';
$path = dirname(__DIR__) . '/' . $relativePath;
$file = @fopen($path, 'xb');

if ($file === false) {
    $message = file_exists($path) ? 'O model já existe' : 'Não foi possível criar o model';
    fwrite(STDERR, $message . ' em ' . $relativePath . '.' . PHP_EOL);
    exit(1);
}

$bytesWritten = fwrite($file, $source);
$closed = fclose($file);

if ($bytesWritten !== strlen($source) || !$closed) {
    unlink($path);
    fwrite(STDERR, 'Não foi possível gravar o model em ' . $relativePath . '.' . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'Model criado em ' . $relativePath . '.' . PHP_EOL);
