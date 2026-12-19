<?php
declare(strict_types=1);
namespace Edaps;

use RuntimeException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;

final class Mail {
    public static function ready(): bool {
        $dsn=(string)\env_value('MAILER_DSN','');
        return $dsn!=='' && !(\env_value('APP_ENV','local')==='production' && str_starts_with($dsn,'null://'));
    }
    public static function send(string $to,string $subject,string $body): void {
        $dsn=(string)\env_value('MAILER_DSN','');
        $from=(string)\env_value('MAIL_FROM','info@marvace.store');
        if (!self::ready() || !filter_var($from,FILTER_VALIDATE_EMAIL) || !filter_var($to,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email delivery is not configured.');
        $message=(new Email())->from($from)->to($to)->subject($subject)->text($body);
        (new Mailer(Transport::fromDsn($dsn)))->send($message);
    }
}
