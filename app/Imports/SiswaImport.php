<?php

namespace App\Imports;

use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class SiswaImport implements ToModel, WithHeadingRow
{
    private int $baris = 1;

    public function model(array $row)
    {
        // +1 untuk baris judul di Excel.
        $this->baris++;
        $no = $this->baris;

        $nisn = trim((string) ($row['nisn'] ?? ''));
        $nis = trim((string) ($row['nis'] ?? ''));
        $nama = trim((string) ($row['nama'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $password = (string) ($row['password'] ?? '');
        $namaKelas = trim((string) ($row['kelas'] ?? ''));
        $jkInput = strtoupper(trim((string) ($row['jenis_kelamin'] ?? '')));

        if ($nisn === '') {
            throw new \Exception("Baris {$no}: kolom nisn kosong.");
        }

        if (strlen($nisn) > 15) {
            throw new \Exception("Baris {$no}: nisn '{$nisn}' melebihi 15 karakter.");
        }

        if ($nis === '') {
            throw new \Exception("Baris {$no}: kolom nis kosong.");
        }

        if (strlen($nis) > 15) {
            throw new \Exception("Baris {$no}: nis '{$nis}' melebihi 15 karakter.");
        }

        if ($nama === '') {
            throw new \Exception("Baris {$no}: kolom nama kosong.");
        }

        if ($email === '') {
            throw new \Exception("Baris {$no}: kolom email kosong.");
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \Exception("Baris {$no}: email '{$email}' tidak valid.");
        }

        if ($password === '') {
            throw new \Exception("Baris {$no}: kolom password kosong.");
        }

        if (! in_array($jkInput, ['L', 'P'], true)) {
            throw new \Exception("Baris {$no}: jenis_kelamin harus diisi L atau P (bukan '{$row['jenis_kelamin']}').");
        }

        if ($namaKelas === '') {
            throw new \Exception("Baris {$no}: kolom kelas kosong.");
        }

        $kelas = Kelas::where('nama_kelas', $namaKelas)->first();

        if (! $kelas) {
            throw new \Exception("Baris {$no}: kelas '{$namaKelas}' tidak ditemukan.");
        }

        if (User::where('email', $email)->exists()) {
            throw new \Exception("Baris {$no}: email '{$email}' sudah terdaftar.");
        }

        if (Siswa::where('nisn', $nisn)->exists()) {
            throw new \Exception("Baris {$no}: NISN '{$nisn}' sudah terdaftar.");
        }

        if (Siswa::where('nis', $nis)->exists()) {
            throw new \Exception("Baris {$no}: NIS '{$nis}' sudah terdaftar.");
        }

        return DB::transaction(function () use ($nisn, $nis, $nama, $email, $password, $jkInput, $kelas) {
            $user = User::create([
                'nama' => $nama,
                'jenis_kelamin' => $jkInput === 'L' ? 'laki-laki' : 'perempuan',
                'email' => $email,
                'password' => Hash::make($password),
                'role_id' => '3',
                'status' => 'aktif',
            ]);

            return new Siswa([
                'user_id' => $user->id,
                'kelas_id' => $kelas->id,
                'nisn' => $nisn,
                'nis' => $nis,
            ]);
        });
    }
}
