<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SuratMasukStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['keterangan', 'indeks_id', 'unit_penerima_id'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'tanggal_terima' => ['required', 'date'],
            'tanggal_surat' => ['required', 'date', 'before_or_equal:tanggal_terima'],
            'nomor_surat' => ['required', 'string', 'max:100'],
            'pengirim' => ['required', 'string', 'max:255'],
            'perihal' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'indeks_id' => ['nullable', Rule::exists('indeks', 'id')->where('is_active', true)],
            'unit_penerima_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal_surat.before_or_equal' => 'Tanggal surat tidak boleh setelah tanggal terima.',
            'file.required' => 'File surat wajib diupload.',
            'file.mimes' => 'File harus berformat PDF, JPG, atau PNG.',
            'file.max' => 'Ukuran file maksimal 10MB.',
        ];
    }
}
