<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use InvalidArgumentException;

final class SmsClient
{
    public const ENDPOINT = 'https://restapi.easysendsms.app/v1/rest/sms/send';

    private const REJECTION_CODES = [4001, 4002, 4003, 4004, 4005, 4006, 4007, 4010, 4011, 4012, 4013, 4014, 4015, 4016, 4017];

    public function __construct(
        private readonly Factory $http,
        private readonly Repository $config,
    ) {
    }

    public function send(string $recipient, SmsMessage $message): SmsReceipt
    {
        $payload = SmsPayload::build($recipient, $message, $this->config->get('easysendsms.sender'));
        $key = $this->config->get('easysendsms.api_key');
        if (!is_string($key) || trim($key) === '' || preg_match('/[\x00-\x1F\x7F]/', $key)) {
            throw new InvalidArgumentException('Configure a valid easysendsms REST API key.');
        }

        $timeout = $this->config->get('easysendsms.timeout', 15);
        $connectTimeout = $this->config->get('easysendsms.connect_timeout', 5);
        if (!is_int($timeout) || !is_int($connectTimeout) || $timeout < 1 || $timeout > 60 || $connectTimeout < 1 || $connectTimeout > $timeout) {
            throw new InvalidArgumentException('Invalid easysendsms HTTP timeout configuration.');
        }

        try {
            // No automatic retries: a request that times out may have been accepted.
            // Do not follow redirects; API credentials must stay on the fixed HTTPS endpoint.
            $response = $this->http->asJson()
                ->acceptJson()
                ->withHeaders(['apikey' => trim($key)])
                ->withOptions(['allow_redirects' => false, 'verify' => true])
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post(self::ENDPOINT, $payload);
        } catch (ConnectionException) {
            // Do not chain the transport exception (may contain sensitive metadata).
            throw new SmsSubmissionException('SMS submission connection failed; acceptance is unknown.', 'unknown');
        }

        $status = $response->status();
        $data = $response->json();
        $code = is_array($data) ? self::apiCode($data['error'] ?? null) : null;
        if (!$response->successful() || (is_array($data) && array_key_exists('error', $data))) {
            // Only documented rejection codes (including error envelopes on 2xx)
            // and explicit rate-limit responses establish rejection. A timeout or
            // an unexpected response may have occurred after the gateway accepted it.
            $outcome = ($status < 500 && (in_array($code, self::REJECTION_CODES, true) || ($status === 429 && $code === null)))
                ? 'rejected' : 'unknown';
            throw new SmsSubmissionException(
                $code === null ? "SMS API returned HTTP {$status}." : "SMS API reported error {$code}.",
                $outcome,
                $status,
                $code,
            );
        }

        $ids = is_array($data) ? ($data['messageIds'] ?? null) : null;
        if (!is_array($data) || ($data['status'] ?? null) !== 'OK' || !is_array($ids) || !array_is_list($ids) || count($ids) !== 1 || !is_string($ids[0])) {
            throw new SmsSubmissionException('SMS API response was unexpected; acceptance is unknown.', 'unknown', $status);
        }

        if (preg_match('/^ERR:\s*([0-9]{3,5})$/D', $ids[0], $match)) {
            $code = (int) $match[1];
            $outcome = in_array($code, self::REJECTION_CODES, true)
                ? 'rejected' : 'unknown';
            throw new SmsSubmissionException("SMS API reported error {$code}.", $outcome, $status, $code);
        }

        // Documented receipt prefix, with a nonempty bounded opaque identifier.
        // Treat unknown response formats as indeterminate, never as success.
        if (!preg_match('/^OK:\s*([A-Za-z0-9._:-]{1,128})$/D', $ids[0], $match)) {
            throw new SmsSubmissionException('SMS API response did not contain a valid receipt; acceptance is unknown.', 'unknown', $status);
        }

        return new SmsReceipt($match[1]);
    }

    private static function apiCode(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[0-9]{3,5}$/D', (string) $value)
            ? (int) $value : null;
    }
}
