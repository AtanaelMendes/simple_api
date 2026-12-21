<?php

namespace App\Core;

use DateTime;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Valida um valor tipado com regras encadeáveis.
 *
 * Termine a cadeia com `->value` para ler um campo opcional ou com `->required()`
 * para exigir um valor. Use `->invalidType()` para rejeitar falhas de conversão.
 *
 * @property-read mixed $value Valor tipado retornado pela requisição.
 */
class Validator
{
    /**
     * @param mixed $rawValue Valor original recebido pelo request.
     * @param array<string, mixed>|null $allParams Dados usados pelas regras condicionais.
     */
    public function __construct(
        private string $key,
        mixed $rawValue,
        private mixed $typedValue,
        private bool $typeValid,
        private ?array $allParams = null,
    ) {
    }

    /** Retorna o valor tipado de um campo opcional. */
    public function __get(string $name): mixed
    {
        return $name === 'value' ? $this->typedValue : null;
    }

    /** Exige um valor preenchido e o retorna para uso pelo controller. */
    public function required(string $message = 'Parâmetros obrigatórios insuficientes!'): mixed
    {
        if ($this->isEmpty($this->typedValue)) {
            throw new ValidationException($this->key, $message);
        }

        return $this->typedValue;
    }

    /**
     * Exige este campo quando todos os campos informados estiverem vazios.
     *
     * @param list<string> $fields Campos alternativos.
     */
    public function requiredIfEmpty(array $fields, string $message = 'Parâmetros obrigatórios insuficientes!'): static
    {
        if (!$this->isEmpty($this->typedValue)) {
            return $this;
        }

        foreach ($fields as $field) {
            if ($this->hasSiblingValue($field)) {
                return $this;
            }
        }

        throw new ValidationException($this->key, $message);
    }

    /**
     * Exige este campo quando pelo menos um dos campos informados estiver preenchido.
     *
     * @param list<string> $fields Campos que tornam este valor obrigatório.
     */
    public function requiredIfNotEmpty(array $fields, string $message = 'Parâmetros obrigatórios insuficientes!'): static
    {
        if (!$this->isEmpty($this->typedValue)) {
            return $this;
        }

        foreach ($fields as $field) {
            if ($this->hasSiblingValue($field)) {
                throw new ValidationException($this->key, $message);
            }
        }

        return $this;
    }

    /** Rejeita o valor enviado quando ele não pôde ser convertido para o tipo solicitado. */
    public function invalidType(string $message = 'Parâmetros inválidos!'): static
    {
        if (!$this->typeValid) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Valida o comprimento mínimo em caracteres Unicode. */
    public function strMinLength(int $min, string $message = 'Valor muito curto!'): static
    {
        if ($this->typedValue !== null && $this->stringLength($message) < $min) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Valida o comprimento máximo em caracteres Unicode. */
    public function strMaxLength(int $max, string $message = 'Valor muito longo!'): static
    {
        if ($this->typedValue !== null && $this->stringLength($message) > $max) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Compara o valor tipado com outro valor usando igualdade estrita. */
    public function equal(mixed $other, string $message = 'Os valores não correspondem!'): static
    {
        if ($this->typedValue !== null && $this->typedValue !== $other) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Valida o limite inferior inclusivo de um valor numérico. */
    public function minVal(int|float $min, string $message = 'Valor abaixo do mínimo!'): static
    {
        if ($this->typedValue !== null && (!$this->isNumeric() || $this->typedValue < $min)) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Valida o limite superior inclusivo de um valor numérico. */
    public function maxVal(int|float $max, string $message = 'Valor acima do máximo!'): static
    {
        if ($this->typedValue !== null && (!$this->isNumeric() || $this->typedValue > $max)) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Valida o limite inferior inclusivo de uma data. */
    public function minDate(string $minDate, string $message = 'Data anterior ao mínimo permitido!'): static
    {
        return $this->validateDateRange($minDate, null, $message);
    }

    /** Valida o limite superior inclusivo de uma data. */
    public function maxDate(string $maxDate, string $message = 'Data posterior ao máximo permitido!'): static
    {
        return $this->validateDateRange(null, $maxDate, $message);
    }

    /** Valida as duas extremidades inclusivas de um intervalo de datas. */
    public function betweenDate(string $de, string $ate, string $message = 'Data fora do intervalo permitido!'): static
    {
        return $this->validateDateRange($de, $ate, $message);
    }

    /** Alias de maxDate. */
    public function notMaiorQue(string $data, string $message = 'Data não pode ser maior que o limite!'): static
    {
        return $this->maxDate($data, $message);
    }

    /** Alias de minDate. */
    public function notMenorQue(string $data, string $message = 'Data não pode ser menor que o limite!'): static
    {
        return $this->minDate($data, $message);
    }

    /** Reconhece campos ausentes, valores vazios e coleções sem elementos. */
    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === [] || (is_string($value) && trim($value) === '');
    }

    /** Considera também os valores vazios que o frontend pode enviar como strings. */
    private function hasSiblingValue(string $field): bool
    {
        $value = $this->allParams[$field] ?? null;
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['null', 'undefined', 'nan'], true) || preg_match('/\A(?:\[\s*\]|\{\s*\})\z/', $normalized) === 1) {
                return false;
            }
        }

        return !$this->isEmpty($value);
    }

    /** Conta pontos de código Unicode sem depender da extensão mbstring. */
    private function stringLength(string $message): int
    {
        $length = is_string($this->typedValue) ? preg_match_all('/./us', $this->typedValue) : false;
        if ($length === false) {
            throw new ValidationException($this->key, $message);
        }

        return $length;
    }

    /** Aceita números finitos, incluindo strings numéricas usadas diretamente no validador. */
    private function isNumeric(): bool
    {
        return is_numeric($this->typedValue) && is_finite((float) $this->typedValue);
    }

    /** Usa o mesmo parser do request para comparar datas sem normalizar calendários inválidos. */
    private function validateDateRange(?string $min, ?string $max, string $message): static
    {
        if ($this->typedValue === null) {
            return $this;
        }

        $sanitizer = new Sanitizer();
        $earliest = $min === null ? null : $this->parseDateLimit($min, $sanitizer);
        $latest = $max === null ? null : $this->parseDateLimit($max, $sanitizer);
        if ($earliest !== null && $latest !== null && $earliest > $latest) {
            throw new InvalidArgumentException('O limite inicial deve anteceder o limite final.');
        }

        $date = $this->typedValue instanceof DateTimeInterface
            ? $this->typedValue
            : $sanitizer->parseDateValue($this->typedValue);

        if ($date === null || ($earliest !== null && $date < $earliest) || ($latest !== null && $date > $latest)) {
            throw new ValidationException($this->key, $message);
        }

        return $this;
    }

    /** Converte uma data informada pela aplicação ou um limite relativo ao dia atual. */
    private function parseDateLimit(string $limit, Sanitizer $sanitizer): DateTimeInterface
    {
        $relativeDay = match (strtolower(trim($limit))) {
            'hoje', 'today' => 'today',
            'amanhã', 'amanha', 'tomorrow' => 'tomorrow',
            'ontem', 'yesterday' => 'yesterday',
            default => null,
        };

        if ($relativeDay !== null) {
            return new DateTime($relativeDay);
        }

        $date = $sanitizer->parseDateValue($limit);
        if ($date === null) {
            throw new InvalidArgumentException('Limite de data inválido.');
        }

        return $date;
    }
}
