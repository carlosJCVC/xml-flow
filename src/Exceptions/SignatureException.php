<?php

namespace CarlosVeizaga\XmlFlow\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when XMLDSig signing fails.
 *
 * Use the named constructor for expressive throw sites:
 *   throw SignatureException::because('P12 file not found', $previous);
 */
class SignatureException extends RuntimeException
{
    /** @param Throwable|null $previous Underlying OpenSSL or DOM error, preserved for debugging. */
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
