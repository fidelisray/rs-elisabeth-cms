<?php

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Observers\WebFrontendWebhookObserver;
use App\Support\ApiCacheInvalidator;
use App\Support\DoctorProfileContent;
use App\Traits\HasCmsTranslations;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([WebFrontendWebhookObserver::class])]
class Doctor extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasCmsTranslations;
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    /**
     * Field teks marketing berbasis objek Spatie Translatable (ID & EN).
     * Field repeater terstruktur (specializations, education, certifications)
     * disimpan sebagai JSON array bilingual dan divalidasi oleh DoctorProfileContent.
     */
    public array $translatable = [
        'bio',
    ];

    protected $fillable = [
        'paramedic_code',
        'name',
        'specialty_code',
        'specialty_name',
        'service_unit_name',
        'bio',
        'specializations',
        'education',
        'certifications',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'specializations' => 'array',
            'education' => 'array',
            'certifications' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function getWebhookModuleName(): string
    {
        return 'doctors';
    }

    /**
     * Memeriksa apakah 3 blok profil inti (Biografi, Fokus Keahlian, Riwayat Pendidikan)
     * sudah terisi lengkap dalam ID & EN. Sertifikat & Penghargaan bersifat opsional.
     */
    public function getIsProfileCompleteAttribute(): bool
    {
        foreach (['id', 'en'] as $locale) {
            $bioText = html_entity_decode(strip_tags((string) $this->getTranslation('bio', $locale, false)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (trim(str_replace("\xc2\xa0", ' ', $bioText)) === '') {
                return false;
            }

            if (! DoctorProfileContent::hasFilledEntries($this->specializations, $locale, 'name')) {
                return false;
            }

            if (! DoctorProfileContent::hasFilledEntries($this->education, $locale, 'institution')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Scope dokter dengan 3 blok profil inti terisi lengkap (Biografi, Fokus Keahlian, Riwayat Pendidikan).
     *
     * @param  Builder<Doctor>  $query
     * @return Builder<Doctor>
     */
    public function scopeWithCompleteProfile(Builder $query): Builder
    {
        $lengthFn = $query->getConnection()->getDriverName() === 'pgsql'
            ? 'jsonb_array_length'
            : 'json_array_length';

        return $query
            ->whereNotNull('bio->id')->where('bio->id', '!=', '')
            ->whereNotNull('bio->en')->where('bio->en', '!=', '')
            ->whereNotNull('specializations')->whereRaw("{$lengthFn}(specializations) > 0")
            ->whereNotNull('education')->whereRaw("{$lengthFn}(education) > 0");
    }

    /**
     * Scope dokter yang minimal 1 dari 3 blok profil intinya masih kosong.
     *
     * @param  Builder<Doctor>  $query
     * @return Builder<Doctor>
     */
    public function scopeWithIncompleteProfile(Builder $query): Builder
    {
        $lengthFn = $query->getConnection()->getDriverName() === 'pgsql'
            ? 'jsonb_array_length'
            : 'json_array_length';

        return $query->where(function (Builder $q) use ($lengthFn): void {
            $q->whereNull('bio->id')->orWhere('bio->id', '=', '')
                ->orWhereNull('bio->en')->orWhere('bio->en', '=', '')
                ->orWhereNull('specializations')->orWhereRaw("{$lengthFn}(specializations) = 0")
                ->orWhereNull('education')->orWhereRaw("{$lengthFn}(education) = 0");
        });
    }

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $model): void {
            $prepared = DoctorProfileContent::prepare([
                'specializations' => $model->specializations,
                'education' => $model->education,
                'certifications' => $model->certifications,
            ]);

            DoctorProfileContent::validator($prepared)->validate();

            $model->specializations = $prepared['specializations'];
            $model->education = $prepared['education'];
            $model->certifications = $prepared['certifications'];
        });

        static::saved(function (): void {
            ApiCacheInvalidator::forgetForModule('doctors');
        });

        static::deleted(function () {
            ApiCacheInvalidator::forgetForModule('doctors');
        });
    }
}
