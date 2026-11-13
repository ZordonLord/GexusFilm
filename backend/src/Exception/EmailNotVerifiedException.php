<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

final class EmailNotVerifiedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Подтвердите адрес электронной почты кодом из письма');
    }
}
