<?php

namespace CarlosVeizaga\XmlFlow\Contracts;

use CarlosVeizaga\XmlFlow\Exceptions\SignatureException;

/**
 * Contract for XMLDSig signing implementations.
 *
 * Mirrors XmlDriverInterface: callers depend on this abstraction,
 * not on robrichards/xmlseclibs, so the underlying library can be swapped
 * by providing a new implementation without changing call sites.
 */
interface SignerInterface
{
    /**
     * Sign an XML string and return it with an enveloped <Signature> as the last child of the root element.
     *
     * @param string $xml             XML string to sign (e.g. from XmlFlow::toXml())
     * @param string $certificatePath Absolute path to the .p12 (PKCS#12) certificate file
     * @param string $password        Password protecting the .p12 file
     *
     * @throws SignatureException if the certificate cannot be read, parsed, or the XML is invalid
     */
    public function sign(string $xml, string $certificatePath, string $password): string;
}
