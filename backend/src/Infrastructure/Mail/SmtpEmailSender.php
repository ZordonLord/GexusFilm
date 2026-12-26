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
    /** @param array<string, mixed> $config */
    public function __construct(private array $config)
    {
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
        $this->sendCode(
            $email,
            'Код подтверждения GexusFilm',
            "Ваш код подтверждения: {$code}\n\nКод действует 10 минут. Если вы не создавали аккаунт, проигнорируйте это письмо.",
        );
    }

    public function sendPasswordResetCode(string $email, string $code): void
    {
        $this->sendCode(
            $email,
            'Сброс пароля GexusFilm',
            "Код для сброса пароля: {$code}\n\nКод действует 10 минут. Если вы не запрашивали сброс, проигнорируйте это письмо.",
        );
    }

    public function sendAlreadyRegisteredNotice(string $email): void
    {
        $this->sendCode(
            $email,
            'Вы уже зарегистрированы на GexusFilm',
            "Этот адрес уже зарегистрирован на GexusFilm.\n\nВы можете войти в систему, используя пароль, указанный при регистрации. Если вы не помните пароль, восстановите его на странице входа. Если вы не пытались зарегистрироваться, проигнорируйте это письмо.",
        );
    }

    private function sendCode(string $email, string $subject, string $body): void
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
            $mail->setFrom((string) $this->config['from_address'], (string) $this->config['from_name']);
            $mail->addAddress($email);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->send();
        } catch (Throwable $exception) {
            error_log('Email delivery failed: ' . $exception::class);
            throw new ServiceUnavailableException('Email delivery failed', 30);
        }
    }
}
