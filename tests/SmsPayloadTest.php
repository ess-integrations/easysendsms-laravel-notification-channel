<?php

declare(strict_types=1);

namespace EasySendSms\Laravel\Tests;

use EasySendSms\Laravel\SmsMessage;
use EasySendSms\Laravel\SmsPayload;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SmsPayloadTest extends TestCase
{
    #[DataProvider('validMessages')]
    public function test_valid_payload(string $text, string $encoding, string $type): void
    {
        $payload = SmsPayload::build('+12025550123', new SmsMessage($text, encoding: $encoding), 'Notify');
        self::assertSame(['from' => 'Notify', 'to' => '12025550123', 'text' => $text, 'type' => $type], $payload);
    }

    public static function validMessages(): array
    {
        return [
            'plain' => ['Your order is ready.', 'auto', '0'],
            'GSM extension' => ['Price €10 [tax]', 'auto', '0'],
            'GSM symbols' => ['Δ £ @ $ É', 'auto', '0'],
            'Arabic' => ['مرحبا', 'auto', '1'],
            'explicit Unicode' => ['Hello', '1', '1'],
            'GSM limit' => [str_repeat('A', 765), 'auto', '0'],
            'extension limit' => [str_repeat('€', 382), 'auto', '0'],
            'Unicode limit' => [str_repeat('你', 335), 'auto', '1'],
            'surrogate pairs' => [str_repeat('😀', 167), 'auto', '1'],
        ];
    }

    #[DataProvider('invalidMessages')]
    public function test_invalid_message(string $text, string $encoding): void
    {
        $this->expectException(InvalidArgumentException::class);
        SmsPayload::build('12025550123', new SmsMessage($text, encoding: $encoding), 'Notify');
    }

    public static function invalidMessages(): array
    {
        return [
            'empty' => ['', 'auto'],
            'whitespace' => ['   ', 'auto'],
            'invalid UTF8' => ["\xFF", 'auto'],
            'unknown encoding' => ['Hello', '2'],
            'GSM only with Unicode' => ['你好', '0'],
            'GSM too long' => [str_repeat('A', 766), 'auto'],
            'GSM extension too long' => [str_repeat('€', 383), 'auto'],
            'Unicode too long' => [str_repeat('你', 336), 'auto'],
            'surrogate overflow' => [str_repeat('😀', 168), 'auto'],
        ];
    }

    #[DataProvider('invalidRecipients')]
    public function test_invalid_recipient(string $recipient): void
    {
        $this->expectException(InvalidArgumentException::class);
        SmsPayload::build($recipient, SmsMessage::create('Hello'), 'Notify');
    }

    public static function invalidRecipients(): array
    {
        return [[''], ['0012025550123'], ['abc'], ['1202 5550123'], ['12025550123,12025550124'], ['1234567890123456'], ['+012345']];
    }

    public function test_sender_override_is_immutable(): void
    {
        $message = SmsMessage::create('Test');
        $override = $message->from('+12025550123')->encoding('1');
        self::assertNull($message->sender);
        self::assertSame('auto', $message->encoding);
        self::assertSame('+12025550123', SmsPayload::build('12025550123', $override, 'Notify')['from']);
        self::assertSame('1', $override->encoding);
    }

    #[DataProvider('invalidSenders')]
    public function test_invalid_sender(mixed $sender): void
    {
        $this->expectException(InvalidArgumentException::class);
        SmsPayload::build('12025550123', SmsMessage::create('Test'), $sender);
    }

    public static function invalidSenders(): array
    {
        return [[null], [''], ['TooLongSender'], ['+1234567890123456'], ['bad!'], [123]];
    }
}
