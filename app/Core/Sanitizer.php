<?php

namespace App\Core;

use DateTime;
use DateTimeZone;

/**
 * Normaliza dados de entrada e fornece conversões explícitas de tipo.
 */
class Sanitizer
{
    /** @var list<string> */
    private const NULL_STRINGS = ['null', 'undefined', 'nan'];

    private const INTEGER_PATTERN = '/\A[+-]?[0-9]+\z/';

    /**
     * Normaliza chaves e valores recursivamente, preservando o conteúdo HTML.
     *
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public static function sanitize(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            $clean[is_string($key) ? trim($key) : $key] = self::sanitizeValue($value);
        }

        return $clean;
    }

    /**
     * Normaliza valores enviados por formulários e preserva números fora do intervalo.
     *
     * Use os conversores de campo para exigir um tipo, ou o valor original
     * para senhas, códigos com zeros à esquerda e outros textos significativos.
     */
    public static function sanitizeValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return self::sanitize($value);
        }

        if (!is_string($value)) {
            return $value;
        }

        $value = trim($value);
        $lower = strtolower($value);

        if ($value === '' || in_array($lower, self::NULL_STRINGS, true)) {
            return null;
        }

        if ($lower === 'true' || $lower === 'false') {
            return $lower === 'true';
        }

        if (preg_match(self::INTEGER_PATTERN, $value)) {
            return self::parseInteger($value) ?? $value;
        }

        if (is_numeric($value)) {
            $number = (float) $value;

            return is_finite($number) ? $number : $value;
        }

        return $value;
    }

    /**
     * Normaliza o nome recebido para exibição ou metadados.
     */
    public function sanitizeFileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = preg_replace('/[^\p{L}\p{N}\p{M}\s_.-]/u', '', $name) ?? '';
        $name = preg_replace('/\s+/u', '_', trim($name)) ?? '';
        $name = rtrim($name, '.');

        return $name !== '' ? $name : 'file_' . time();
    }

    /**
     * Converte uma data ou data/hora absoluta nos formatos usados pela API.
     *
     * Datas impossíveis são rejeitadas, e datas sem hora iniciam à meia-noite.
     */
    public function parseDateValue(mixed $value): ?DateTime
    {
        if (!is_string($value) || str_contains($value, "\0")) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // O formato u representa seis dígitos, inclusive quando a entrada tem menos.
        $value = preg_replace_callback(
            '/(?<=:[0-9]{2})\.[0-9]{1,6}(?=(?:Z|[+-][0-9]{2}:[0-9]{2})?\z)/',
            static fn (array $match): string => str_pad($match[0], 7, '0'),
            $value
        ) ?? $value;
        $formats = [
            'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y',
            'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d',
            'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y',
            'Y-m-d\TH:i:s.uP', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:iP',
            'Y-m-d\TH:i:s.u\Z', 'Y-m-d\TH:i:s\Z', 'Y-m-d\TH:i\Z',
            'Y-m-d\TH:i:s.u', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i',
        ];

        foreach ($formats as $format) {
            $timezone = str_ends_with($format, '\Z') ? new DateTimeZone('UTC') : null;
            $date = DateTime::createFromFormat('!' . $format, $value, $timezone);
            $errors = DateTime::getLastErrors();

            if ($date
                && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format($format) === $value
                && $date->format('Y') !== '0000'
                && abs($date->getOffset()) < 86400
            ) {
                return $date;
            }
        }

        return null;
    }

    /**
     * Lista os uploads aceitos de um campo, ou agrupa os de todos os campos.
     *
     * @param list<string> $allowedMime
     */
    public function getFiles(string $key = 'all', int $maxSizeMb = 10, array $allowedMime = []): array
    {
        if ($key === 'all') {
            return $this->getAllFiles($maxSizeMb, $allowedMime);
        }

        return $this->getSingleFile($key, $maxSizeMb, $allowedMime);
    }

    /**
     * Agrupa os uploads aceitos por campo, com listas para os atributos de $_FILES.
     *
     * @param list<string> $allowedMime
     * @return array<string, array{name: list<string>, type: list<string>, tmp_name: list<string>, error: list<int>, size: list<int>}>
     */
    public function getAllFiles(int $maxSizeMb = 10, array $allowedMime = []): array
    {
        $uploads = [];

        foreach (array_keys($_FILES) as $field) {
            $files = $this->getSingleFile((string) $field, $maxSizeMb, $allowedMime);

            $uploads[$field] = [
                'name' => array_column($files, 'name'),
                'type' => array_column($files, 'type'),
                'tmp_name' => array_column($files, 'tmp'),
                'error' => array_column($files, 'error'),
                'size' => array_column($files, 'size'),
            ];
        }

        return $uploads;
    }

    /**
     * Lista os uploads aceitos de um campo simples ou de seleção múltipla.
     *
     * @param list<string> $allowedMime
     * @return list<array{name: string, tmp: string, size: int, type: string, error: int, ext: string}>
     */
    public function getSingleFile(string $key, int $maxSizeMb = 10, array $allowedMime = []): array
    {
        $field = $_FILES[$key] ?? [];

        if (!is_array($field) || !isset($field['name']) || $maxSizeMb < 0) {
            return [];
        }

        $maxBytes = $maxSizeMb * 1024 * 1024;
        $uploads = [];

        foreach ((array) $field['name'] as $index => $name) {
            $error = ((array) ($field['error'] ?? []))[$index] ?? UPLOAD_ERR_NO_FILE;
            $tmp = ((array) ($field['tmp_name'] ?? []))[$index] ?? null;

            if ($error !== UPLOAD_ERR_OK || !is_string($name) || !is_string($tmp) || !is_uploaded_file($tmp)) {
                continue;
            }

            $size = filesize($tmp);
            if ($size === false || $size > $maxBytes || !function_exists('mime_content_type')) {
                continue;
            }

            $type = mime_content_type($tmp);
            if ($type === false || ($allowedMime !== [] && !in_array($type, $allowedMime, true))) {
                continue;
            }

            $safeName = $this->sanitizeFileName($name);
            $uploads[] = [
                'name' => $safeName,
                'tmp' => $tmp,
                'size' => $size,
                'type' => $type,
                'error' => UPLOAD_ERR_OK,
                'ext' => strtolower(pathinfo($safeName, PATHINFO_EXTENSION)),
            ];
        }

        return $uploads;
    }

    /**
     * Converte representações booleanas comuns de JSON e formulários.
     */
    public function getBoolean(mixed $value, bool $default = false): bool
    {
        return self::parseBoolean($value) ?? $default;
    }

    /**
     * Normaliza espaços e caracteres de controle em até 5000 caracteres UTF-8.
     */
    public function getString(mixed $value, ?string $default = null): ?string
    {
        if (!is_string($value)) {
            return $default;
        }

        $value = preg_replace('/[\x00-\x1F\x7F]/', '', trim($value));
        $value = preg_replace('/\s+/u', ' ', $value);

        if ($value === null || !preg_match('/\A.{0,5000}/su', trim($value), $match)) {
            return $default;
        }

        return $match[0];
    }

    /**
     * Converte um inteiro decimal dentro dos limites de int no PHP.
     */
    public function getInt(mixed $value, ?int $default = null): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            $value = sprintf('%.0F', $value);
        }

        return is_string($value) ? self::parseInteger(trim($value)) ?? $default : $default;
    }

    /**
     * Converte um número finito em formato decimal comum ou brasileiro.
     */
    public function getFloat(mixed $value, ?float $default = null): ?float
    {
        if (is_string($value)) {
            $value = trim($value);

            if (!is_numeric($value)) {
                $value = preg_replace('/\AR\$\s*/u', '', $value);

                if ($value === null) {
                    return $default;
                }

                if (preg_match('/\A[+-]?(?:[0-9]{1,3}(?:\.[0-9]{3})+(?:,[0-9]+)?|[0-9]*,[0-9]+)\z/', $value)) {
                    $value = str_replace(',', '.', str_replace('.', '', $value));
                }
            }
        }

        if (!is_numeric($value)) {
            return $default;
        }

        $number = (float) $value;

        return is_finite($number) ? $number : $default;
    }

    /**
     * Retorna o e-mail validado após remover os espaços nas extremidades.
     */
    public function getEmail(mixed $value, ?string $default = null): ?string
    {
        if (!is_string($value)) {
            return $default;
        }

        $email = trim($value, " \t\r\n");

        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            ? $email
            : $default;
    }

    /**
     * Verifica se o valor representa um endereço de e-mail válido.
     */
    public function isEmail(mixed $value): bool
    {
        return $this->getEmail($value) !== null;
    }

    /**
     * Verifica se o valor representa um número finito.
     */
    public function isNumeric(mixed $value): bool
    {
        return $this->getFloat($value) !== null;
    }

    /**
     * Verifica se o valor representa um booleano aceito por getBoolean().
     */
    public function isBoolean(mixed $value): bool
    {
        return self::parseBoolean($value) !== null;
    }

    /**
     * Verifica se o valor é um array.
     */
    public function isArray(mixed $value): bool
    {
        return is_array($value);
    }

    /**
     * Reconhece null e as representações textuais null, undefined e nan.
     */
    public function isNull(mixed $value): bool
    {
        return $value === null || (is_string($value) && in_array(strtolower(trim($value)), self::NULL_STRINGS, true));
    }

    /**
     * Verifica se o valor representa uma data válida da API.
     */
    public function isDate(mixed $value): bool
    {
        return $this->parseDateValue($value) !== null;
    }

    /**
     * Formata um CPF válido como 000.000.000-00.
     */
    public function getCpfFormatado(string $cpf): ?string
    {
        $digits = $this->getCpfSemFormatacao($cpf);

        return $digits === null ? null : substr($digits, 0, 3) . '.' . substr($digits, 3, 3)
            . '.' . substr($digits, 6, 3) . '-' . substr($digits, 9, 2);
    }

    /**
     * Retorna somente os onze dígitos de um CPF válido.
     */
    public function getCpfSemFormatacao(string $cpf): ?string
    {
        return $this->isCpf($cpf) ? str_replace(['.', '-'], '', trim($cpf)) : null;
    }

    /**
     * Valida o formato e os dígitos verificadores de um CPF.
     */
    public function isCpf(mixed $cpf): bool
    {
        if (!is_string($cpf) || !preg_match('/\A(?:[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2})\z/', trim($cpf))) {
            return false;
        }

        $digits = str_replace(['.', '-'], '', trim($cpf));
        if (preg_match('/\A([0-9])\1{10}\z/', $digits)) {
            return false;
        }

        for ($digitIndex = 9; $digitIndex < 11; $digitIndex++) {
            $sum = 0;
            for ($index = 0; $index < $digitIndex; $index++) {
                $sum += (int) $digits[$index] * ($digitIndex + 1 - $index);
            }

            if (((10 * $sum) % 11) % 10 !== (int) $digits[$digitIndex]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Remove os zeros à esquerda antes de conferir o intervalo de int.
     */
    private static function parseInteger(string $value): ?int
    {
        if (!preg_match(self::INTEGER_PATTERN, $value)) {
            return null;
        }

        $digits = ltrim($value, '+-0');
        if ($digits === '') {
            return 0;
        }

        $canonical = $value[0] === '-' ? '-' . $digits : $digits;
        $integer = filter_var($canonical, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }

    /**
     * Converte os valores aceitos sem aplicar um padrão a entradas inválidas.
     */
    private static function parseBoolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = strtolower(trim($value));
        }

        return match ($value) {
            1, '1', 'true', 'yes', 'on' => true,
            0, '0', 'false', 'no', 'off' => false,
            default => null,
        };
    }
}
