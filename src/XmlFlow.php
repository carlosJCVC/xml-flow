<?php

namespace CarlosVeizaga\XmlFlow;

use CarlosVeizaga\XmlFlow\Contracts\XmlDriverInterface;
use CarlosVeizaga\XmlFlow\Exceptions\XsdValidationException;
use DOMDocument;

/**
 * Fluent XML builder. Entry point of the library.
 *
 * Usage:
 *   XmlFlow::create('factura')
 *       ->namespaces(['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
 *       ->body(['nitEmisor' => 1234567, 'complemento' => Node::nil('complemento')])
 *       ->validate('/path/to/schema.xsd')
 *       ->toXml();
 */
class XmlFlow
{
    /** XML generation strategy. Defaults to DomDriver (required for XMLDSig signing). */
    private XmlDriverInterface $driver;

    /** Root element name, e.g. "facturaElectronica". */
    private string $rootName;

    /** Namespace declarations for the root element, e.g. ['xsi' => 'http://...']. */
    private array $namespaces = [];

    /** Arbitrary attributes on the root element, e.g. ['xsi:noNamespaceSchemaLocation' => 'schema.xsd']. */
    private array $rootAttributes = [];

    /** Document body as a nested associative/sequential array. */
    private array $data = [];

    public function __construct(string $rootName, ?XmlDriverInterface $driver = null)
    {
        $this->rootName = $rootName;
        $this->driver = $driver ?? new DomDriver();
    }

    /**
     * Named constructor — preferred entry point.
     */
    public static function create(string $rootName): self
    {
        return new self($rootName);
    }

    /**
     * Declare one or more XML namespaces (prefix => URI). Calls are merged.
     */
    public function namespaces(array $namespaces): self
    {
        $this->namespaces = array_merge($this->namespaces, $namespaces);

        return $this;
    }

    /**
     * Set arbitrary attributes on the root element. Calls are merged.
     * Useful for attributes like xsi:noNamespaceSchemaLocation that are not namespace declarations.
     */
    public function attributes(array $attributes): self
    {
        $this->rootAttributes = array_merge($this->rootAttributes, $attributes);

        return $this;
    }

    /**
     * Define the document body. Keys become element names; values can be scalars, nested arrays, sequential arrays, or Node instances.
     */
    public function body(array $data): self
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Switch rendering to the memory-efficient XMLWriter backend.
     * Note: StreamDriver does not support XMLDSig signing.
     */
    public function useStreamMode(): self
    {
        $this->driver = new StreamDriver();

        return $this;
    }

    /**
     * Render the document to an XML string.
     */
    public function toXml(): string
    {
        return $this->driver->build($this->rootName, $this->data, $this->namespaces, $this->rootAttributes);
    }

    /**
     * Validate the generated XML against an XSD schema file.
     * Throws XsdValidationException with a detailed error list on failure.
     * Returns $this to allow chaining before toXml().
     */
    public function validate(string $xsdPath): self
    {
        if (!file_exists($xsdPath)) {
            throw new \InvalidArgumentException("XSD file not found: {$xsdPath}");
        }

        $dom = new DOMDocument();
        $dom->loadXML($this->toXml());

        libxml_use_internal_errors(true);
        $isValid = $dom->schemaValidate($xsdPath);
        $libxmlErrors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (!$isValid) {
            throw new XsdValidationException($libxmlErrors);
        }

        return $this;
    }
}
