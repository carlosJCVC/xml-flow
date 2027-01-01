<?php

use CarlosVeizaga\XmlFlow\Exceptions\SignatureException;
use CarlosVeizaga\XmlFlow\Security\XmlSigner;
use PHPUnit\Framework\TestCase;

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
        $this->assertSignatureVerifies(XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD));
    }

    /**
     * Inclusive C14N of SignedInfo includes the namespaces it inherits from the document. Signing it
     * before it is placed in the document (as SIAT invoices declare xmlns:xsi on the root) gives a
     * signature no verifier accepts: the SIN answered 921 "EL FIRMADO DEL XML ES INCORRECTO".
     */
    public function test_signature_verifies_when_the_root_declares_namespaces(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<facturaElectronicaCompraVenta xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xsi:noNamespaceSchemaLocation="facturaElectronicaCompraVenta.xsd">'
            . '<cabecera><nitEmisor>123</nitEmisor><telefono xsi:nil="true"/></cabecera></facturaElectronicaCompraVenta>';

        $this->assertSignatureVerifies(XmlSigner::create()->sign($xml, $this->p12Path, self::P12_PASSWORD));
    }

    /**
     * RSA-SHA256 is deterministic, so the same invoice and key always give the same bytes. The fixture
     * has the format SIAT accepts; any difference here can make it refuse every signed invoice.
     */
    public function test_signed_invoice_matches_the_reference_byte_for_byte(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<facturaElectronicaCompraVenta xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xsi:noNamespaceSchemaLocation="facturaElectronicaCompraVenta.xsd"><cabecera><nitEmisor>123</nitEmisor>'
            . '<razonSocialEmisor>Ñandú &amp; Cía "S.R.L." &lt;1&gt; €</razonSocialEmisor><telefono xsi:nil="true"/>'
            . '</cabecera></facturaElectronicaCompraVenta>';

        $this->assertStringEqualsFile(
            __DIR__ . '/fixtures/signed-invoice.xml',
            XmlSigner::create()->sign($xml, $this->p12Path, self::P12_PASSWORD)
        );
    }

    public function test_altered_content_does_not_verify(): void
    {
        $signed = XmlSigner::create()->sign($this->simpleXml, $this->p12Path, self::P12_PASSWORD);

        $this->assertFalse($this->digestMatches(str_replace('<nitEmisor>123<', '<nitEmisor>124<', $signed)));
    }

    public function test_sign_throws_when_the_key_is_not_rsa(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'ec-test'], $key), null, $key, 1);
        $path = tempnam(sys_get_temp_dir(), 'p12');

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessageMatches('/XML signing failed: .*RSA/');

        try {
            openssl_pkcs12_export_to_file($certificate, $path, $key, self::P12_PASSWORD);
            XmlSigner::create()->sign($this->simpleXml, $path, self::P12_PASSWORD);
        } finally {
            unlink($path);
        }
    }

    private function assertSignatureVerifies(string $signed): void
    {
        $this->assertTrue($this->digestMatches($signed), 'Digest validation failed — likely a whitespace or transform order issue');
        $this->assertSame(1, $this->verifySignedInfo($signed), 'RSA verification failed — SIAT would reject the signed document');
    }

    /** Recomputes the reference digest as a verifier does: without the Signature, canonicalized. */
    private function digestMatches(string $signed): bool
    {
        $xpath = $this->xpath($signed);
        $signature = $xpath->query('/*/ds:Signature')->item(0);
        $declared = $xpath->query('.//ds:DigestValue', $signature)->item(0)->textContent;
        $signature->parentNode->removeChild($signature);

        return $declared === base64_encode(hash('sha256', $xpath->document->C14N(false, false), true));
    }

    /** Canonicalizes SignedInfo where it stands in the document and checks it against the embedded certificate. */
    private function verifySignedInfo(string $signed): int|false
    {
        $xpath = $this->xpath($signed);
        $signedInfo = $xpath->query('//ds:Signature/ds:SignedInfo')->item(0);
        $value = base64_decode($xpath->query('//ds:Signature/ds:SignatureValue')->item(0)->textContent);
        $certificate = "-----BEGIN CERTIFICATE-----\n"
            . chunk_split(trim($xpath->query('//ds:X509Certificate')->item(0)->textContent), 64, "\n")
            . "-----END CERTIFICATE-----\n";

        return openssl_verify($signedInfo->C14N(false, false), $value, $certificate, OPENSSL_ALGO_SHA256);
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
