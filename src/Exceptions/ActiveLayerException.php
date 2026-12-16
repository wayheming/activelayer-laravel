<?php

namespace ActiveLayer\Laravel\Exceptions;

use RuntimeException;
use Throwable;

class ActiveLayerException extends RuntimeException
{
    public static function requestFailed(string $reason, ?Throwable $previous = null): self
    {
        return new self('The ActiveLayer API request failed: '.$reason, 0, $previous);
    }

    public static function invalidType(string $type): self
    {
        return new self(sprintf(
            'Invalid ActiveLayer submission type [%s]. Use one of: form, comment, user_registration, review.',
            $type,
        ));
    }
}
