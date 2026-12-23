<?php
declare(strict_types=1);

namespace DjongPHP\Core;

use RuntimeException;

/**
 * Thrown when input fails DjongPHP schema validation.
 */
final class SchemaException extends RuntimeException
{
    /** @param array<int, array{path: string, message: string}> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Validation failed');
    }
}

/**
 * Zero-dependency fluent schema validator (`S::string()`, `S::number()`, `S::object()`, etc.).
 */
final class Schema
{
    private bool $isOptional = false;
    private bool $hasDefault = false;
    private mixed $defaultValue = null;
    public string $description = '';

    private ?float $min = null;
    private ?float $max = null;
    private bool $intOnly = false;
    private bool $emailCheck = false;
    /** @var array<int, mixed> */
    private array $enumValues = [];
    private ?Schema $itemSchema = null;
    /** @var array<string, Schema> */
    private array $shape = [];

    /**
     * Creates a schema node of the given primitive or composite kind.
     */
    private function __construct(public readonly string $kind)
    {
    }

    /** Creates a string schema. */
    public static function string(): self { return new self('string'); }
    /** Creates a numeric (int or float) schema. */
    public static function number(): self { return new self('number'); }
    /** Creates a boolean schema. */
    public static function boolean(): self { return new self('boolean'); }
    /** Creates an unconstrained schema accepting any non-null value. */
    public static function any(): self { return new self('any'); }

    /** @param array<int, mixed> $values */
    public static function enum(array $values): self
    {
        $s = new self('enum');
        $s->enumValues = $values;
        return $s;
    }

    /**
     * Creates an array schema whose elements are validated against `$item`.
     */
    public static function array(Schema $item): self
    {
        $s = new self('array');
        $s->itemSchema = $item;
        return $s;
    }

    /** @param array<string, Schema> $shape */
    public static function object(array $shape): self
    {
        $s = new self('object');
        $s->shape = $shape;
        return $s;
    }

    /** Marks this schema as optional, allowing null or missing values. */
    public function optional(): self { $this->isOptional = true; return $this; }
    /** Sets a default value returned when the input is null or omitted. */
    public function default(mixed $value): self { $this->hasDefault = true; $this->defaultValue = $value; $this->isOptional = true; return $this; }
    /** Attaches a human-readable description used in JSON Schema and MCP metadata. */
    public function describe(string $text): self { $this->description = $text; return $this; }
    /** Sets the minimum numeric value or string length constraint. */
    public function min(float $n): self { $this->min = $n; return $this; }
    /** Sets the maximum numeric value or string length constraint. */
    public function max(float $n): self { $this->max = $n; return $this; }
    /** Restricts a numeric schema to integer values only. */
    public function int(): self { $this->intOnly = true; return $this; }
    /** Requires a string schema to match a valid email format. */
    public function email(): self { $this->emailCheck = true; return $this; }

    /**
     * Validates and parses `$value` against this schema, throwing `SchemaException` on failure.
     */
    public function parse(mixed $value, string $path = ''): mixed
    {
        $loc = $path !== '' ? $path : 'root';
        if ($value === null) {
            if ($this->hasDefault) return $this->defaultValue;
            if ($this->isOptional) return null;
            throw new SchemaException([['path' => $loc, 'message' => 'Field is required']]);
        }

        return match ($this->kind) {
            'string' => $this->validateString($value, $loc),
            'number' => $this->validateNumber($value, $loc),
            'boolean' => $this->validateBoolean($value, $loc),
            'enum' => $this->validateEnum($value, $loc),
            'array' => $this->validateArray($value, $loc),
            'object' => $this->validateObject($value, $loc),
            default => $value,
        };
    }

    /**
     * Validates that `$value` is a string satisfying length and email constraints.
     */
    private function validateString(mixed $value, string $loc): string
    {
        if (!is_string($value)) {
            throw new SchemaException([['path' => $loc, 'message' => 'Expected string']]);
        }
        $len = strlen($value);
        if ($this->min !== null && $len < $this->min) {
            throw new SchemaException([['path' => $loc, 'message' => "Minimum length is {$this->min}"]]);
        }
        if ($this->max !== null && $len > $this->max) {
            throw new SchemaException([['path' => $loc, 'message' => "Maximum length is {$this->max}"]]);
        }
        if ($this->emailCheck && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new SchemaException([['path' => $loc, 'message' => 'Invalid email address']]);
        }
        return $value;
    }

