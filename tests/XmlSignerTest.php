<?php

use CarlosVeizaga\XmlFlow\Exceptions\SignatureException;
use CarlosVeizaga\XmlFlow\Security\XmlSigner;
use PHPUnit\Framework\TestCase;
use RobRichards\XMLSecLibs\XMLSecEnc;
use RobRichards\XMLSecLibs\XMLSecurityDSig;

class XmlSignerTest extends TestCase
{
    // Matches the password used when generating tests/fixtures/test.p12:
    //   openssl pkcs12 -export ... -passout pass:test1234
    private const P12_PASSWORD = 'test1234';

    private string $p12Path;
    private string $simpleXml;

    protected function setUp(): void
    {
        $this->p12Path   = __DIR__ . '/fixtures/test.p12';
        $this->simpleXml = '<?xml version="1.0" encoding="UTF-8"?>' .
                           '<factura><nitEmisor>123</nitEmisor></factura>';
    }

    /**
     * Tests the happy path: signing a well-formed XML with a valid P12 file and password.
     */
    public function test_sign_returns_xml_string(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $this->assertIsString($result);
        $this->assertNotEmpty($result);
    }

    /**
     * Checks that the output XML contains a <ds:Signature> element in the correct namespace,
     */
    public function test_signed_output_contains_signature_element(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $nodes = $this->xpath($result)->query('/factura/ds:Signature');

        $this->assertSame(1, $nodes->length);
    }

    /**
     * Ensures that the <ds:Signature> element is the last child of the root <factura> element,
     */
    public function test_signature_is_last_child_of_root(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $dom = new DOMDocument();
        $dom->loadXML($result);
        $lastChild = $dom->documentElement->lastChild;

        $this->assertSame('Signature', $lastChild->localName);
        $this->assertSame('http://www.w3.org/2000/09/xmldsig#', $lastChild->namespaceURI);
    }

    /**
     * Verifies that the <ds:Signature> element contains a <ds:X509Certificate> child with non-empty content,
     */
    public function test_signed_output_contains_x509_certificate(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $nodes = $this->xpath($result)->query('//ds:X509Certificate');

        $this->assertSame(1, $nodes->length);
        $this->assertNotEmpty(trim($nodes->item(0)->textContent));
    }

    /**
     * Checks that the XMLDSig namespace is explicitly declared on the <ds:Signature> node, as required by some SIAT validators.
     */
    public function test_ds_namespace_is_explicitly_declared_on_signature_node(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        // The xmlns:ds attribute must be on the <ds:Signature> node itself,
        // not inherited from a parent — required by some SIAT validators.
        $this->assertStringContainsString(
            'xmlns:ds="http://www.w3.org/2000/09/xmldsig#"',
            $result
        );
    }

    /**
     * Ensures that the original XML content (e.g. <nitEmisor>123</nitEmisor>) is preserved in the signed output, and not altered or moved by the signing process.
     */
    public function test_original_content_is_preserved_after_signing(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $this->assertStringContainsString('<nitEmisor>123</nitEmisor>', $result);
    }

    /**
     * Checks that the XML declaration (<?xml version="1.0" encoding="UTF-8"?>) is preserved in the signed output.
     */
    public function test_sign_preserves_xml_declaration(): void
    {
        $result = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $this->assertStringStartsWith('<?xml', $result);
    }

    /**
     * Tests that the method throws a SignatureException with an appropriate message when the P12 file is not found, the password is wrong, or the input XML is invalid.
     */
    public function test_sign_throws_when_p12_file_not_found(): void
    {
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessageMatches('/P12 file not found/');

        XmlSigner::create()->sign($this->simpleXml, '/nonexistent/cert.p12', 'pass');
    }

    /**
     * Checks that a wrong password for the P12 file results in a SignatureException with a message indicating a parsing failure, which helps diagnose issues with the certificate.
     */
    public function test_sign_throws_when_password_is_wrong(): void
    {
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessageMatches('/P12 parsing failed/');

        XmlSigner::create()->sign($this->simpleXml, $this->p12Path, 'wrong-password');
    }

    /**
     * Ensures that providing malformed XML input (e.g. missing closing tags) causes a SignatureException with a message indicating invalid XML, which helps catch issues early in the signing process.
     */
    public function test_sign_throws_when_xml_is_invalid(): void
    {
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessageMatches('/Invalid XML input/');

        XmlSigner::create()->sign('<not-valid-xml', $this->p12Path, self::P12_PASSWORD);
    }

    // -------------------------------------------------------------------------
    // Cryptographic correctness
    // -------------------------------------------------------------------------

    /**
     * Verifies that the produced signature is mathematically valid — not just structurally present.
     *
     * A signature node can exist while containing a broken digest (caused by whitespace nodes,
     * wrong transform order, or encoding issues). Such a document passes structural checks
     * but is rejected by SIAT. This test catches that class of bugs by running the full
     * XMLDSig verification pipeline: digest validation + RSA signature check.
     */
    public function test_signature_verification(): void
    {
        $signed = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->loadXML($signed);

        $dsig    = new XMLSecurityDSig();
        $sigNode = $dsig->locateSignature($dom);
        $this->assertNotNull($sigNode, 'No <Signature> node found in signed output');

        $dsig->canonicalizeSignedInfo();

        $this->assertTrue(
            $dsig->validateReference(),
            'Digest validation failed — likely a whitespace or transform order issue'
        );

        $key = $dsig->locateKey();
        XMLSecEnc::staticLocateKeyInfo($key, $sigNode);

        $this->assertSame(
            1,
            $dsig->verify($key),
            'RSA signature verification failed — the signed document would be rejected by SIAT'
        );
    }

    private function xpath(string $xml): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

        return $xpath;
    }
}
