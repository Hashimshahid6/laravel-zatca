<?php

declare(strict_types=1);

namespace Hashim\Zatca\Api;

use RuntimeException;

class FatooraException extends RuntimeException
{
    /** @param array<mixed> $response decoded response body, including validationResults when ZATCA sends them */
    public function __construct(string $message, public readonly int $status = 0, public readonly array $response = [])
    {
        parent::__construct($message, $status);
    }
}
