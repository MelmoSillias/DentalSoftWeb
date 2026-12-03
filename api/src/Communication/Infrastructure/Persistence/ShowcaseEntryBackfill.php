<?php

namespace App\Communication\Infrastructure\Persistence;

/**
 * Copies a legacy showcase row (body + replies JSON) into conversation turns.
 */
final class ShowcaseEntryBackfill
{
    /**
     * @param list<mixed> $replies
     * @return list<array{message_id: int, direction: string, channel: string, body: string, occurred_at: string, sender: string, recipient: string, rfc_message_id: null, in_reply_to: null, external_id: null, delivery: array<string, mixed>|null, user_id: int|null}>
     */
    public static function rows(int $messageId, string $sender, string $body, string $receivedAt, array $replies): array
    {
        $receivedAt = self::sqlDate($receivedAt, $receivedAt);
        $rows = [[
            'message_id' => $messageId,
            'direction' => 'in',
            'channel' => 'email',
            'body' => $body,
            'occurred_at' => $receivedAt,
            'sender' => mb_substr($sender, 0, 255),
            'recipient' => '',
            'rfc_message_id' => null,
            'in_reply_to' => null,
            'external_id' => null,
            'delivery' => null,
            'user_id' => null,
        ]];
        foreach ($replies as $reply) {
            if (!is_array($reply) || !in_array($reply['channel'] ?? '', ['email', 'sms'], true) || !is_string($reply['body'] ?? null)) {
                continue;
            }
            $rows[] = [
                'message_id' => $messageId,
                'direction' => 'out',
                'channel' => $reply['channel'],
                'body' => $reply['body'],
                'occurred_at' => self::sqlDate(is_string($reply['date'] ?? null) ? $reply['date'] : '', $receivedAt),
                'sender' => '',
                'recipient' => mb_substr(is_string($reply['recipient'] ?? null) ? $reply['recipient'] : '', 0, 255),
                'rfc_message_id' => null,
                'in_reply_to' => null,
                'external_id' => null,
                'delivery' => is_array($reply['delivery'] ?? null) ? $reply['delivery'] : null,
                'user_id' => is_int($reply['userId'] ?? null) ? $reply['userId'] : null,
            ];
        }

        return $rows;
    }

    private static function sqlDate(string $value, string $fallback): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) === 1) {
            return $value;
        }
        try {
            return $value === '' ? $fallback : (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return $fallback;
        }
    }
}
