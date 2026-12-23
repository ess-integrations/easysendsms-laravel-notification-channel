<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

use InvalidArgumentException;

final class SmsPayload
{
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const GSM_EXT = "^{}\\[~]|€\f";

    /** @return array{from: string, to: string, text: string, type: string} */
    public static function build(string $recipient, SmsMessage $message, mixed $defaultSender): array
    {
        $number = trim($recipient);
        if (str_starts_with($number, '+')) {
            $number = substr($number, 1);
        }
        if (!preg_match('/^[1-9][0-9]{0,14}$/D', $number)) {
            throw new InvalidArgumentException('Use a single international number with country code and digits only (optional leading +).');
        }

        $sender = $message->sender ?? $defaultSender;
        if (!is_string($sender)) {
            throw new InvalidArgumentException('Configure an easysendsms sender ID.');
        }
        $sender = trim($sender);
        if (!preg_match('/^(?:\+?[0-9]{1,15}|(?=[A-Za-z0-9 ]*[A-Za-z])[A-Za-z0-9 ]{1,11})$/D', $sender)) {
            throw new InvalidArgumentException('Sender must be 1–11 alphanumeric characters or up to 15 digits (optional leading +).');
        }

        $text = $message->text;
        if (trim($text) === '' || !mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('SMS text must be non-empty valid UTF-8.');
        }
        $gsmUnits = self::gsmUnits($text);
        $type = $message->encoding === 'auto' ? ($gsmUnits === null ? '1' : '0') : $message->encoding;
        if ($type === '0' && $gsmUnits === null) {
            throw new InvalidArgumentException('The message contains non-GSM characters; use Unicode encoding.');
        }

        // Five concatenated SMS parts: 153 GSM septets or 67 UTF-16 code units each.
        // A surrogate pair uses two units and must not be treated as one character.
        $units = $type === '0' ? $gsmUnits : intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
        if ($units > ($type === '0' ? 765 : 335)) {
            throw new InvalidArgumentException('SMS text exceeds the five-part message limit.');
        }

        return ['from' => $sender, 'to' => $number, 'text' => $text, 'type' => $type];
    }

    private static function gsmUnits(string $text): ?int
    {
        $units = 0;
        foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
            if (str_contains(self::GSM, $character)) {
                $units++;
            } elseif (str_contains(self::GSM_EXT, $character)) {
                $units += 2;
            } else {
                return null;
            }
        }

        return $units;
    }
}
