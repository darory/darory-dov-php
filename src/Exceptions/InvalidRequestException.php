<?php

namespace Darory\Dov\Exceptions;

/**
 * DOV refused the data. See errors() for the reason per field.
 */
class InvalidRequestException extends DovException
{
    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return (array) ($this->response['errors'] ?? []);
    }
}
