<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ValidationException;

final class PasswordPolicy
{
    public const MAX_BYTES = 1024;
    public const MIN_LENGTH = 8;

    public static function validate(mixed $password): string
    {
        if (!is_string($password) || strlen($password) > self::MAX_BYTES || mb_strlen($password) < self::MIN_LENGTH) {
            throw new ValidationException('Пароль не соответствует требованиям', [
                ['field' => 'password', 'issue' => 'complexity'],
            ]);
        }

        foreach (['/\p{Lu}/u', '/\p{Ll}/u', '/\p{N}/u', '/[\p{P}\p{S}]/u'] as $requirement) {
            if (preg_match($requirement, $password) !== 1) {
                throw new ValidationException('Пароль не соответствует требованиям', [
                    ['field' => 'password', 'issue' => 'complexity'],
                ]);
            }
        }

        return $password;
    }
}
