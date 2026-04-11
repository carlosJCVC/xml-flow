<?php

use CarlosVeizaga\XmlFlow\Node;
use PHPUnit\Framework\TestCase;

class NodeTest extends TestCase
{
    /**
     * Test that the create() factory method returns a Node instance with the correct name and default properties.
     */
    public function test_create_returns_node_with_correct_name(): void
    {
        $node = Node::create('complemento');

        $this->assertSame('complemento', $node->getName());
        $this->assertNull($node->getValue());
        $this->assertFalse($node->isNil());
        $this->assertEmpty($node->getAttributes());
    }

    /**
     * Test that the nil() factory method returns a Node instance with the isNil flag set to true and the correct name.
     */
    public function test_nil_factory_sets_is_nil_flag(): void
    {
        $node = Node::nil('complemento');

        $this->assertTrue($node->isNil());
        $this->assertSame('complemento', $node->getName());
    }

    /**
     * Test that the value() method sets the node's value and returns the Node instance for chaining.
     */
    public function test_value_sets_node_value(): void
    {
        $node = Node::create('campo')->value('texto');

        $this->assertSame('texto', $node->getValue());
        $this->assertFalse($node->isNil());
    }

    /**
     * Test that the attributes() method sets the node's attributes and returns the Node instance for chaining.
     */
    public function test_attributes_are_stored_and_merged(): void
    {
        $node = Node::create('campo')
            ->attributes(['type' => 'text'])
            ->attributes(['lang' => 'es']);

        $this->assertSame(['type' => 'text', 'lang' => 'es'], $node->getAttributes());
    }

    /**
     * Test that if the same attribute is set multiple times, the last value overwrites the previous one.
     */
    public function test_later_attribute_overwrites_earlier_one(): void
    {
        $node = Node::create('campo')
            ->attributes(['type' => 'text'])
            ->attributes(['type' => 'number']);

        $this->assertSame('number', $node->getAttributes()['type']);
    }

    /**
     * Test that asDecimal() formats an integer value with the given precision,
     * using '.' as the decimal separator and no thousands separator.
     */
    public function test_node_formats_decimal_correctly(): void
    {
        $node = Node::create('amount')->value(150)->asDecimal(2);

        $this->assertSame('150.00', $node->getFormattedValue());
    }

    /**
     * Test that asDecimal() respects a custom precision and formats float values correctly.
     */
    public function test_node_formats_decimal_with_custom_precision(): void
    {
        $node = Node::create('amount')->value(150.5)->asDecimal(4);

        $this->assertSame('150.5000', $node->getFormattedValue());
    }

    /**
     * Test that asDecimal() produces correct XML output when rendered through XmlFlow.
     */
    public function test_node_formats_decimal_renders_in_xml(): void
    {
        $xml = \CarlosVeizaga\XmlFlow\XmlFlow::create('invoice')
            ->body([
                'total' => Node::create('total')->value(150)->asDecimal(2),
            ])
            ->toXml();

        $this->assertStringContainsString('<total>150.00</total>', $xml);
    }
}
