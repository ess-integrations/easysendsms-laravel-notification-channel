<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

use RuntimeException;

/**
 * Do not include raw HTTP payloads, credentials, recipients or message content.
 * outcome is "rejected" or "unknown"; unknown is never safe to retry blindly.
 */
final class SmsSubmissionException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $outcome,
        public readonly ?int $httpStatus = null,
        public readonly ?int $apiCode = null,
    ) {
        parent::__construct($message, $apiCode ?? 0);
    }
}
