<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'setting';

    protected $fillable = [
        'max_pelanggaran',
        'max_tombol_selesai',
        'anti_nyontek',
        'nama_sekolah',
        'alamat_sekolah',
        'nama_kepala_sekolah',
        'nama_wakakurikulum',
        'ttd_kepala_sekolah',
        'token',
        'token_updated_at',
    ];

    protected $casts = [
        'token_updated_at' => 'datetime',
    ];
}
