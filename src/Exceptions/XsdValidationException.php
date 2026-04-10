<?php

namespace CarlosVeizaga\XmlFlow\Exceptions;

use LibXMLError;
use RuntimeException;

class XsdValidationException extends RuntimeException
{
    /** @var LibXMLError[] */
    private array $errors;

    /** @param LibXMLError[] $errors */
    public function __construct(array $errors)
    {
        $this->errors = $errors;

        $messages = array_map(
            fn(LibXMLError $e) => sprintf('[line %d] %s', $e->line, trim($e->message)),
            $errors
        );

        parent::__construct("XSD validation failed:\n" . implode("\n", $messages));
    }

    /** @return LibXMLError[] */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
