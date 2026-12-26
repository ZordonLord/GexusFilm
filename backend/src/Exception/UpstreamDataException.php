<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Ответ TMDB получен, но содержит некорректные данные.
 * Не считается сбоем доступности для circuit breaker.
 */
class UpstreamDataException extends UpstreamException
{
}
