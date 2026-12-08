<?php

namespace App\Services;

use App\Models\Jadwal;
use App\Models\Setting;
use Illuminate\Support\Str;

class TokenService
{
    /**
     * Lama satu token berlaku, dalam detik.
     */
    public const ROTATION_SECONDS = 300;

    /**
     * Token global yang sedang berlaku. Dipakai semua mapel.
     */
    public function current(): string
    {
        $setting = $this->setting();

        if (blank($setting->token)) {
            $this->initializeFromExistingToken($setting);
        }

        return $setting->token;
    }

    /**
     * Token yang berlaku; berputar otomatis bila sudah lewat 5 menit.
     * Dipakai halaman token supaya status tidak tertahan di "menunggu".
     */
    public function currentOrRotate(): string
    {
        $setting = $this->setting();

        if (blank($setting->token)) {
            $this->initializeFromExistingToken($setting);
            $setting->refresh();
        }

        if ($this->secondsRemaining() <= 0) {
            return $this->rotate();
        }

        return $setting->token;
    }

    /**
     * Buat token baru dan terapkan ke semua mapel/jadwal.
     */
    public function rotate(): string
    {
        $newToken = $this->generateToken();

        $this->setting()->forceFill([
            'token' => $newToken,
            'token_updated_at' => now(),
        ])->save();

        // Satu token untuk semua mapel. Query builder tidak mengubah updated_at jadwal.
        Jadwal::query()->update(['token' => $newToken]);

        return $newToken;
    }

    /**
     * Sisa detik sebelum token berputar.
     */
    public function secondsRemaining(): int
    {
        $updatedAt = $this->setting()->token_updated_at;

        if (! $updatedAt) {
            return 0;
        }

        $nextRotation = $updatedAt->timestamp + self::ROTATION_SECONDS;

        return max(0, $nextRotation - now()->timestamp);
    }

    private function setting(): Setting
    {
        return Setting::query()->first() ?? Setting::query()->create([]);
    }

    /**
     * Pakai token jadwal yang sudah ada agar deploy tidak mengganti token
     * yang sedang dipakai siswa. Bila belum ada, buat token baru.
     */
    private function initializeFromExistingToken(Setting $setting): void
    {
        $token = Jadwal::query()
            ->whereNotNull('token')
            ->orderByDesc('updated_at')
            ->value('token') ?: $this->generateToken();

        $setting->forceFill([
            'token' => $token,
            'token_updated_at' => now(),
        ])->save();

        Jadwal::query()->update(['token' => $token]);
    }

    private function generateToken(): string
    {
        do {
            $token = strtoupper(Str::random(6));
        } while (Jadwal::query()->where('token', $token)->exists());

        return $token;
    }
}
