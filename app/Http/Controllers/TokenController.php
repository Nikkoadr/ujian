<?php

namespace App\Http\Controllers;

use App\Models\Jadwal;
use App\Services\TokenService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TokenController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except('refreshToken');
    }

    public function index(TokenService $tokenService)
    {
        if (! Gate::allows('admin') && ! Gate::allows('pengawas')) {
            return abort(403, 'Akses Ditolak');
        }

        // Satu token global untuk semua mapel; berputar otomatis bila sudah 5 menit.
        $token = $tokenService->currentOrRotate();
        $secondsRemaining = $tokenService->secondsRemaining();
        $isStale = $secondsRemaining <= 0;

        // Pemisahan View berdasarkan Role
        if (Gate::allows('admin')) {
            return view('token', compact('token', 'secondsRemaining', 'isStale'));
        }

        return view('token_mobile', compact('token', 'secondsRemaining', 'isStale'));
    }

    /**
     * Rotasi token dari halaman web (admin/pengawas).
     */
    public function rotate(Request $request, TokenService $tokenService)
    {
        if (! Gate::allows('admin') && ! Gate::allows('pengawas')) {
            return abort(403, 'Akses Ditolak');
        }

        $newToken = $tokenService->rotate();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'new_token' => $newToken,
                'expiry' => TokenService::ROTATION_SECONDS,
            ]);
        }

        return back()->with('success', 'Token berhasil diperbarui.');
    }

    /**
     * Rotasi token untuk cron/API eksternal.
     */
    public function refreshToken(Request $request, TokenService $tokenService)
    {
        // Keamanan API Key
        if ($request->header('X-Api-Key') !== 'aja_kepo_ya') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $newToken = $tokenService->rotate();

        return response()->json([
            'status' => 'success',
            'new_token' => $newToken,
            'expiry' => TokenService::ROTATION_SECONDS,
        ]);
    }

    public function validasiToken(Request $request, TokenService $tokenService)
    {
        $request->validate([
            'ujian_id' => 'required|exists:jadwal,id',
            'token' => 'required|string|size:6',
        ]);

        $jadwal = Jadwal::find($request->ujian_id);

        if (! $jadwal || $jadwal->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal ujian sedang tidak aktif.',
            ], 403);
        }

        $user = Auth::user();
        $sekarang = Carbon::now();

        // Siswa diblokir: tolak di sini agar tetap di daftar ujian
        // (pesan tampil inline di halaman daftar, tidak dilempar ke mana-mana).
        if ($user->status === 'diblokir') {
            return response()->json([
                'success' => false,
                'message' => 'Akun diblokir. Hubungi pengawas untuk membuka blokir agar bisa mengikuti ujian.',
            ], 403);
        }

        // Normalisasi format tanggal dan jam
        $tglStr = Carbon::parse($jadwal->tanggal_ujian)->format('Y-m-d');
        $jamMulaiStr = Carbon::parse($jadwal->jam_mulai)->format('H:i:s');
        $jamSelesaiStr = Carbon::parse($jadwal->jam_selesai)->format('H:i:s');

        $mulai = Carbon::parse($tglStr.' '.$jamMulaiStr);
        $selesai = Carbon::parse($tglStr.' '.$jamSelesaiStr);

        // Cek apakah siswa sudah pernah mulai ujian
        $partisipasi = DB::table('ujian_siswa')
            ->where('user_id', $user->id)
            ->where('jadwal_id', $jadwal->id)
            ->first();

        // Validasi waktu hanya jika siswa BELUM pernah memulai ujian
        if (! $partisipasi) {
            // Cek tanggal pengerjaan
            if (! $sekarang->isSameDay(Carbon::parse($tglStr))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ujian tidak dijadwalkan untuk hari ini.',
                ], 403);
            }

            // Cek jam belum mulai
            if ($sekarang->lt($mulai)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ujian belum dimulai.',
                ], 403);
            }

            // Cek jam sudah selesai
            if ($sekarang->gte($selesai)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Waktu ujian sudah berakhir.',
                ], 403);
            }
        }

        // Token global berlaku untuk semua mapel.
        $tokenAktif = $tokenService->current();

        if (strtoupper(trim($tokenAktif)) === strtoupper(trim($request->token))) {
            // Set session akses dan string token aktif
            session([
                'akses_ujian_'.$jadwal->id => (int) $user->id,
                'akses_ujian_token_'.$jadwal->id => $tokenAktif,
            ]);
            session()->save();

            return response()->json([
                'success' => true,
                'message' => 'Token Valid!',
                'redirect' => route('ujian.mulai', ['jadwal' => $jadwal->id]),
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Token salah atau sudah kadaluwarsa.',
        ], 422);
    }
}
