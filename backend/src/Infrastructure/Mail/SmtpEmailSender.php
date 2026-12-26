<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Exception\ServiceUnavailableException;
use App\Service\EmailSenderInterface;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/** @phpstan-type MailConfig array{host: string, port: int, username: string, password: string, encryption: string, from_address: string, from_name: string} */
final class SmtpEmailSender implements EmailSenderInterface
{
    private const LOGO_CID = 'gexusfilm-logo';
    private const LOGO_RELATIVE_PATH = '/gexusfilm-logo-assets/gexusfilm-horizontal-600.png';

    private EmailTemplateRenderer $templates;
    private ?string $logoPath;

    /** @param array<string, mixed> $config */
    public function __construct(
        private array $config,
        ?EmailTemplateRenderer $templates = null,
        ?string $logoPath = null,
        ?string $siteUrl = null,
    ) {
        $siteUrl = rtrim($siteUrl ?? app_url(), '/');
        $resolvedLogoPath = $logoPath ?? dirname(__DIR__, 4) . '/frontend/dist' . self::LOGO_RELATIVE_PATH;
        $this->logoPath = is_file($resolvedLogoPath) ? $resolvedLogoPath : null;
        $logoUrl = $this->logoPath !== null ? 'cid:' . self::LOGO_CID : $siteUrl . self::LOGO_RELATIVE_PATH;
        $this->templates = $templates ?? new EmailTemplateRenderer($siteUrl, $logoUrl);
    }

    public function isAvailable(): bool
    {
        return self::isConfigured($this->config);
    }

    /** @param array<string, mixed> $config */
    public static function isConfigured(array $config): bool
    {
        return trim((string) ($config['host'] ?? '')) !== ''
            && trim((string) ($config['username'] ?? '')) !== ''
            && (string) ($config['password'] ?? '') !== ''
            && filter_var($config['from_address'] ?? '', FILTER_VALIDATE_EMAIL) !== false
            && in_array($config['encryption'] ?? '', ['tls', 'ssl'], true);
    }

    public function sendVerificationCode(string $email, string $code): void
    {
        $this->sendTemplate($email, $this->templates->renderVerificationCode($email, $code));
    }

    public function sendPasswordResetCode(string $email, string $code): void
    {
        $this->sendTemplate($email, $this->templates->renderPasswordResetCode($email, $code));
    }

    public function sendAlreadyRegisteredNotice(string $email): void
    {
        $this->sendTemplate($email, $this->templates->renderAlreadyRegisteredNotice($email));
    }

    /** @param array{subject: string, html: string, text: string} $content */
    private function sendTemplate(string $email, array $content): void
    {
        if (!$this->isAvailable()) {
            throw new ServiceUnavailableException('Email delivery is not configured', 30);
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = (string) $this->config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = (string) $this->config['username'];
            $mail->Password = (string) $this->config['password'];
            $mail->SMTPSecure = $this->config['encryption'] === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = (int) $this->config['port'];
            $mail->Timeout = 5;
            $mail->getSMTPInstance()->Timelimit = 8;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
            $mail->setFrom((string) $this->config['from_address'], (string) $this->config['from_name']);
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->Subject = $content['subject'];
            $mail->Body = $content['html'];
            $mail->AltBody = $content['text'];

            if ($this->logoPath !== null) {
                $mail->addEmbeddedImage(
                    $this->logoPath,
                    self::LOGO_CID,
                    'gexusfilm-logo.png',
                    'base64',
                    'image/png',
                    'inline',
                );
            }

            $mail->send();
        } catch (Throwable $exception) {
            error_log('Email delivery failed: ' . $exception::class);
            throw new ServiceUnavailableException('Email delivery failed', 30);
        }
    }
}
