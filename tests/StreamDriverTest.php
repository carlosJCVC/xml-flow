<?php

namespace CarlosVeizaga\XmlFlow\Tests;

use CarlosVeizaga\XmlFlow\DomDriver;
use CarlosVeizaga\XmlFlow\Node;
use CarlosVeizaga\XmlFlow\StreamDriver;
use CarlosVeizaga\XmlFlow\XmlFlow;
use PHPUnit\Framework\TestCase;

class StreamDriverTest extends TestCase
{
    private DomDriver $dom;
    private StreamDriver $stream;

    protected function setUp(): void
    {
        $this->dom = new DomDriver();
        $this->stream = new StreamDriver();
    }

    /**
     * Test that scalar values are correctly rendered as text nodes, with proper escaping of special characters.
     */
    public function test_scalar_values(): void
    {
        $data = ['nitEmisor' => 1234567, 'razonSocial' => 'ACME S.A.', 'activo' => true];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('factura', $data),
            $this->stream->build('factura', $data),
        );
    }

    /**
     * Test that nested associative arrays are rendered as nested XML elements, preserving the hierarchy.
     */
    public function test_nested_associative_array(): void
    {
        $data = [
            'cabecera' => [
                'nitEmisor' => 1234567,
                'razonSocial' => 'ACME S.A.',
                'direccion' => [
                    'calle' => 'Av. Principal',
                    'numero' => 100,
                ],
            ],
        ];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('factura', $data),
            $this->stream->build('factura', $data),
        );
    }

    /**
     * Test that sequential arrays are rendered as repeated XML elements with the same tag, suitable for collections of items.
     */
    public function test_sequential_array_collection(): void
    {
        $data = [
            'detalle' => [
                ['actividadEconomica' => 'Venta', 'cantidad' => 2, 'precioUnitario' => 100],
                ['actividadEconomica' => 'Servicio', 'cantidad' => 1, 'precioUnitario' => 500],
            ],
        ];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('factura', $data),
            $this->stream->build('factura', $data),
        );
    }

    /**
     * Test that Node::nil() correctly produces an element with xsi:nil="true", and that the required xsi namespace is declared on the root element to avoid undeclared prefix errors in XSD validation.
     */
    public function test_node_nil_requires_xsi_namespace(): void
    {
        // xmlns:xsi must be declared on the root — neither driver injects it automatically.
        // Omitting it would produce a document with an undeclared prefix, failing XSD validation.
        $namespaces = ['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'];
        $data = [
            'complemento' => Node::nil('complemento'),
            'codigoExcepcion' => Node::nil('codigoExcepcion'),
        ];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('factura', $data, $namespaces),
            $this->stream->build('factura', $data, $namespaces),
        );
    }

    /**
     * Test that Node instances with both value and attributes are rendered correctly, with proper escaping of special characters in the value and correct formatting of attributes.
     */
    public function test_node_with_value_and_attributes(): void
    {
        $data = [
            'campo' => Node::create('campo')
                ->value('texto con <especiales> & "comillas"')
                ->attributes(['lang' => 'es', 'type' => 'string']),
        ];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('root', $data),
            $this->stream->build('root', $data),
        );
    }

    /**
     * Test that namespaces provided in the $namespaces argument are correctly declared on the root element, and that elements can be rendered using those namespaces when prefixed accordingly.
     * This is important for interoperability with external schemas, such as those from SIAT, which require specific namespaces to be declared on the root element
     */
    public function test_namespaces_on_root(): void
    {
        $namespaces = [
            'xsi' => 'http://www.w3.org/2001/XMLSchema-instance',
            'siat' => 'https://siat.impuestos.gob.bo',
        ];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('facturaElectronica', [], $namespaces),
            $this->stream->build('facturaElectronica', [], $namespaces),
        );
    }

    /**
     * Test that both drivers produce semantically equivalent output when root attributes are provided.
     */
    public function test_root_attributes_parity(): void
    {
        $namespaces = ['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'];
        $rootAttributes = ['xsi:noNamespaceSchemaLocation' => 'facturaElectronica.xsd'];
        $data = ['nitEmisor' => 1234567];

        $this->assertXmlStringEqualsXmlString(
            $this->dom->build('facturaElectronica', $data, $namespaces, $rootAttributes),
            $this->stream->build('facturaElectronica', $data, $namespaces, $rootAttributes),
        );
    }

    /**
     * Test that using the fluent interface with useStreamMode() produces the same XML output as the default mode, ensuring that the StreamDriver is correctly integrated and can be used interchangeably with the DomDriver when building XML documents through XmlFlow.
     */
    public function test_use_stream_mode_fluent_method(): void
    {
        $domXml = XmlFlow::create('factura')
            ->namespaces(['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
            ->body([
                'nitEmisor' => 1234567,
                'complemento' => Node::nil('complemento'),
                'detalle' => [
                    ['cantidad' => 1, 'precio' => 100],
                    ['cantidad' => 2, 'precio' => 200],
                ],
            ])
            ->toXml();

        $streamXml = XmlFlow::create('factura')
            ->useStreamMode()
            ->namespaces(['xsi' => 'http://www.w3.org/2001/XMLSchema-instance'])
            ->body([
                'nitEmisor' => 1234567,
                'complemento' => Node::nil('complemento'),
                'detalle' => [
                    ['cantidad' => 1, 'precio' => 100],
                    ['cantidad' => 2, 'precio' => 200],
                ],
            ])
            ->toXml();

        $this->assertXmlStringEqualsXmlString($domXml, $streamXml);
    }
}
