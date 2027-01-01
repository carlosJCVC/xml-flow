<?php

namespace CarlosVeizaga\XmlFlow\Security;

use CarlosVeizaga\XmlFlow\Contracts\SignerInterface;
use CarlosVeizaga\XmlFlow\Exceptions\SignatureException;
use DOMDocument;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Applies an enveloped XMLDSig RSA-SHA256 signature to an XML string.
 *
 * Complies with W3C XMLDSig (https://www.w3.org/TR/xmldsig-core/) using:
 *   - Canonicalization: inclusive C14N (http://www.w3.org/TR/2001/REC-xml-c14n-20010315)
 *   - Signature algorithm: RSA-SHA256
 *   - Transform: enveloped-signature + C14N
 *
 * Usage:
 *   $signed = XmlSigner::create()->sign($xml, '/path/cert.p12', 'password');
 */
class XmlSigner implements SignerInterface
{
    private function __construct() {}

    /** Named constructor — consistent with XmlFlow::create() and Node::create(). */
    public static function create(): self
    {
        return new self();
    }

    /** Sign the XML and return it with <ds:Signature> inserted as last child of the root element. */
    public function sign(string $xml, string $certificatePath, string $password): string
    {
        $creds = $this->readP12($certificatePath, $password);
        $dom   = $this->parseXml($xml);

        try {
            $this->appendSignature($dom, $creds['pkey'], $creds['cert']);
        } catch (\Exception $e) {
            throw SignatureException::because("XML signing failed: {$e->getMessage()}", $e);
        }

        return $dom->saveXML();
    }

    /**
     * Read and decode a PKCS#12 certificate file.
     * Returns ['pkey' => PEM string, 'cert' => PEM string].
     */
    private function readP12(string $path, string $password): array
    {
        if (!file_exists($path)) {
            throw SignatureException::because("P12 file not found: {$path}");
        }

        $pfx = file_get_contents($path);

        if ($pfx === false) {
            throw SignatureException::because("P12 file could not be read: {$path}");
        }

        $certs = [];

        if (!openssl_pkcs12_read($pfx, $certs, $password)) {
            // openssl_error_string() drains the error queue — capture immediately before any other openssl call
            $detail = openssl_error_string() ?: 'wrong password or corrupt P12';
            throw SignatureException::because("P12 parsing failed: {$detail}");
        }

        return $certs;
    }

    /**
     * Parse an XML string into a DOMDocument ready for signing.
     *
     * preserveWhiteSpace = false is critical: whitespace text nodes alter the C14N digest,
     * causing verification to fail even though the signature node is structurally present.
     */
    private function parseXml(string $xml): DOMDocument
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput       = false;

        libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (!$loaded) {
            $detail = !empty($errors) ? trim($errors[0]->message) : 'unknown parse error';
            throw SignatureException::because("Invalid XML input: {$detail}");
        }

        return $dom;
    }

    /**
     * Build and insert the <ds:Signature> node into the DOM tree.
     *
     * Transform order is mandatory per XMLDSig spec:
     *   1. enveloped-signature — removes <Signature> before computing the digest (avoids circular dependency)
     *   2. C14N               — canonicalizes the remainder into a deterministic byte string
     *
     * The signature is placed in the document before SignedInfo is signed: inclusive C14N of
     * SignedInfo includes the namespaces it inherits there (SIAT roots declare xmlns:xsi), so a
     * value computed on the detached node fails every verifier (SIN 921).
     *
     * The <ds:Signature> node declares xmlns:ds itself (the root does not), as SIAT validators expect.
     */
    private function appendSignature(DOMDocument $dom, string $privateKeyPem, string $certificatePem): void
    {
        $dsig = new XMLSecurityDSig('ds');
        $dsig->setCanonicalMethod(XMLSecurityDSig::C14N);

        $dsig->addReference(
            $dom,
            XMLSecurityDSig::SHA256,
            [
                'http://www.w3.org/2000/09/xmldsig#enveloped-signature',
                XMLSecurityDSig::C14N,
            ],
            ['force_uri' => true]
        );

        $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
        $key->loadKey($privateKeyPem, false, false);

        $dsig->sign($key, $dom->documentElement);
        $dsig->add509Cert($certificatePem, true, false);
    }
}
