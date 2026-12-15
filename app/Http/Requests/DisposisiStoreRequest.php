<?php

namespace App\Http\Requests;

use App\Enums\AksiDisposisiEnum;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DisposisiStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'kepada_user_id' => $this->input('kepada_user_id') === '' ? null : $this->input('kepada_user_id'),
            'kepada_unit_id' => $this->input('kepada_unit_id') === '' ? null : $this->input('kepada_unit_id'),
        ]);
    }

    public function rules(): array
    {
        $aksi = $this->input('aksi');

        $rules = [
            'aksi' => ['required', Rule::enum(AksiDisposisiEnum::class)],
            'isi' => ['required', 'string', 'min:5', 'max:1000'],
        ];

        if ($aksi === AksiDisposisiEnum::DI_ARSIPKAN->value) {
            $rules['kepada_user_id'] = ['prohibited'];
            $rules['kepada_unit_id'] = ['prohibited'];
        }

        if ($aksi === AksiDisposisiEnum::DI_DISPOSISI->value) {
            $notBoth = function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->filled('kepada_user_id') && $this->filled('kepada_unit_id')) {
                    $fail('Pilih salah satu: user atau unit tujuan, tidak boleh keduanya.');
                }
            };
            $rules['kepada_user_id'] = ['required_without:kepada_unit_id', 'nullable', 'exists:users,id', $notBoth];
            $rules['kepada_unit_id'] = ['required_without:kepada_user_id', 'nullable', 'exists:units,id', $notBoth];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('aksi') !== AksiDisposisiEnum::DI_DISPOSISI->value) {
                return;
            }
            if ($this->filled('kepada_user_id')) {
                $target = User::find($this->input('kepada_user_id'));
                if ($target && ! $target->isActive()) {
                    $validator->errors()->add('kepada_user_id', 'User tujuan tidak aktif.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'isi.required' => 'Isi disposisi wajib diisi.',
            'isi.min' => 'Isi disposisi minimal 5 karakter.',
            'kepada_user_id.required_without' => 'Pilih user atau unit tujuan disposisi.',
            'kepada_user_id.prohibited' => 'Arsip tidak memerlukan tujuan disposisi.',
            'kepada_unit_id.prohibited' => 'Arsip tidak memerlukan tujuan disposisi.',
        ];
    }
}
