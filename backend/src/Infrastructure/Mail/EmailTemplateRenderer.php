<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use InvalidArgumentException;

/**
 * Рендерит HTML- и plain-text-версии транзакционных писем GexusFilm.
 * Вёрстка табличная, со inline-стилями — для совместимости с почтовыми клиентами.
 */
final class EmailTemplateRenderer
{
    private const DEFAULT_LOGO_PATH = '/gexusfilm-logo-assets/gexusfilm-horizontal-600.png';

    private string $siteUrl;
    private string $logoUrl;

    public function __construct(?string $siteUrl = null, ?string $logoUrl = null)
    {
        $this->siteUrl = rtrim($siteUrl ?? app_url(), '/');
        $this->logoUrl = $logoUrl ?? ($this->siteUrl . self::DEFAULT_LOGO_PATH);
    }

    /** @return array{subject: string, html: string, text: string} */
    public function renderVerificationCode(string $email, string $code): array
    {
        $this->assertCode($code);
        $email = $this->normalizeEmail($email);

        return $this->build(
            subject: 'Код подтверждения GexusFilm',
            preheader: 'Код подтверждения GexusFilm: ' . $code . '. Действует 10 минут.',
            eyebrow: 'Подтверждение почты',
            heading: 'Подтвердите почту',
            intro: 'Спасибо за регистрацию в GexusFilm. Введите код ниже, чтобы подтвердить адрес почты '
                . 'и завершить создание аккаунта.',
            email: $email,
            code: $code,
            codeNote: 'Код действует 10 минут и используется один раз.',
            ctaLabel: 'Подтвердить почту',
            ctaUrl: $this->authUrl('verify', $email),
            secondaryCta: null,
            notice: 'Если вы не создавали аккаунт, просто проигнорируйте это письмо.',
            footerReason: 'Вы получили это письмо, потому что запросили подтверждение адреса на GexusFilm.',
        );
    }

    /** @return array{subject: string, html: string, text: string} */
    public function renderPasswordResetCode(string $email, string $code): array
    {
        $this->assertCode($code);
        $email = $this->normalizeEmail($email);

        return $this->build(
            subject: 'Сброс пароля GexusFilm',
            preheader: 'Код для сброса пароля GexusFilm: ' . $code . '. Действует 10 минут.',
            eyebrow: 'Восстановление доступа',
            heading: 'Сброс пароля',
            intro: 'Мы получили запрос на сброс пароля в GexusFilm. Введите код ниже и задайте новый пароль.',
            email: $email,
            code: $code,
            codeNote: 'Код действует 10 минут и используется один раз.',
            ctaLabel: 'Задать новый пароль',
            ctaUrl: $this->authUrl('reset', $email),
            secondaryCta: null,
            notice: 'Если вы не запрашивали сброс пароля, просто проигнорируйте это письмо — пароль останется прежним.',
            footerReason: 'Вы получили это письмо, потому что запросили сброс пароля на GexusFilm.',
        );
    }

    /** @return array{subject: string, html: string, text: string} */
    public function renderAlreadyRegisteredNotice(string $email): array
    {
        $email = $this->normalizeEmail($email);

        return $this->build(
            subject: 'Вы уже зарегистрированы на GexusFilm',
            preheader: 'Этот адрес уже зарегистрирован на GexusFilm. Войдите в аккаунт или восстановите пароль.',
            eyebrow: 'Регистрация',
            heading: 'Вы уже зарегистрированы',
            intro: 'Адрес ' . $email . ' уже используется в GexusFilm. Если это вы — войдите в аккаунт. '
                . 'Если вы забыли пароль, восстановите его.',
            email: $email,
            code: null,
            codeNote: null,
            ctaLabel: 'Войти в аккаунт',
            ctaUrl: $this->authUrl('login', $email),
            secondaryCta: [
                'label' => 'Восстановить пароль',
                'url' => $this->authUrl('forgot', $email),
            ],
            notice: 'Если вы не пытались зарегистрироваться, просто проигнорируйте это письмо.',
            footerReason: 'Вы получили это письмо, потому что кто-то попытался зарегистрировать этот адрес на GexusFilm.',
        );
    }

