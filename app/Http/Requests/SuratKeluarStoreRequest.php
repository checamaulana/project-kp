<?php

namespace App\Http\Requests;

use App\Enums\RoleEnum;
use App\Models\Indeks;
use App\Models\SuratKeluar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SuratKeluarStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SuratKeluar::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->user() && ! $this->user()->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            $this->merge(['unit_pembuat_id' => $this->user()->unit_id]);
        }

        foreach (['kode_turunan', 'tembusan', 'keterangan'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    public function rules(): array
    {
        $indeks = $this->input('indeks_id') ? Indeks::find($this->input('indeks_id')) : null;
        $isSuratTugas = $indeks?->kode === 'ST';

        $rules = [
            'kode_surat_id' => ['required', Rule::exists('kode_surats', 'id')->where('is_active', true)],
            'indeks_id' => ['required', Rule::exists('indeks', 'id')->where('is_active', true)],
            'tanggal_surat' => ['required', 'date'],
            'kepada' => ['required', 'string', 'max:255'],
            'perihal' => ['required', 'string', 'max:255'],
            'penanda_tangan' => ['required', 'string', 'max:255'],
            'tembusan' => ['nullable', 'string', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'unit_pembuat_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
        ];

        if ($isSuratTugas) {
            $allowed = $indeks->kode_turunan ?? ['KP', 'KM'];
            $rules['kode_turunan'] = ['required', Rule::in((array) $allowed)];
            $rules['tanggal_mulai_penugasan'] = ['required', 'date'];
            $rules['tanggal_selesai_penugasan'] = ['required', 'date', 'after_or_equal:tanggal_mulai_penugasan'];
        } else {
            $rules['kode_turunan'] = ['nullable'];
            $rules['tanggal_mulai_penugasan'] = ['nullable', 'date'];
            $rules['tanggal_selesai_penugasan'] = ['nullable', 'date'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'kode_turunan.in' => 'Untuk Surat Tugas, kode turunan harus KP atau KM.',
            'tanggal_selesai_penugasan.after_or_equal' => 'Tanggal selesai harus setelah atau sama dengan tanggal mulai.',
        ];
    }
}
