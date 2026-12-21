<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\KnownDevice;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\NewDeviceSignIn;
use App\Modules\Organisation\Contracts\Organisations;

/**
 * Remembers the browsers and phones a person signs in from, and emails them
 * when a new one appears (threat model T2).
 */
final readonly class DeviceService
{
    public function __construct(private Organisations $organisations) {}

    /** Records a sign-in. Returns the known device. */
    public function recordSignIn(User $user, string $deviceId, string $label, string $host): KnownDevice
    {
        $hash = hash('sha256', $deviceId);
        $device = KnownDevice::query()->where('user_id', $user->id)->where('device_hash', $hash)->first();

        if ($device !== null) {
            $device->forceFill(['last_seen_at' => now(), 'label' => $label])->save();

            return $device;
        }

        // A person's very first device is expected; any later new device is worth an alert.
        $hadDevices = KnownDevice::query()->where('user_id', $user->id)->exists();

        $device = KnownDevice::create([
            'user_id' => $user->id,
            'device_hash' => $hash,
            'label' => $label,
            'last_seen_at' => now(),
        ]);

        if ($hadDevices && $user->email !== null) {
            $user->notify((new NewDeviceSignIn($label, WebUrl::to($host, 'settings/devices')))->withBrand($this->organisations->mailBrand()));
        }

        return $device;
    }

    /** Short, readable label from a user agent: "Chrome on Windows". */
    public static function labelFromUserAgent(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'A browser',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'an unknown system',
        };

        return "{$browser} on {$os}";
    }
}
