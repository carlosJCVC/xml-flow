<?php

namespace CarlosVeizaga\XmlFlow;

/**
 * Value object representing a single XML element with optional attributes, nil semantics,
 * and decimal formatting.
 */
class Node
{
    private string $name;
    private string|int|float|null $value = null;
    private array $attributes = [];
    private bool $isNil = false;

    private ?int $decimalPrecision = null;

    private ?\Closure $transformer = null;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    /**
     * Create a standard node. Chain value() and/or attributes() to configure it.
     */
    public static function create(string $name): self
    {
        return new self($name);
    }

    /**
     * Create a nil node that renders as xsi:nil="true". Requires the xsi namespace on the root.
     */
    public static function nil(string $name): self
    {
        $node = new self($name);
        $node->isNil = true;

        return $node;
    }

    /**
     * Set the element value. Accepts strings and numeric types.
     * Use asDecimal() to control decimal serialization precision.
     */
    public function value(string|int|float $value): self
    {
        $this->value = $value;

        return $this;
    }

    /**
     * Format the value as a fixed-point decimal number.
     * Thousands separator is suppressed; decimal point is always '.'.
     * For string values: normalizes to exactly $precision decimal places without
     * float conversion (pad if fewer, truncate if more — caller owns rounding).
     * For int/float values: delegates to number_format().
     */
    public function asDecimal(int $precision = 2): self
    {
        $this->decimalPrecision = $precision;

        return $this;
    }

    /**
     * Apply a custom callable to the value before rendering.
     * Takes full precedence over asDecimal() when both are set.
     * Intended for consumers who manage their own arithmetic (BCMath, GMP, etc.).
     */
    public function transform(callable $transformer): self
    {
        $this->transformer = \Closure::fromCallable($transformer);

        return $this;
    }

    /**
     * Add or overwrite XML attributes. Multiple calls are merged.
     */
    public function attributes(array $attributes): self
    {
        $this->attributes = array_merge($this->attributes, $attributes);

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getValue(): string|int|float|null
    {
        return $this->value;
    }

    /**
     * Return the value as a serialized string, applying any registered formatter.
     * Precedence: transform() → asDecimal() → plain cast.
     */
    public function getFormattedValue(): ?string
    {
        if ($this->value === null) {
            return null;
        }

        if ($this->transformer !== null) {
            return ($this->transformer)($this->value);
        }

        if ($this->decimalPrecision !== null) {
            if (is_string($this->value)) {
                return $this->normalizeStringDecimal($this->value, $this->decimalPrecision);
            }

            return number_format($this->value, $this->decimalPrecision, '.', '');
        }

        return (string) $this->value;
    }

    /**
     * Normalize a decimal string to exactly $precision places without float conversion.
     * Pads with zeros if shorter; truncates if longer. Caller is responsible for rounding.
     */
    private function normalizeStringDecimal(string $value, int $precision): string
    {
        $parts = explode('.', $value, 2);

        if ($precision === 0) {
            return $parts[0];
        }

        $frac = str_pad(substr($parts[1] ?? '', 0, $precision), $precision, '0');

        return $parts[0] . '.' . $frac;
    }

    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function isNil(): bool
    {
        return $this->isNil;
    }
}