    /**
     * @param array{label: string, url: string}|null $secondaryCta
     * @return array{subject: string, html: string, text: string}
     */
    private function build(
        string $subject,
        string $preheader,
        string $eyebrow,
        string $heading,
        string $intro,
        string $email,
        ?string $code,
        ?string $codeNote,
        string $ctaLabel,
        string $ctaUrl,
        ?array $secondaryCta,
        string $notice,
        string $footerReason,
    ): array {
        return [
            'subject' => $subject,
            'html' => $this->renderHtml(
                $subject,
                $preheader,
                $eyebrow,
                $heading,
                $intro,
                $email,
                $code,
                $codeNote,
                $ctaLabel,
                $ctaUrl,
                $secondaryCta,
                $notice,
                $footerReason,
            ),
            'text' => $this->renderText(
                $heading,
                $intro,
                $email,
                $code,
                $codeNote,
                $ctaLabel,
                $ctaUrl,
                $secondaryCta,
                $notice,
                $footerReason,
            ),
        ];
    }

    private function renderHtml(
        string $subject,
        string $preheader,
        string $eyebrow,
        string $heading,
        string $intro,
        string $email,
        ?string $code,
        ?string $codeNote,
        string $ctaLabel,
        string $ctaUrl,
        ?array $secondaryCta,
        string $notice,
        string $footerReason,
    ): string {
        $e = fn (string $value): string => $this->escape($value);
        $logoUrl = $e($this->logoUrl);
        $siteUrl = $e($this->siteUrl);
        $ctaUrlEscaped = $e($ctaUrl);
        $emailEscaped = $email;
        $year = date('Y');

        $codeBlock = '';
        if ($code !== null) {
            $codeBlock = '<tr><td align="center" style="padding:4px 0 22px;">'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
                . '<tr><td align="center" bgcolor="#0b1120" style="padding:22px 16px; background:#0b1120; '
                . 'border:1px solid #243049; border-radius:14px;">'
                . '<span style="display:inline-block; padding-left:12px; font-family:\'Courier New\',Courier,monospace; '
                . 'font-size:38px; line-height:1.1; font-weight:700; letter-spacing:12px; color:#00d5ff;">'
                . $e($code) . '</span>'
                . '</td></tr></table>'
                . ($codeNote !== null
                    ? '<p style="margin:10px 0 0; font-family:Inter,Arial,sans-serif; font-size:12px; '
                        . 'line-height:1.5; color:#9aa7bf;">' . $e($codeNote) . '</p>'
                    : '')
                . '</td></tr>';
        }

        $secondaryCtaHtml = '';
        if ($secondaryCta !== null) {
            $secondaryCtaHtml = '<tr><td style="padding:0 0 18px;">'
                . '<a href="' . $e($secondaryCta['url']) . '" target="_blank" '
                . 'style="font-family:Inter,Arial,sans-serif; font-size:14px; font-weight:600; '
                . 'line-height:1.5; color:#5fe5ff; text-decoration:underline;">'
                . $e($secondaryCta['label']) . '</a>'
                . '</td></tr>';
        }

        return '<!DOCTYPE html>'
            . '<html lang="ru" xmlns="http://www.w3.org/1999/xhtml">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="color-scheme" content="dark light">'
            . '<meta name="supported-color-schemes" content="dark light">'
            . '<title>' . $e($subject) . '</title>'
            . '<style>'
            . 'body{margin:0;padding:0;background:#070b15;}'
            . 'img{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;}'
            . 'table{border-collapse:collapse;}'
            . '@media (max-width:620px){'
            . '.email-shell{width:100%!important;}'
            . '.email-px{padding-left:20px!important;padding-right:20px!important;}'
            . '.email-h1{font-size:25px!important;line-height:1.25!important;}'
            . '.email-code{font-size:30px!important;letter-spacing:8px!important;}'
            . '}'
            . '</style>'
            . '</head>'
            . '<body style="margin:0; padding:0; background:#070b15; color:#f4f6fb;">'
            . '<div style="display:none; max-height:0; max-width:0; opacity:0; overflow:hidden; '
            . 'mso-hide:all; font-size:1px; line-height:1px; color:#070b15;">' . $e($preheader) . '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" '
            . 'bgcolor="#070b15" style="width:100%; background:#070b15;">'
            . '<tr><td align="center" style="padding:32px 12px;">'
            . '<table role="presentation" class="email-shell" width="600" cellpadding="0" cellspacing="0" '
            . 'border="0" bgcolor="#111827" style="width:600px; max-width:600px; background:#111827; '
            . 'border:1px solid #243049; border-radius:18px; overflow:hidden;">'
            . '<tr><td height="4" bgcolor="#00d5ff" style="height:4px; line-height:4px; font-size:0; '
            . 'background:#00d5ff;">&nbsp;</td></tr>'
            . '<tr><td class="email-px" style="padding:26px 36px 18px; background:#0b1120; '
            . 'border-bottom:1px solid #243049;">'
            . '<a href="' . $siteUrl . '" target="_blank" style="text-decoration:none;">'
            . '<img src="' . $logoUrl . '" width="200" height="64" alt="GexusFilm" '
            . 'style="display:block; width:200px; max-width:100%; height:auto; border:0;">'
            . '</a>'
            . '</td></tr>'
            . '<tr><td class="email-px" style="padding:32px 36px 6px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
            . '<tr><td style="padding:0 0 10px; font-family:Montserrat,Arial,Helvetica,sans-serif; '
            . 'font-size:11px; font-weight:700; letter-spacing:2px; text-transform:uppercase; color:#00d5ff;">'
            . $e($eyebrow) . '</td></tr>'
            . '<tr><td class="email-h1" style="padding:0 0 14px; font-family:Montserrat,Arial,Helvetica,sans-serif; '
            . 'font-size:30px; line-height:1.2; font-weight:700; color:#f4f6fb;">' . $e($heading) . '</td></tr>'
            . '<tr><td style="padding:0 0 22px; font-family:Inter,Arial,Helvetica,sans-serif; font-size:15px; '
            . 'line-height:1.65; color:#d7deea;">' . $e($intro) . '</td></tr>'
            . $codeBlock
            . '<tr><td align="center" style="padding:2px 0 18px;">'
            . '<table role="presentation" cellpadding="0" cellspacing="0" border="0">'
            . '<tr><td align="center" bgcolor="#00d5ff" style="border-radius:10px;">'
            . '<a href="' . $ctaUrlEscaped . '" target="_blank" '
            . 'style="display:inline-block; padding:14px 30px; font-family:Montserrat,Arial,Helvetica,sans-serif; '
            . 'font-size:15px; line-height:1.2; font-weight:700; color:#090e1a; text-decoration:none; '
            . 'border-radius:10px;">' . $e($ctaLabel) . '</a>'
            . '</td></tr></table>'
            . '</td></tr>'
            . '<tr><td style="padding:0 0 18px; font-family:Inter,Arial,Helvetica,sans-serif; font-size:12px; '
            . 'line-height:1.55; color:#9aa7bf;">'
            . 'Если кнопка не работает, скопируйте ссылку в браузер:<br>'
            . '<a href="' . $ctaUrlEscaped . '" target="_blank" style="color:#5fe5ff; '
            . 'word-break:break-all;">' . $ctaUrlEscaped . '</a></td></tr>'
            . $secondaryCtaHtml
            . '<tr><td style="padding:0 0 26px; font-family:Inter,Arial,Helvetica,sans-serif; font-size:13px; '
            . 'line-height:1.55; color:#9aa7bf;">' . $e($notice) . '</td></tr>'
            . '</table>'
            . '</td></tr>'
            . '<tr><td class="email-px" style="padding:0 36px 30px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
            . '<tr>'
            . '<td width="50%" style="padding-right:8px;">'
            . '<a href="' . $e($this->url('/movies')) . '" target="_blank" '
            . 'style="display:block; padding:12px 14px; background:#0b1120; border:1px solid #243049; '
            . 'border-radius:10px; font-family:Montserrat,Arial,Helvetica,sans-serif; font-size:13px; '
            . 'font-weight:600; color:#f4f6fb; text-decoration:none; white-space:nowrap;">Фильмы →</a>'
            . '</td><td width="50%" style="padding-left:8px;">'
            . '<a href="' . $e($this->url('/tv')) . '" target="_blank" '
            . 'style="display:block; padding:12px 14px; background:#0b1120; border:1px solid #243049; '
            . 'border-radius:10px; font-family:Montserrat,Arial,Helvetica,sans-serif; font-size:13px; '
            . 'font-weight:600; color:#f4f6fb; text-decoration:none; white-space:nowrap;">Сериалы →</a>'
            . '</td>'
            . '</tr></table>'
            . '</td></tr>'
            . '<tr><td class="email-px" style="padding:22px 36px 28px; background:#0b1120; '
            . 'border-top:1px solid #243049; font-family:Inter,Arial,Helvetica,sans-serif; font-size:12px; '
            . 'line-height:1.6; color:#9aa7bf;">'
            . '<p style="margin:0 0 10px; color:#9aa7bf;">' . $e($footerReason) . '</p>'
            . '<p style="margin:0 0 12px; color:#9aa7bf;">Письмо отправлено на '
            . '<a href="mailto:' . $e($emailEscaped) . '" style="color:#5fe5ff;">' . $e($emailEscaped) . '</a>. '
            . 'Это служебное письмо GexusFilm.</p>'
            . '<p style="margin:0 0 14px;">'
            . '<a href="' . $e($this->url('/privacy')) . '" target="_blank" style="color:#5fe5ff; '
            . 'text-decoration:underline;">Политика конфиденциальности</a> · '
            . '<a href="' . $e($this->url('/terms')) . '" target="_blank" style="color:#5fe5ff; '
            . 'text-decoration:underline;">Пользовательское соглашение</a> · '
            . '<a href="' . $e($this->url('/contacts')) . '" target="_blank" style="color:#5fe5ff; '
            . 'text-decoration:underline;">Контакты</a>'
            . '</p>'
            . '<p style="margin:0; color:#6f7c93;">© ' . $year . ' GexusFilm</p>'
            . '</td></tr>'
            . '</table>'
            . '</td></tr></table>'
            . '</body></html>';
    }

