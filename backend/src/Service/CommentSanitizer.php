<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ValidationException;

/**
 * Нормализует и проверяет пользовательский комментарий.
 *
 * Храним только plain text: HTML не исполняется, ссылки и мат отклоняются
 * до записи в БД, чтобы не зависеть от клиентской фильтрации.
 */
final class CommentSanitizer
{
    public const MAX_LENGTH = 1500;
    private const MAX_NEWLINES = 20;
    private const MAX_TOKEN_LENGTH = 80;
    private const MIN_LETTERS_FOR_CAPS_CHECK = 20;

    private const PROFANITY_PATTERNS = [
        '/ху[йяеё]/u',
        '/хуил/u',
        '/пизд/u',
        '/бля[дт]/u',
        '/блят/u',
        '/еба[лтн]/u',
        '/ебал/u',
        '/ебан/u',
        '/ебуч/u',
        '/(?:за|на|отъ|у)еб/u',
        '/долбоеб/u',
        '/мудак/u',
        '/мудил/u',
        '/сука/u',
        '/суки/u',
        '/сучар/u',
        '/гандон/u',
        '/гондон/u',
        '/шлюх/u',
        '/мраз/u',
        '/пидор/u',
        '/пидар/u',
        '/педик/u',
    ];

    private const ENGLISH_PROFANITY = '/fuck|shit|bitch|asshole|cunt|whore|nigger|faggot/u';

    public function normalize(string $raw): string
    {
        if (class_exists('\Normalizer')) {
            $normalized = \Normalizer::normalize($raw, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                $raw = $normalized;
            }
        }

        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $raw);
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $text) ?? '';
        $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u', '', $text) ?? '';
        $text = preg_replace('/ {2,}/u', ' ', $text) ?? '';
        $text = preg_replace('/ +\n/u', "\n", $text) ?? '';
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? '';

        return trim($text);
    }

    public function prepare(string $raw): string
    {
        if (strlen($raw) > self::MAX_LENGTH * 4) {
            $this->reject('too_long', 'Комментарий длиннее ' . self::MAX_LENGTH . ' символов.');
        }

        $text = $this->normalize($raw);

        if ($text === '') {
            $this->reject('too_short', 'Напишите комментарий.');
        }

        if (mb_strlen($text) > self::MAX_LENGTH) {
            $this->reject('too_long', 'Комментарий длиннее ' . self::MAX_LENGTH . ' символов.');
        }

        if ($this->hasLinks($text)) {
            $this->reject('links', 'Ссылки, email и телефоны в комментариях запрещены.');
        }

        if ($this->hasProfanity($text)) {
            $this->reject('profanity', 'Уберите нецензурную лексику.');
        }

        if ($this->looksLikeSpam($text)) {
            $this->reject('spam', 'Комментарий похож на спам. Переформулируйте текст.');
        }

        return $text;
    }

    public function hash(string $normalizedText): string
    {
        $collapsed = trim(mb_strtolower(preg_replace('/\s+/u', ' ', $normalizedText) ?? $normalizedText));

        return hash('sha256', $collapsed);
    }

    public function hasLinks(string $text): bool
    {
        $patterns = [
            '/https?:\/\//iu',
            '/(?:^|[^\p{L}\p{N}])(?:www\.|hxxp|t\.me|vk\.com|instagram\.com|youtube\.com|youtu\.be)/iu',
            '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/iu',
            '/(?:[a-z0-9](?:[a-z0-9\-]{0,62})\.)+(?:ru|com|net|org|io|me|tv|info|biz|xyz|site|online|club|app|dev|ai|co|su|рф)(?:\b|\/)/iu',
            '/(?:^|\s)@[a-z0-9_]{3,}/iu',
            '/\+?\d[\d\s()\-]{9,}/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    public function hasProfanity(string $text): bool
    {
        $lower = mb_strtolower($text);
        $cyrillic = $this->compact(strtr($lower, [
            '0' => 'о', '3' => 'з', '4' => 'ч', '6' => 'б', '@' => 'а', '$' => 'с', '1' => 'и',
            'x' => 'х', 'y' => 'у', 'o' => 'о', 'e' => 'е', 'a' => 'а', 'c' => 'с', 'p' => 'р',
            'k' => 'к', 'b' => 'в', 'h' => 'н', 'm' => 'м', 't' => 'т', 'ё' => 'е',
        ]));
        $latin = $this->compact(strtr($lower, [
            '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's',
        ]));

        foreach (self::PROFANITY_PATTERNS as $pattern) {
            if (preg_match($pattern, $cyrillic) === 1) {
                return true;
            }
        }

        return preg_match(self::ENGLISH_PROFANITY, $latin) === 1;
    }

    public function looksLikeSpam(string $text): bool
    {
        if (preg_match('/(.)\1{9,}/u', $text) === 1) {
            return true;
        }

        if (substr_count($text, "\n") > self::MAX_NEWLINES) {
            return true;
        }

        if (preg_match('/\S{' . (self::MAX_TOKEN_LENGTH + 1) . ',}/u', $text) === 1) {
            return true;
        }

        $letters = preg_match_all('/\p{L}/u', $text);
        if ($letters >= self::MIN_LETTERS_FOR_CAPS_CHECK) {
            $uppercase = preg_match_all('/\p{Lu}/u', $text);
            if ($uppercase / $letters > 0.7) {
                return true;
            }
        }

        return false;
    }

    private function compact(string $text): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $text) ?? '';
    }

    private function reject(string $issue, string $message): never
    {
        throw new ValidationException($message, [
            ['field' => 'body', 'issue' => $issue],
        ]);
    }
}
