<?php

namespace App\Core;

use InvalidArgumentException;
use LogicException;

/**
 * Valida um único arquivo da requisição com regras encadeáveis.
 *
 * @property-read array<string, mixed>|null $value Metadados PHP do arquivo, quando disponível.
 */
class FileValidator
{
    private ?array $fileData;
    private bool $uploadValid;

    /**
     * @param mixed $fileData Metadados de um campo de $_FILES ou null se ausente.
     */
    public function __construct(private string $key, mixed $fileData, bool $uploadValid)
    {
        if ($fileData === null || (is_array($fileData) && ($fileData['error'] ?? null) === UPLOAD_ERR_NO_FILE)) {
            $this->fileData = null;
            $this->uploadValid = $uploadValid;
            return;
        }

        $this->uploadValid = $uploadValid && $this->hasUploadMetadata($fileData);
        $this->fileData = $this->uploadValid ? $fileData : null;
    }

    /** Retorna os metadados de um arquivo opcional. */
    public function __get(string $name): mixed
    {
        return $name === 'value' ? $this->fileData : null;
    }

    /** Exige o arquivo e retorna seus metadados. */
    public function required(string $message = 'Arquivo obrigatório!'): array
    {
        if ($this->fileData === null) {
            throw new ValidationException($this->key, $message);
        }

        return $this->fileData;
    }

    /** Rejeita upload interrompido, excedido ou em formato múltiplo. */
    public function invalidType(string $message = 'Erro no envio do arquivo!'): static
    {
        if (!$this->uploadValid) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /**
     * Limita o tamanho em bytes ou as dimensões de uma imagem em pixels.
     *
     * @param int|array{int, int} $maxBytes Máximo em bytes ou par [largura, altura].
     */
    public function maxSize(int|array $maxBytes, string $message = 'Arquivo muito grande!'): static
    {
        if (is_int($maxBytes)) {
            return $this->validateSize($maxBytes, "$message (máximo: $maxBytes bytes)");
        }

        $width = $maxBytes[0] ?? null;
        $height = $maxBytes[1] ?? null;
        if (count($maxBytes) !== 2 || !is_int($width) || !is_int($height) || $width < 1 || $height < 1) {
            throw new InvalidArgumentException('Informe dimensões máximas como [largura, altura] em pixels.');
        }

        if ($this->fileData === null) {
            return $this;
        }

        $path = $this->fileData['tmp_name'];
        $image = is_file($path) ? @getimagesize($path) : false;
        if ($image === false) {
            throw new ValidationException($this->key, 'Arquivo inválido: não é uma imagem.');
        }

        [$actualWidth, $actualHeight] = $image;
        if ($actualWidth > $width || $actualHeight > $height) {
            throw new ValidationException(
                $this->key,
                "$message (máximo: {$width}x{$height}px; recebido: {$actualWidth}x{$actualHeight}px)"
            );
        }

        return $this;
    }

    /** Limita o tamanho em unidades legíveis, como `500kb`, `2mb` ou `1gb`. */
    public function maxFileSize(string $size, string $message = 'Arquivo muito grande!'): static
    {
        if (preg_match('/\A([0-9]+(?:\.[0-9]+)?)\s*(b|kb|mb|gb)?\z/i', trim($size), $matches) !== 1) {
            throw new InvalidArgumentException('Informe um tamanho em bytes, KB, MB ou GB.');
        }

        $multiplier = match (strtolower($matches[2] ?? '')) {
            'kb' => 1024,
            'mb' => 1024 ** 2,
            'gb' => 1024 ** 3,
            default => 1,
        };
        $bytes = floor((float) $matches[1] * $multiplier);
        if ($bytes >= (float) PHP_INT_MAX) {
            throw new InvalidArgumentException('O limite de tamanho excede a capacidade de representação em bytes.');
        }

        return $this->validateSize((int) $bytes, "$message (máximo: $size)");
    }

    /**
     * Verifica o tipo MIME detectado pelo conteúdo do arquivo temporário.
     *
     * @param list<string> $allowed Tipos MIME aceitos.
     */
    public function mimeType(array $allowed, string $message = 'Tipo de arquivo não permitido!'): static
    {
        if ($this->fileData === null) {
            return $this;
        }

        if (!class_exists(\finfo::class)) {
            throw new LogicException('A validação de MIME requer a extensão PHP fileinfo.');
        }

        $path = $this->fileData['tmp_name'];
        $detector = new \finfo(FILEINFO_MIME_TYPE);
        $mime = is_file($path) ? @$detector->file($path) : false;
        if ($mime === false || !in_array($mime, $allowed, true)) {
            throw new ValidationException($this->key, $message . ' (permitido: ' . implode(', ', $allowed) . ')');
        }

        return $this;
    }

    /**
     * Verifica a extensão do nome enviado, sem diferenciar maiúsculas de minúsculas.
     *
     * @param list<string> $allowed Extensões permitidas, com ou sem ponto inicial.
     */
    public function extension(array $allowed, string $message = 'Extensão de arquivo não permitida!'): static
    {
        if ($this->fileData === null) {
            return $this;
        }

        $extension = strtolower(pathinfo($this->fileData['name'], PATHINFO_EXTENSION));
        $allowed = array_map(static fn (string $value): string => strtolower(ltrim($value, '.')), $allowed);
        if (!in_array($extension, $allowed, true)) {
            throw new ValidationException($this->key, $message . ' (permitido: ' . implode(', ', $allowed) . ')');
        }

        return $this;
    }

    /** Confirma a estrutura PHP de um upload único bem-sucedido. */
    private function hasUploadMetadata(mixed $fileData): bool
    {
        return is_array($fileData)
            && ($fileData['error'] ?? null) === UPLOAD_ERR_OK
            && is_string($fileData['name'] ?? null)
            && is_string($fileData['tmp_name'] ?? null)
            && $fileData['tmp_name'] !== ''
            && is_int($fileData['size'] ?? null)
            && $fileData['size'] >= 0;
    }

    /** Compara o tamanho registrado pelo PHP com o limite em bytes. */
    private function validateSize(int $maxBytes, string $message): static
    {
        if ($maxBytes < 0) {
            throw new InvalidArgumentException('O limite de tamanho deve ser não negativo.');
        }

        if ($this->fileData !== null && $this->fileData['size'] > $maxBytes) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }
}
