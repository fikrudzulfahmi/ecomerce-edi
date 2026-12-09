<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Setting;

class CourierCatalog
{
    /** @var array<string, string> */
    private const LABELS = [
        'JNE' => 'JNE Express',
        'SiCepat' => 'SiCepat',
        'Sap' => 'SAP Express',
        'JT' => 'J&T Express',
        'anteraja' => 'AnterAja',
        'lion' => 'Lion Parcel',
        'pos' => 'POS Indonesia',
        'spx' => 'Shopee Express (SPX)',
        'iDexpress' => 'ID Express',
    ];

    /**
     * @return list<string>
     */
    public static function availableCodes(): array
    {
        return array_values(array_unique(array_map(
            'strval',
            (array) config('mengantar.couriers', []),
        )));
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function available(): array
    {
        return array_map(
            static fn (string $code): array => [
                'code' => $code,
                'name' => self::LABELS[$code] ?? $code,
            ],
            self::availableCodes(),
        );
    }

    /**
     * @return list<string>|null
     */
    public static function storedCodes(): ?array
    {
        try {
            $raw = Setting::get('enabled_couriers');
        } catch (\Throwable) {
            return null;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        return array_values(array_map('strval', $decoded));
    }

    /**
     * @return list<string>
     */
    public static function enabledCodes(): array
    {
        $available = self::availableCodes();
        $stored = self::storedCodes();

        if ($stored === null) {
            return $available;
        }

        return array_values(array_filter(
            $available,
            static fn (string $code): bool => in_array($code, $stored, true),
        ));
    }

    /**
     * @param  array<int, string>  $codes
     * @return list<string>
     */
    public static function saveEnabled(array $codes): array
    {
        $normalized = array_map('strval', $codes);
        $filtered = array_values(array_filter(
            self::availableCodes(),
            static fn (string $code): bool => in_array($code, $normalized, true),
        ));

        Setting::set('enabled_couriers', (string) json_encode($filtered));

        return $filtered;
    }
}