    /**
     * Validates that `$value` is a number satisfying integer, minimum, and maximum constraints.
     */
    private function validateNumber(mixed $value, string $loc): int|float
    {
        if (is_bool($value) || (!is_int($value) && !is_float($value))) {
            throw new SchemaException([['path' => $loc, 'message' => 'Expected number']]);
        }
        if ($this->intOnly && !is_int($value)) {
            throw new SchemaException([['path' => $loc, 'message' => 'Expected integer']]);
        }
        if ($this->min !== null && $value < $this->min) {
            throw new SchemaException([['path' => $loc, 'message' => "Minimum value is {$this->min}"]]);
        }
        if ($this->max !== null && $value > $this->max) {
            throw new SchemaException([['path' => $loc, 'message' => "Maximum value is {$this->max}"]]);
        }
        return $value;
    }

    /**
     * Validates that `$value` is a boolean or boolean string (`'true'`/`'false'`).
     */
    private function validateBoolean(mixed $value, string $loc): bool
    {
        if (is_bool($value)) return $value;
        if ($value === 'true') return true;
        if ($value === 'false') return false;
        throw new SchemaException([['path' => $loc, 'message' => 'Expected boolean']]);
    }

    /**
     * Validates that `$value` strictly matches one of the allowed enum values.
     */
    private function validateEnum(mixed $value, string $loc): mixed
    {
        if (!in_array($value, $this->enumValues, true)) {
            throw new SchemaException([['path' => $loc, 'message' => 'Invalid enum value']]);
        }
        return $value;
    }

    /** @return array<int, mixed> */
    private function validateArray(mixed $value, string $loc): array
    {
        if (!is_array($value)) {
            throw new SchemaException([['path' => $loc, 'message' => 'Expected array']]);
        }
        $out = [];
        $errors = [];
        foreach (array_values($value) as $idx => $item) {
            try {
                $out[] = $this->itemSchema?->parse($item, "{$loc}[{$idx}]");
            } catch (SchemaException $e) {
                array_push($errors, ...$e->errors);
            }
        }
        if ($errors !== []) throw new SchemaException($errors);
        return $out;
    }

    /** @return array<string, mixed> */
    private function validateObject(mixed $value, string $loc): array
    {
        if (!is_array($value)) {
            throw new SchemaException([['path' => $loc, 'message' => 'Expected object']]);
        }
        $out = [];
        $errors = [];
        foreach ($this->shape as $key => $fieldSchema) {
            $fieldPath = $loc === 'root' ? $key : "{$loc}.{$key}";
            try {
                $raw = $value[$key] ?? null;
                $parsed = $fieldSchema->parse($raw, $fieldPath);
                if ($parsed !== null || array_key_exists($key, $value) || $fieldSchema->hasDefault) {
                    $out[$key] = $parsed;
                }
            } catch (SchemaException $e) {
                array_push($errors, ...$e->errors);
            }
        }
        if ($errors !== []) throw new SchemaException($errors);
        return $out;
    }

    /** @return array<string, mixed> */
    public function toJsonSchema(): array
    {
        $out = match ($this->kind) {
            'string' => ['type' => 'string'],
            'number' => ['type' => $this->intOnly ? 'integer' : 'number'],
            'boolean' => ['type' => 'boolean'],
            'enum' => ['enum' => $this->enumValues],
            'array' => ['type' => 'array', 'items' => $this->itemSchema?->toJsonSchema() ?? []],
            'object' => [
                'type' => 'object',
                'properties' => array_map(static fn (Schema $s) => $s->toJsonSchema(), $this->shape),
                'required' => array_values(array_keys(array_filter($this->shape, static fn (Schema $s) => !$s->isOptional))),
            ],
            default => [],
        };
        if ($this->description !== '') {
            $out['description'] = $this->description;
        }
        return $out;
    }
}
