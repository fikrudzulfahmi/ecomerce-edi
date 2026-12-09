<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class TelegramConfig
{
    private const KEY_ENABLED = 'telegram_enabled';

    private const KEY_TOKEN = 'telegram_bot_token';

    private const KEY_CHAT_IDS = 'telegram_admin_chat_ids';

    private const KEY_WEBHOOK_SECRET = 'telegram_webhook_secret';

    public static function isEnabled(): bool
    {
        $raw = self::getRaw(self::KEY_ENABLED);
        if ($raw === null || $raw === '') {
            return true;
        }

        return in_array(strtolower($raw), ['1', 'true', 'yes', 'on'], true);
    }

    public static function botToken(): string
    {
        $encrypted = self::getRaw(self::KEY_TOKEN);
        if (is_string($encrypted) && $encrypted !== '') {
            $decrypted = self::decrypt($encrypted);
            if ($decrypted !== '') {
                return $decrypted;
            }
        }

        return (string) config('telegram.bot_token', '');
    }

    public static function maskedToken(): string
    {
        $token = self::botToken();
        if ($token === '') {
            return '';
        }

        $len = strlen($token);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }

        $colon = strpos($token, ':');
        if ($colon !== false && $colon > 0 && $colon < $len - 6) {
            $prefix = substr($token, 0, $colon + 1);
            $suffix = substr($token, -4);

            return $prefix.'•••••'.$suffix;
        }

        return substr($token, 0, 4).'•••••'.substr($token, -4);
    }

    /**
     * @return list<string>
     */
    public static function adminChatIds(): array
    {
        $raw = self::getRaw(self::KEY_CHAT_IDS);
        if ($raw !== null) {
            return self::parseChatIds($raw);
        }

        return array_values(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            (array) config('telegram.admin_chat_ids', []),
        ), static fn (string $id): bool => $id !== ''));
    }

    public static function webhookSecret(): string
    {
        $encrypted = self::getRaw(self::KEY_WEBHOOK_SECRET);
        if (is_string($encrypted) && $encrypted !== '') {
            $decrypted = self::decrypt($encrypted);
            if ($decrypted !== '') {
                return $decrypted;
            }
        }

        return (string) config('telegram.webhook_secret', '');
    }

    public static function ensureWebhookSecret(): string
    {
        $secret = self::webhookSecret();
        if ($secret !== '') {
            return $secret;
        }

        $generated = Str::random(32);
        Setting::set(self::KEY_WEBHOOK_SECRET, Crypt::encryptString($generated));

        return $generated;
    }

    public static function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim((string) config('telegram.webhook_path', 'api/v1/telegram/webhook'), '/');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function save(array $input): void
    {
        if (array_key_exists('telegram_enabled', $input)) {
            Setting::set(self::KEY_ENABLED, $input['telegram_enabled'] ? '1' : '0');
        }

        if (! empty($input['telegram_clear_token'])) {
            Setting::set(self::KEY_TOKEN, '');
        } elseif (array_key_exists('telegram_bot_token', $input)) {
            $token = trim((string) ($input['telegram_bot_token'] ?? ''));
            if ($token !== '') {
                Setting::set(self::KEY_TOKEN, Crypt::encryptString($token));
                if (self::webhookSecret() === '') {
                    self::ensureWebhookSecret();
                }
            }
        }

        if (array_key_exists('telegram_admin_chat_ids', $input)) {
            $parsed = self::parseChatIds((string) ($input['telegram_admin_chat_ids'] ?? ''));
            Setting::set(self::KEY_CHAT_IDS, implode(', ', $parsed));
        }
    }

    /**
     * @return list<string>
     */
    private static function parseChatIds(string $raw): array
    {
        $parts = preg_split('/[\s,]+/', trim($raw)) ?: [];

        return array_values(array_unique(array_filter(
            array_map('trim', $parts),
            static fn (string $id): bool => $id !== '',
        )));
    }

    private static function getRaw(string $key): ?string
    {
        try {
            $value = Setting::get($key);

            return $value === null ? null : (string) $value;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function decrypt(string $encrypted): string
    {
        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return '';
        }
    }
}
