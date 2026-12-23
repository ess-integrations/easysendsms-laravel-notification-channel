<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

/** Acceptance by the SMS gateway is not a handset delivery confirmation. */
final class SmsReceipt
{
    public function __construct(public readonly string $messageId)
    {
    }
}
