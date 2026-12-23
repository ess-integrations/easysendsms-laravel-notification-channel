<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

use InvalidArgumentException;

/**
 * Immutable SMS message. Set an explicit encoding only when needed.
 */
final class SmsMessage
{
    public function __construct(
        public readonly string $text,
        public readonly ?string $sender = null,
        public readonly string $encoding = 'auto',
    ) {
        if (!in_array($encoding, ['auto', '0', '1'], true)) {
            throw new InvalidArgumentException('SMS encoding must be auto, 0 (GSM) or 1 (Unicode).');
        }
    }

    public static function create(string $text): self
    {
        return new self($text);
    }

    public function from(string $sender): self
    {
        return new self($this->text, $sender, $this->encoding);
    }

    public function encoding(string $encoding): self
    {
        return new self($this->text, $this->sender, $encoding);
    }
}
