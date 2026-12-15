<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class DisposisiExport implements FromCollection, WithHeadings
{
    public function __construct(public Collection $data) {}

    public function collection(): Collection
    {
        return $this->data->map(fn ($item) => [
            'Tanggal' => $item->created_at?->format('d/m/Y H:i'),
            'Nomor Surat' => $item->suratMasuk?->nomor_surat,
            'Perihal' => $item->suratMasuk?->perihal,
            'Dari' => $item->dariUser?->name,
            'Kepada' => $item->kepadaUser?->name ?? $item->kepadaUnit?->nama ?? '-',
            'Isi Disposisi' => $item->isi,
            'Aksi' => $item->aksi?->label(),
            'Status' => $item->status?->label(),
            'Selesai' => $item->selesai_at?->format('d/m/Y H:i'),
        ]);
    }

    public function headings(): array
    {
        return [
            'Tanggal',
            'Nomor Surat',
            'Perihal',
            'Dari',
            'Kepada',
            'Isi Disposisi',
            'Aksi',
            'Status',
            'Selesai',
        ];
    }
}
