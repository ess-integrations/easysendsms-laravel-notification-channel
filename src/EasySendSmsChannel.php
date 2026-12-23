<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

use Illuminate\Notifications\Notification;
use InvalidArgumentException;

final class EasySendSmsChannel
{
    public function __construct(private readonly SmsClient $client)
    {
    }

    public function send(object $notifiable, Notification $notification): ?SmsReceipt
    {
        $recipient = $notifiable->routeNotificationFor('easysendsms', $notification);
        if ($recipient === null || $recipient === '') {
            return null;
        }
        if (!is_string($recipient)) {
            throw new InvalidArgumentException('The easysendsms route must be a single international phone number string.');
        }
        if (!is_callable([$notification, 'toEasySendSms'])) {
            throw new InvalidArgumentException('The notification must implement toEasySendSms.');
        }
        $message = $notification->toEasySendSms($notifiable);
        if (is_string($message)) {
            $message = SmsMessage::create($message);
        }
        if (!$message instanceof SmsMessage) {
            throw new InvalidArgumentException('toEasySendSms must return a string or SmsMessage.');
        }

        return $this->client->send($recipient, $message);
    }
}
