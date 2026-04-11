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
     */
    public function asDecimal(int $precision = 2): self
    {
        $this->decimalPrecision = $precision;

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
     * Falls back to a plain string cast when no formatter is set.
     */
    public function getFormattedValue(): ?string
    {
        if ($this->value === null) {
            return null;
        }

        if ($this->decimalPrecision !== null) {
            return number_format((float) $this->value, $this->decimalPrecision, '.', '');
        }

        return (string) $this->value;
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
