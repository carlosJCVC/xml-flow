<?php

namespace CarlosVeizaga\XmlFlow\Contracts;

interface XmlDriverInterface
{
    /**
     * @param string $rootName root Node
     * @param array $data Data to be converted to XML, where the keys are the element names and the values can be either strings (for simple elements) or nested arrays (for complex elements with children).
     * @param array $namespaces Namespaces to be included in the XML document, where the key is the prefix and the value is the namespace URI (e.g., ['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
     * @param array $rootAttributes Arbitrary attributes on the root element (e.g., ['xsi:noNamespaceSchemaLocation' => 'schema.xsd'])
     * @return string XML string
     */
    public function build(string $rootName, array $data, array $namespaces = [], array $rootAttributes = []): string;
}
