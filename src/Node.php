<?php

namespace CarlosVeizaga\XmlFlow;

/**
 * Value object representing a single XML element with optional attributes or nil semantics.
 */
class Node
{
    private string $name;
    private ?string $value = null;
    private array $attributes = [];
    private bool $isNil = false;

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
     * Set the text content of the element.
     */
    public function value(string $value): self
    {
        $this->value = $value;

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

    public function getValue(): ?string
    {
        return $this->value;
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
