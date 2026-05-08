<?php

use CarlosVeizaga\XmlFlow\Exceptions\XsdValidationException;
use CarlosVeizaga\XmlFlow\Node;
use CarlosVeizaga\XmlFlow\XmlFlow;
use PHPUnit\Framework\TestCase;

class XmlFlowTest extends TestCase
{
    /**
     * Test that the generated XML contains the XML declaration and the correct root element.
     */
    public function test_to_xml_contains_xml_declaration_and_root(): void
    {
        $xml = XmlFlow::create('factura')->body([])->toXml();

        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        $this->assertStringContainsString('<factura', $xml);
    }

    /**
     * Test that namespaces are correctly added as attributes on the root element.
     */
    public function test_namespaces_are_added_as_attributes_on_root(): void
    {
        $xml = XmlFlow::create('factura')
            ->namespaces(['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
            ->body([])
            ->toXml();

        $this->assertStringContainsString(
            'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"',
            $xml
        );
    }

    /**
     * Test that multiple namespaces can be declared and are all present in the generated XML.
     */
    public function test_multiple_namespaces_are_all_declared(): void
    {
        $xml = XmlFlow::create('root')
            ->namespaces([
                'xsi' => 'http://www.w3.org/2001/XMLSchema-instance',
                'ds'  => 'http://www.w3.org/2000/09/xmldsig#',
            ])
            ->body([])
            ->toXml();

        $this->assertStringContainsString('xmlns:xsi=', $xml);
        $this->assertStringContainsString('xmlns:ds=', $xml);
    }

    /**
     * Test that scalar values in the body array are rendered as child elements with the correct text content.
     */
    public function test_scalar_values_become_child_elements(): void
    {
        $xml = XmlFlow::create('factura')
            ->body(['nitEmisor' => 1234567, 'razonSocial' => 'ACME S.A.'])
            ->toXml();

        $this->assertStringContainsString('<nitEmisor>1234567</nitEmisor>', $xml);
        $this->assertStringContainsString('<razonSocial>ACME S.A.</razonSocial>', $xml);
    }

    /**
     * Test that special characters in values are properly escaped in the generated XML.
     */
    public function test_special_characters_in_values_are_escaped(): void
    {
        $xml = XmlFlow::create('root')
            ->body(['campo' => 'Tom & Jerry <Bros>'])
            ->toXml();

        $this->assertStringContainsString('Tom &amp; Jerry &lt;Bros&gt;', $xml);
    }

    /**
     * Test that associative arrays in the body are rendered as nested elements with the correct structure.
     */
    public function test_associative_array_becomes_nested_element(): void
    {
        $xml = XmlFlow::create('factura')
            ->body([
                'cabecera' => [
                    'nitEmisor' => 1234567,
                ],
            ])
            ->toXml();

        $this->assertStringContainsString('<cabecera>', $xml);
        $this->assertStringContainsString('<nitEmisor>1234567</nitEmisor>', $xml);
        $this->assertStringContainsString('</cabecera>', $xml);
    }

    /**
     * Test that sequential arrays in the body are rendered as repeated elements with the correct structure.
     */
    public function test_sequential_array_repeats_parent_tag(): void
    {
        $xml = XmlFlow::create('factura')
            ->body([
                'detalle' => [
                    ['actividadEconomica' => 'Venta', 'cantidad' => 2],
                    ['actividadEconomica' => 'Servicio', 'cantidad' => 1],
                ],
            ])
            ->toXml();

        $this->assertSame(2, substr_count($xml, '<detalle>'));
        $this->assertStringContainsString('<actividadEconomica>Venta</actividadEconomica>', $xml);
        $this->assertStringContainsString('<actividadEconomica>Servicio</actividadEconomica>', $xml);
    }

    /**
     * Test that using Node::nil() creates an element with the xsi:nil="true" attribute in the generated XML.
     */
    public function test_nil_node_renders_xsi_nil_attribute(): void
    {
        $xml = XmlFlow::create('factura')
            ->namespaces(['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
            ->body(['complemento' => Node::nil('complemento')])
            ->toXml();

        $this->assertStringContainsString('<complemento xsi:nil="true"', $xml);
    }

    /**
     * Test that using Node::create()->value() creates an element with the specified text content in the generated XML.
     */
    public function test_node_with_value_renders_text_content(): void
    {
        $xml = XmlFlow::create('root')
            ->body(['campo' => Node::create('campo')->value('hola')])
            ->toXml();

        $this->assertStringContainsString('<campo>hola</campo>', $xml);
    }

    /**
     * Test that using Node::create()->attributes() creates an element with the specified attributes in the generated XML.
     */
    public function test_node_with_custom_attributes_renders_them(): void
    {
        $xml = XmlFlow::create('root')
            ->body([
                'campo' => Node::create('campo')
                    ->value('texto')
                    ->attributes(['lang' => 'es', 'type' => 'string']),
            ])
            ->toXml();

        $this->assertStringContainsString('lang="es"', $xml);
        $this->assertStringContainsString('type="string"', $xml);
    }

    /**
     * Test that a single root attribute is rendered on the root element.
     */
    public function test_root_attribute_is_rendered_on_root_element(): void
    {
        $xml = XmlFlow::create('factura')
            ->attributes(['version' => '1.0'])
            ->body([])
            ->toXml();

        $this->assertStringContainsString('version="1.0"', $xml);
    }

    /**
     * Test that multiple root attributes are all rendered on the root element.
     */
    public function test_multiple_root_attributes_are_all_rendered(): void
    {
        $xml = XmlFlow::create('factura')
            ->attributes(['version' => '1.0', 'encoding' => 'UTF-8'])
            ->body([])
            ->toXml();

        $this->assertStringContainsString('version="1.0"', $xml);
        $this->assertStringContainsString('encoding="UTF-8"', $xml);
    }

    /**
     * Test that successive calls to attributes() are merged, not overwritten.
     */
    public function test_attributes_calls_are_merged(): void
    {
        $xml = XmlFlow::create('factura')
            ->attributes(['version' => '1.0'])
            ->attributes(['encoding' => 'UTF-8'])
            ->body([])
            ->toXml();

        $this->assertStringContainsString('version="1.0"', $xml);
        $this->assertStringContainsString('encoding="UTF-8"', $xml);
    }

    /**
     * Test the SIAT use case: xsi:noNamespaceSchemaLocation combined with the xsi namespace declaration.
     */
    public function test_root_attributes_with_namespaces_siat_use_case(): void
    {
        $xml = XmlFlow::create('facturaElectronica')
            ->namespaces(['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
            ->attributes(['xsi:noNamespaceSchemaLocation' => 'facturaElectronica.xsd'])
            ->body([])
            ->toXml();

        $this->assertStringContainsString('xsi:noNamespaceSchemaLocation="facturaElectronica.xsd"', $xml);
        $this->assertStringContainsString('xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"', $xml);
    }

    /**
     * Test that attributes() returns $this for fluent chaining.
     */
    public function test_attributes_returns_self_for_chaining(): void
    {
        $flow = XmlFlow::create('factura');

        $this->assertSame($flow, $flow->attributes(['version' => '1.0']));
    }

    /**
     * Test that the validate() method does not throw an exception for valid XML against the provided XSD schema.
     */
    public function test_validate_passes_for_valid_xml(): void
    {
        $xsd = __DIR__ . '/fixtures/simple.xsd';

        // Should not throw
        XmlFlow::create('factura')
            ->body(['nitEmisor' => 12345, 'razonSocial' => 'ACME'])
            ->validate($xsd);

        $this->addToAssertionCount(1);
    }

    /**
     * Test that the validate() method throws an XsdValidationException for invalid XML against the provided XSD schema.
     */
    public function test_validate_throws_for_invalid_xml(): void
    {
        $xsd = __DIR__ . '/fixtures/simple.xsd';
        $this->expectException(XsdValidationException::class);

        XmlFlow::create('factura')
            ->body(['nitEmisor' => 12345]) // missing required razonSocial
            ->validate($xsd);
    }

    /**
     * Test that the XsdValidationException contains the validation errors and a message indicating that validation failed.
     */
    public function test_validate_exception_contains_error_details(): void
    {
        try {
            $xsd = __DIR__ . '/fixtures/simple.xsd';
            XmlFlow::create('factura')
                ->body(['nitEmisor' => 12345])
                ->validate($xsd);

            $this->fail('Expected XsdValidationException');
        } catch (XsdValidationException $e) {
            $this->assertNotEmpty($e->getErrors());
            $this->assertStringContainsString('XSD validation failed', $e->getMessage());
        }
    }

    /**
     * Test that the validate() method throws an InvalidArgumentException if the specified XSD file does not exist.
     */
    public function test_validate_throws_for_missing_xsd_file(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('XSD file not found');

        XmlFlow::create('factura')->body([])->validate('/nonexistent/schema.xsd');
    }

    /**
     * Test that the validate() method returns the XmlFlow instance for chaining after successful validation.
     */
    public function test_validate_returns_self_for_chaining(): void
    {
        $xsd = __DIR__ . '/fixtures/simple.xsd';

        $flow = XmlFlow::create('factura')
            ->body(['nitEmisor' => 12345, 'razonSocial' => 'ACME']);

        $this->assertSame($flow, $flow->validate($xsd));
    }
}
