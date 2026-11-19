<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ArsipNilaiExport implements WithMultipleSheets
{
    /**
     * @param  array<int, array{title: string, nama_mapel: string, rows: array<int, array<int, mixed>>}>  $sheets
     */
    public function __construct(
        private readonly array $sheets,
        private readonly string $periode,
    ) {}

    /**
     * @return array<int, ArsipNilaiSheet>
     */
    public function sheets(): array
    {
        return array_map(
            fn (array $sheet) => new ArsipNilaiSheet($sheet, $this->periode),
            $this->sheets
        );
    }
}
