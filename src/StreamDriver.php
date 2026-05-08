<?php

namespace CarlosVeizaga\XmlFlow;

use CarlosVeizaga\XmlFlow\Contracts\XmlDriverInterface;
use XMLWriter;

/**
 * Memory-efficient XML driver backed by PHP's XMLWriter extension.
 *
 * Writes the document serially to an in-memory buffer, keeping RAM usage
 * O(1) regardless of document size — suitable for large-batch generation.
 *
 * Trade-off: unlike DomDriver, this driver does not retain a DOM tree after
 * build(), so it cannot be used with XMLDSig digital signing. Use DomDriver
 * (the default) whenever XMLDSig is required.
 *
 * Namespace responsibility: neither this driver nor DomDriver injects
 * xmlns:xsi automatically. The caller must pass ['xsi' => '...'] in the
 * $namespaces argument whenever Node::nil() is used; omitting it produces
 * an XML document with an undeclared prefix that will fail schema validation.
 */
class StreamDriver implements XmlDriverInterface
{
    private XMLWriter $writer;

    /**
     * Build and return the XML string using a streaming XMLWriter.
     * No indentation is applied, preserving hash-ability of the output.
     */
    public function build(string $rootName, array $data, array $namespaces = [], array $rootAttributes = []): string
    {
        $this->writer = new XMLWriter();
        $this->writer->openMemory();
        $this->writer->setIndent(false);
        $this->writer->startDocument('1.0', 'UTF-8');

        $this->writer->startElement($rootName);

        foreach ($rootAttributes as $name => $value) {
            $this->writer->writeAttribute($name, $value);
        }

        foreach ($namespaces as $prefix => $uri) {
            $this->writer->writeAttribute("xmlns:{$prefix}", $uri);
        }

        $this->appendNodes($data);

        $this->writer->endElement();
        $this->writer->endDocument();

        // true flushes the internal buffer after returning, preventing
        // accumulation if the instance were ever reused across build() calls.
        return $this->writer->outputMemory(true);
    }

    /**
     * Recursively convert an array into XMLWriter output.
     */
    private function appendNodes(array $data): void
    {
        foreach ($data as $key => $value) {
            if ($value instanceof Node) {
                $this->renderNode($value);
                continue;
            }

            if (is_array($value) && $this->isSequential($value)) {
                foreach ($value as $item) {
                    $this->writer->startElement($key);
                    $this->appendNodes($item);
                    $this->writer->endElement();
                }
                continue;
            }

            if (is_array($value)) {
                $this->writer->startElement($key);
                $this->appendNodes($value);
                $this->writer->endElement();
                continue;
            }

            $this->writer->writeElement($key, (string) $value);
        }
    }

    /**
     * Render a Node value object: handles xsi:nil, custom attributes, and text value.
     * Attributes must be written before text content in XMLWriter.
     */
    private function renderNode(Node $node): void
    {
        $this->writer->startElement($node->getName());

        if ($node->isNil()) {
            $this->writer->writeAttribute('xsi:nil', 'true');
        }

        foreach ($node->getAttributes() as $attr => $val) {
            $this->writer->writeAttribute($attr, $val);
        }

        if (!$node->isNil() && $node->getFormattedValue() !== null) {
            $this->writer->text($node->getFormattedValue());
        }

        $this->writer->endElement();
    }

    /**
     * Returns true only for non-empty arrays with consecutive integer keys starting at 0.
     */
    private function isSequential(array $arr): bool
    {
        return $arr !== [] && array_keys($arr) === range(0, count($arr) - 1);
    }
}
