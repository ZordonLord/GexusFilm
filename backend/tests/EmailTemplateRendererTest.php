<?php

declare(strict_types=1);

namespace App\Tests;

use App\Infrastructure\Mail\EmailTemplateRenderer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EmailTemplateRendererTest extends TestCase
{
    private function renderer(?string $logoUrl = 'cid:gexusfilm-logo'): EmailTemplateRenderer
    {
        return new EmailTemplateRenderer('https://gexusfilm.test', $logoUrl);
    }

    public function testVerificationEmailIsBrandedAndHasWorkingLinks(): void
    {
        $content = $this->renderer()->renderVerificationCode('user@example.com', '123456');

        self::assertSame('Код подтверждения GexusFilm', $content['subject']);
        self::assertStringContainsString('lang="ru"', $content['html']);
        self::assertStringContainsString('<meta charset="UTF-8">', $content['html']);
        self::assertStringContainsString('src="cid:gexusfilm-logo"', $content['html']);
        self::assertStringContainsString('alt="GexusFilm"', $content['html']);
        self::assertStringContainsString('width="600"', $content['html']);
        self::assertStringContainsString('background:#070b15', $content['html']);
        self::assertStringContainsString('Подтвердите почту', $content['html']);
        self::assertStringContainsString('123456', $content['html']);
        self::assertStringContainsString('Код действует 10 минут', $content['html']);
        self::assertStringContainsString(
            'href="https://gexusfilm.test/auth?mode=verify&amp;email=user%40example.com"',
            $content['html'],
        );
        self::assertStringContainsString('href="https://gexusfilm.test/movies"', $content['html']);
        self::assertStringContainsString('href="https://gexusfilm.test/tv"', $content['html']);
        self::assertStringContainsString('href="https://gexusfilm.test/privacy"', $content['html']);
        self::assertStringContainsString('href="https://gexusfilm.test/terms"', $content['html']);
        self::assertStringContainsString('href="https://gexusfilm.test/contacts"', $content['html']);
        self::assertStringContainsString('Если кнопка не работает', $content['html']);
        self::assertStringContainsString('Код подтверждения GexusFilm: 123456', $content['html']);

        self::assertStringContainsString('Код подтверждения: 123456', $content['text']);
        self::assertStringContainsString(
            'Подтвердить почту: https://gexusfilm.test/auth?mode=verify&email=user%40example.com',
            $content['text'],
        );
        self::assertStringContainsString('Каталог фильмов: https://gexusfilm.test/movies', $content['text']);
    }

    public function testPasswordResetEmailUsesResetLink(): void
    {
        $content = $this->renderer('https://cdn.example.com/logo.png')->renderPasswordResetCode(
            'reset@example.com',
            '654321',
        );

        self::assertSame('Сброс пароля GexusFilm', $content['subject']);
        self::assertStringContainsString('src="https://cdn.example.com/logo.png"', $content['html']);
        self::assertStringNotContainsString('cid:gexusfilm-logo', $content['html']);
        self::assertStringContainsString('Сброс пароля', $content['html']);
        self::assertStringContainsString('654321', $content['html']);
        self::assertStringContainsString(
            'href="https://gexusfilm.test/auth?mode=reset&amp;email=reset%40example.com"',
            $content['html'],
        );
        self::assertStringContainsString('пароль останется прежним', $content['html']);
        self::assertStringContainsString('654321', $content['text']);
        self::assertStringContainsString('mode=reset&email=reset%40example.com', $content['text']);
    }

    public function testAlreadyRegisteredNoticeHasNoCodeAndTwoAuthLinks(): void
    {
        $content = $this->renderer()->renderAlreadyRegisteredNotice('known@example.com');

        self::assertSame('Вы уже зарегистрированы на GexusFilm', $content['subject']);
        self::assertStringContainsString('Вы уже зарегистрированы', $content['html']);
        self::assertStringContainsString('known@example.com', $content['html']);
        self::assertStringContainsString(
            'href="https://gexusfilm.test/auth?mode=login&amp;email=known%40example.com"',
            $content['html'],
        );
        self::assertStringContainsString(
            'href="https://gexusfilm.test/auth?mode=forgot&amp;email=known%40example.com"',
            $content['html'],
        );
        self::assertStringContainsString('Восстановить пароль', $content['html']);
        self::assertStringNotContainsString('Код подтверждения:', $content['text']);
        self::assertStringContainsString('Войти в аккаунт: https://gexusfilm.test/auth?mode=login&email=known%40example.com', $content['text']);
        self::assertStringContainsString('Восстановить пароль: https://gexusfilm.test/auth?mode=forgot&email=known%40example.com', $content['text']);
    }

    public function testRendererEscapesEmailAndKeepsCodeOutOfLinks(): void
    {
        $email = "bad\"<script>alert(1)</script>@example.com";
        $content = $this->renderer()->renderVerificationCode($email, '111222');

        self::assertStringNotContainsString('<script>alert(1)</script>', $content['html']);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $content['html']);
        self::assertStringContainsString('bad%22%3Cscript%3Ealert%281%29%3C%2Fscript%3E%40example.com', $content['html']);

        preg_match_all('/href="([^"]+)"/', $content['html'], $matches);
        foreach ($matches[1] as $href) {
            self::assertStringNotContainsString('111222', $href);
            self::assertTrue(
                str_starts_with($href, 'https://gexusfilm.test') || str_starts_with($href, 'mailto:'),
                'Unexpected link: ' . $href,
            );
        }
    }

    public function testRejectsInvalidCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->renderer()->renderVerificationCode('user@example.com', '12345');
    }
}