    /** @param array{label: string, url: string}|null $secondaryCta */
    private function renderText(
        string $heading,
        string $intro,
        string $email,
        ?string $code,
        ?string $codeNote,
        string $ctaLabel,
        string $ctaUrl,
        ?array $secondaryCta,
        string $notice,
        string $footerReason,
    ): string {
        $lines = ['GexusFilm', '', $heading, '', $intro];

        if ($code !== null) {
            $lines[] = '';
            $lines[] = 'Код подтверждения: ' . $code;
            if ($codeNote !== null) {
                $lines[] = $codeNote;
            }
        }

        $lines[] = '';
        $lines[] = $ctaLabel . ': ' . $ctaUrl;
        if ($secondaryCta !== null) {
            $lines[] = $secondaryCta['label'] . ': ' . $secondaryCta['url'];
        }
        $lines[] = '';
        $lines[] = $notice;
        $lines[] = '';
        $lines[] = 'Каталог фильмов: ' . $this->url('/movies');
        $lines[] = 'Сериалы: ' . $this->url('/tv');
        $lines[] = '';
        $lines[] = $footerReason;
        $lines[] = 'Письмо отправлено на ' . $email . '. Это служебное письмо GexusFilm.';
        $lines[] = 'Политика конфиденциальности: ' . $this->url('/privacy');
        $lines[] = 'Пользовательское соглашение: ' . $this->url('/terms');
        $lines[] = 'Контакты: ' . $this->url('/contacts');
        $lines[] = '© ' . date('Y') . ' GexusFilm';

        return implode("\n", $lines) . "\n";
    }

    private function assertCode(string $code): void
    {
        if (preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            throw new InvalidArgumentException('Email code must contain exactly 6 digits.');
        }
    }

    private function normalizeEmail(string $email): string
    {
        return trim(str_replace(["\r", "\n"], '', $email));
    }

    private function authUrl(string $step, string $email): string
    {
        return $this->url('/auth') . '?mode=' . rawurlencode($step) . '&email=' . rawurlencode($email);
    }

    private function url(string $path): string
    {
        return $this->siteUrl . $path;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
