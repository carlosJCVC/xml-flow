<?php

namespace CarlosVeizaga\XmlFlow;

use CarlosVeizaga\XmlFlow\Contracts\XmlDriverInterface;
use DOMDocument;
use DOMElement;

/**
 * Default XML driver backed by PHP's DOMDocument.
 *
 * A fresh DOMDocument is created on every build() call, making the driver
 * safe to reuse. The built DOM is kept in $dom after each call so it can
 * be handed to an XMLDSig signer without re-parsing the XML string.
 */
class DomDriver implements XmlDriverInterface
{
    private DOMDocument $dom;

    public function __construct(
        private readonly string $version = '1.0',
        private readonly string $encoding = 'UTF-8',
    ) {}

    /**
     * Build and return the XML string. Reinitializes the DOM on every call.
     */
    public function build(string $rootName, array $data, array $namespaces = [], array $rootAttributes = []): string
    {
        $this->dom = new DOMDocument($this->version, $this->encoding);
        $this->dom->formatOutput = true;

        $root = $this->dom->createElement($rootName);

        foreach ($rootAttributes as $name => $value) {
            $root->setAttribute($name, $value);
        }

        foreach ($namespaces as $prefix => $uri) {
            $root->setAttribute("xmlns:{$prefix}", $uri);
        }

        $this->appendNodes($root, $data);
        $this->dom->appendChild($root);

        return $this->dom->saveXML();
    }

    /**
     * Expose the last built DOM tree.
     * Intended for XMLDSig digital signing, which requires node-level access.
     */
    public function getDom(): DOMDocument
    {
        return $this->dom;
    }

    /**
     * Recursively convert an array into DOM child nodes.
     *
     * Three value types are handled:
     *   - Node instance      ------ custom element (nil, attributes, value)
     *   - Sequential array   ------ repeated elements sharing the same tag (line-item collections)
     *   - Associative array  ------ nested element with children
     *   - Scalar             ------ simple text element
     */
    private function appendNodes(DOMElement $parent, array $data): void
    {
        foreach ($data as $key => $value) {
            if ($value instanceof Node) {
                $this->renderNode($parent, $value);
                continue;
            }

            if (is_array($value) && $this->isSequential($value)) {
                foreach ($value as $item) {
                    $child = $this->dom->createElement($key);
                    $this->appendNodes($child, $item);
                    $parent->appendChild($child);
                }
                continue;
            }

            if (is_array($value)) {
                $child = $this->dom->createElement($key);
                $this->appendNodes($child, $value);
                $parent->appendChild($child);
                continue;
            }

            $parent->appendChild(
                $this->dom->createElement($key, htmlspecialchars((string) $value))
            );
        }
    }

    /**
     * Render a Node value object: handles xsi:nil, custom attributes, and text value.
     */
    private function renderNode(DOMElement $parent, Node $node): void
    {
        $element = $this->dom->createElement($node->getName());

        if ($node->isNil()) {
            $element->setAttribute('xsi:nil', 'true');
        } elseif ($node->getFormattedValue() !== null) {
            $element->nodeValue = htmlspecialchars($node->getFormattedValue());
        }

        foreach ($node->getAttributes() as $attr => $val) {
            $element->setAttribute($attr, $val);
        }

        $parent->appendChild($element);
    }

    /**
     * Returns true only for non-empty arrays with consecutive integer keys starting at 0.
     */
    private function isSequential(array $arr): bool
    {
        return $arr !== [] && array_keys($arr) === range(0, count($arr) - 1);
    }
}
