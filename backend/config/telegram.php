<?php

declare(strict_types=1);

return [
    // Token bot dari @BotFather.
    'bot_token' => (string) env('TELEGRAM_BOT_TOKEN', ''),

    // Chat ID admin (bisa lebih dari satu, dipisah koma).
    'admin_chat_ids' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TELEGRAM_ADMIN_CHAT_ID', '')),
    ))),

    // Secret untuk memverifikasi webhook Telegram (header X-Telegram-Bot-Api-Secret-Token).
    'webhook_secret' => (string) env('TELEGRAM_WEBHOOK_SECRET', ''),

    // Path publik tempat Telegram mengirim update.
    'webhook_path' => (string) env('TELEGRAM_WEBHOOK_PATH', 'api/v1/telegram/webhook'),
];
