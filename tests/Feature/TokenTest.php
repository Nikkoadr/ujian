<?php

use App\Models\Jadwal;
use App\Models\Setting;
use App\Models\User;
use App\Services\TokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Buat data induk minimal agar jadwal bisa dibuat.
 *
 * @return array{periode: int, mapel: int}
 */
function buatIndukJadwal(): array
{
    $tingkatId = DB::table('tingkat')->insertGetId([
        'nama_tingkat' => 'X',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $periodeId = DB::table('periode_ujian')->insertGetId([
        'nama_periode' => 'PTS Ganjil',
        'tanggal_mulai' => now()->toDateString(),
        'tanggal_selesai' => now()->addDay()->toDateString(),
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $mapelId = DB::table('mapel')->insertGetId([
        'kode_mapel' => 'MTK',
        'nama_mapel' => 'Matematika',
        'tingkat_id' => $tingkatId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return ['periode' => $periodeId, 'mapel' => $mapelId];
}

/**
 * @param  array{periode: int, mapel: int}  $induk
 */
function buatJadwal(array $induk, string $token, ?string $updatedAt = null): Jadwal
{
    return Jadwal::create([
        'periode_ujian_id' => $induk['periode'],
        'mapel_id' => $induk['mapel'],
        'tanggal_ujian' => now()->toDateString(),
        'jam_mulai' => '08:00:00',
        'jam_selesai' => '10:00:00',
        'durasi' => '02:00:00',
        'status' => 'aktif',
        'token' => $token,
        'updated_at' => $updatedAt ?? now(),
    ]);
}

it('memakai satu token global untuk semua mapel', function () {
    $induk = buatIndukJadwal();

    buatJadwal($induk, 'AAAAAA', now()->subMinutes(10)->toDateTimeString());
    buatJadwal($induk, 'BBBBBB', now()->toDateTimeString());

    $service = app(TokenService::class);
    $token = $service->current();

    expect($token)->toBe('BBBBBB')
        ->and(Jadwal::query()->pluck('token')->unique()->all())->toBe(['BBBBBB']);
});

it('merotasi token global dan menerapkannya ke semua mapel', function () {
    $induk = buatIndukJadwal();

    buatJadwal($induk, 'AAAAAA');
    buatJadwal($induk, 'AAAAAA');

    $service = app(TokenService::class);
    $newToken = $service->rotate();

    expect($newToken)->toHaveLength(6)
        ->and(Setting::query()->first()->token)->toBe($newToken)
        ->and(Jadwal::query()->pluck('token')->unique()->all())->toBe([$newToken])
        ->and($service->secondsRemaining())->toBeGreaterThan(290);
});

function buatUserAdmin(): User
{
    $roleId = DB::table('roles')->insertGetId([
        'nama_role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $userId = DB::table('users')->insertGetId([
        'role_id' => $roleId,
        'status' => 'aktif',
        'nama' => 'Admin',
        'jenis_kelamin' => 'laki-laki',
        'email' => 'admin@example.test',
        'password' => Hash::make('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return User::findOrFail($userId);
}

it('memakai token global saat mapel baru ditambahkan', function () {
    $induk = buatIndukJadwal();
    $token = app(TokenService::class)->current();

    $this->actingAs(buatUserAdmin())
        ->post(route('jadwal-ujian.store'), [
            'periode_ujian_id' => $induk['periode'],
            'mapel_id' => $induk['mapel'],
            'tanggal_ujian' => now()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'durasi' => '02:00',
            'status' => 'aktif',
        ])
        ->assertRedirect(route('jadwal-ujian.index'));

    expect(Jadwal::query()->latest('id')->first()->token)->toBe($token);
});

it('menerima token global walau token tersimpan di jadwal berbeda', function () {
    $induk = buatIndukJadwal();
    $token = app(TokenService::class)->current();

    // Simulasikan jadwal lama yang tokennya belum tersinkron.
    $jadwal = buatJadwal($induk, 'ZZZZZZ');
    $jadwal->update([
        'tanggal_ujian' => now()->toDateString(),
        'jam_mulai' => now()->subHour()->format('H:i:s'),
        'jam_selesai' => now()->addHour()->format('H:i:s'),
    ]);

    $this->actingAs(buatUserAdmin())
        ->postJson(route('ujian.validasi'), [
            'ujian_id' => $jadwal->id,
            'token' => $token,
        ])
        ->assertOk()
        ->assertJson(['success' => true]);
});
