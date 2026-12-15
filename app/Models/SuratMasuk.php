<?php

namespace App\Models;

use App\Enums\RoleEnum;
use App\Enums\StatusSuratMasukEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SuratMasuk extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'no_urut',
        'tahun',
        'tanggal_terima',
        'tanggal_surat',
        'nomor_surat',
        'pengirim',
        'perihal',
        'keterangan',
        'indeks_id',
        'file_path',
        'file_name',
        'unit_penerima_id',
        'created_by',
        'updated_by',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terima' => 'date',
            'tanggal_surat' => 'date',
            'status' => StatusSuratMasukEnum::class,
        ];
    }

    public function indeks(): BelongsTo
    {
        return $this->belongsTo(Indeks::class);
    }

    public function unitPenerima(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_penerima_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function disposisis(): HasMany
    {
        return $this->hasMany(Disposisi::class);
    }

    /**
     * Surat terlihat oleh pemilik unit penerima, pembuat, atau penerima disposisi
     * (user maupun unit). Superadmin/Admin TU melihat semua surat.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('created_by', $user->id)
                ->orWhere(function (Builder $query) use ($user): void {
                    $query->whereNotNull('unit_penerima_id')->where('unit_penerima_id', $user->unit_id);
                })
                ->orWhereHas('disposisis', function (Builder $query) use ($user): void {
                    $query->where(function (Builder $query) use ($user): void {
                        $query->where('kepada_user_id', $user->id);

                        if ($user->unit_id !== null) {
                            $query->orWhere(function (Builder $query) use ($user): void {
                                $query->whereNotNull('kepada_unit_id')->where('kepada_unit_id', $user->unit_id);
                            });
                        }
                    });
                });
        });
    }
}
