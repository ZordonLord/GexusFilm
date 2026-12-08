<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ValidationException;
use App\Service\CommentSanitizer;
use PHPUnit\Framework\TestCase;

final class CommentSanitizerTest extends TestCase
{
    private CommentSanitizer $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new CommentSanitizer();
    }

    public function testNormalizesWhitespaceAndRemovesBidiControls(): void
    {
        $text = $this->sanitizer->normalize("  Первая строка\t\r\n\u{202E}вторая строка\u{200B}  ");

        self::assertSame("Первая строка\nвторая строка", $text);
    }

    public function testRejectsEmptyAndOversizedComments(): void
    {
        foreach (['', "   \n\t"] as $body) {
            try {
                $this->sanitizer->prepare($body);
                self::fail('Expected empty comment to be rejected.');
            } catch (ValidationException $exception) {
                self::assertSame('too_short', $exception->details[0]['issue']);
            }
        }

        try {
            $this->sanitizer->prepare(str_repeat('а', CommentSanitizer::MAX_LENGTH + 1));
            self::fail('Expected long comment to be rejected.');
        } catch (ValidationException $exception) {
            self::assertSame('too_long', $exception->details[0]['issue']);
        }
    }

    public function testRejectsLinksEmailsAndPhones(): void
    {
        $bodies = [
            'Смотрите https://example.com',
            'Сайт www.example.com',
            'Пишите example@example.com',
            'Звоните +7 999 123-45-67',
            'Мой телеграм t.me/example',
            'Канал vk.com/example',
        ];

        foreach ($bodies as $body) {
            try {
                $this->sanitizer->prepare($body);
                self::fail('Expected link-like text to be rejected: ' . $body);
            } catch (ValidationException $exception) {
                self::assertSame('links', $exception->details[0]['issue']);
            }
        }
    }

    public function testDetectsProfanityAndLeetBypass(): void
    {
        $bodies = [
            'Ну и хуйня',
            'п.и.з.д.а какая-то',
            'xyй',
            'This is shit',
        ];

        foreach ($bodies as $body) {
            try {
                $this->sanitizer->prepare($body);
                self::fail('Expected profanity to be rejected: ' . $body);
            } catch (ValidationException $exception) {
                self::assertSame('profanity', $exception->details[0]['issue']);
            }
        }
    }

    public function testAllowsOrdinaryWordsThatContainRootLikeSequences(): void
    {
        $bodies = [
            'Классный фильм про мандарина и бляху.',
            'Мне понравилось, 10 из 10.',
            'Отличная режиссура и музыка.',
        ];

        foreach ($bodies as $body) {
            self::assertSame($body, $this->sanitizer->prepare($body));
        }
    }

    public function testRejectsSpamHeuristics(): void
    {
        $bodies = [
            'аааааааааааа',
            'ЭТО ОГРОМНЫЙ ТЕКСТ БЕЗ НУЖНОЙ ПОЛЬЗЫ ДЛЯ ЧИТАТЕЛЯ',
            str_repeat('а', 81),
        ];

        foreach ($bodies as $body) {
            try {
                $this->sanitizer->prepare($body);
                self::fail('Expected spam-like text to be rejected.');
            } catch (ValidationException $exception) {
                self::assertSame('spam', $exception->details[0]['issue']);
            }
        }
    }

    public function testHashIgnoresCaseAndRepeatedSpaces(): void
    {
        self::assertSame(
            $this->sanitizer->hash('Отличный фильм'),
            $this->sanitizer->hash("  отличный   фильм  "),
        );
    }
}
