<?php

namespace App\Models;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Observers\WebFrontendWebhookObserver;
use App\Services\DashboardKpiService;
use App\Support\ApiCacheInvalidator;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

#[ObservedBy([WebFrontendWebhookObserver::class])]
class DynamicForm extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    public const PUBLIC_TOKEN_LENGTH = 24;

    private const PUBLIC_TOKEN_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    protected $fillable = [
        'title',
        'slug',
        'public_token',
        'description',
        'mode',
        'locale',
        'status',
        'published_version_id',
        'starts_at',
        'ends_at',
        'max_responses',
        'allow_multiple_submissions',
        'is_public_listed',
        'ticket_prefix',
        'confirmation_message',
        'closed_message',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'mode' => DynamicFormMode::class,
            'status' => DynamicFormStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_responses' => 'integer',
            'allow_multiple_submissions' => 'boolean',
            'is_public_listed' => 'boolean',
        ];
    }

    public function getWebhookModuleName(): string
    {
        return 'dynamic_forms';
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DynamicFormVersion::class, 'dynamic_form_id')
            ->orderByDesc('version_number');
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(DynamicFormVersion::class, 'published_version_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(DynamicFormSubmission::class, 'dynamic_form_id');
    }

    public function submissionAnswers(): HasMany
    {
        return $this->hasMany(DynamicFormSubmissionAnswer::class, 'dynamic_form_id');
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(DynamicFormUpload::class, 'dynamic_form_id');
    }

    public function latestDraftVersion(): ?DynamicFormVersion
    {
        return $this->versions()
            ->where('status', 'draft')
            ->orderByDesc('version_number')
            ->first();
    }

    public function latestVersion(): ?DynamicFormVersion
    {
        return $this->versions()
            ->orderByDesc('version_number')
            ->first();
    }

    /**
     * Hitung status ketersediaan form saat ini secara deterministik.
     *
     * @return array{is_accepting_responses: bool, closed_reason: ?string, remaining_quota: ?int, submitted_count: int}
     */
    public function evaluateAvailability(?int $submittedCount = null): array
    {
        $count = $submittedCount ?? $this->submissions()->count();
        $remainingQuota = $this->max_responses !== null
            ? max(0, $this->max_responses - $count)
            : null;

        if ($this->status !== DynamicFormStatus::Published || ! $this->published_version_id) {
            return [
                'is_accepting_responses' => false,
                'closed_reason' => $this->status === DynamicFormStatus::Closed ? 'closed' : 'not_published',
                'remaining_quota' => $remainingQuota,
                'submitted_count' => $count,
            ];
        }

        $now = now();

        if ($this->starts_at && $now->lt($this->starts_at)) {
            return [
                'is_accepting_responses' => false,
                'closed_reason' => 'not_started',
                'remaining_quota' => $remainingQuota,
                'submitted_count' => $count,
            ];
        }

        if ($this->ends_at && $now->gt($this->ends_at)) {
            return [
                'is_accepting_responses' => false,
                'closed_reason' => 'ended',
                'remaining_quota' => $remainingQuota,
                'submitted_count' => $count,
            ];
        }

        if ($this->max_responses !== null && $count >= $this->max_responses) {
            return [
                'is_accepting_responses' => false,
                'closed_reason' => 'quota_full',
                'remaining_quota' => 0,
                'submitted_count' => $count,
            ];
        }

        return [
            'is_accepting_responses' => true,
            'closed_reason' => null,
            'remaining_quota' => $remainingQuota,
            'submitted_count' => $count,
        ];
    }

    public function defaultClosedMessage(?string $reason = null): string
    {
        if (filled($this->closed_message)) {
            return (string) $this->closed_message;
        }

        return match ($reason) {
            'not_started' => $this->locale === 'en'
                ? 'This form is not open for responses yet.'
                : 'Formulir ini belum dibuka untuk pengisian.',
            'ended' => $this->locale === 'en'
                ? 'The submission period for this form has ended.'
                : 'Periode pengisian formulir ini telah berakhir.',
            'quota_full' => $this->locale === 'en'
                ? 'The maximum response quota for this form has been reached.'
                : 'Kuota pengisian formulir ini sudah penuh.',
            default => $this->locale === 'en'
                ? 'This form is currently closed.'
                : 'Formulir ini sedang ditutup.',
        };
    }

    public function defaultConfirmationMessage(): string
    {
        if (filled($this->confirmation_message)) {
            return (string) $this->confirmation_message;
        }

        if ($this->mode === DynamicFormMode::Feedback) {
            return $this->locale === 'en'
                ? 'Thank you. Your feedback has been recorded.'
                : 'Terima kasih. Masukan Anda telah dicatat dan akan ditindaklanjuti.';
        }

        return $this->locale === 'en'
            ? 'Thank you. Your response has been recorded.'
            : 'Terima kasih. Jawaban Anda telah berhasil dikirim.';
    }

    public static function generatePublicToken(): string
    {
        $maxIndex = strlen(self::PUBLIC_TOKEN_ALPHABET) - 1;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $token = '';
            for ($i = 0; $i < self::PUBLIC_TOKEN_LENGTH; $i++) {
                $token .= self::PUBLIC_TOKEN_ALPHABET[random_int(0, $maxIndex)];
            }

            if (! static::withTrashed()->where('public_token', $token)->exists()) {
                return $token;
            }
        }

        throw new \RuntimeException('Gagal membuat token unik untuk formulir dinamis.');
    }

    public static function generateInternalSlug(string $title, string $publicToken): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'form';
        }

        $suffix = strtolower(substr($publicToken, 0, 8));
        $candidate = Str::limit($base, 180, '').'-'.$suffix;
        $counter = 2;

        while (static::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = Str::limit($base, 175, '').'-'.$suffix.'-'.$counter;
            $counter++;
        }

        return $candidate;
    }

    public function isOwnedBy(?AuthUser $user): bool
    {
        if (! $user || $this->created_by_user_id === null) {
            return false;
        }

        return (int) $this->created_by_user_id === (int) $user->getKey();
    }

    /**
     * @param  Builder<DynamicForm>  $query
     * @return Builder<DynamicForm>
     */
    public function scopeOwnedByOrSuperAdmin(Builder $query, ?AuthUser $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return $query;
        }

        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return $query;
        }

        return $query->where($this->qualifyColumn('created_by_user_id'), $user->getKey());
    }

    /**
     * Buat ulang token publik 24 karakter baru (tautan dan QR lama langsung tidak berlaku,
     * seluruh respons eksisting tetap utuh), lalu invalidasi cache CMS & Web.
     */
    public function regeneratePublicToken(): string
    {
        return DB::transaction(function (): string {
            $locked = static::withTrashed()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $newToken = static::generatePublicToken();
            $locked->public_token = $newToken;
            $locked->save();

            $this->public_token = $newToken;
            $this->syncOriginalAttribute('public_token');

            ApiCacheInvalidator::forgetForModule('dynamic_forms');

            AuditLog::record('dynamic_form.link_regenerated', $locked, [
                'source' => 'panel',
            ]);

            return $newToken;
        });
    }

    /**
     * Alihkan kepemilikan formulir beserta seluruh respons dan analitiknya ke pengguna panel aktif lain.
     */
    public function transferOwnership(User $newOwner): void
    {
        if (! $newOwner->is_active) {
            throw new InvalidArgumentException('Pengguna tujuan harus berstatus aktif.');
        }

        DB::transaction(function () use ($newOwner): void {
            $locked = static::withTrashed()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $previousOwnerId = $locked->created_by_user_id !== null ? (int) $locked->created_by_user_id : null;

            $locked->created_by_user_id = $newOwner->getKey();
            $locked->created_by = $newOwner->email;
            $locked->save();

            $this->created_by_user_id = $newOwner->getKey();
            $this->created_by = $newOwner->email;
            $this->syncOriginalAttributes(['created_by_user_id', 'created_by']);

            DashboardKpiService::invalidateCache();

            AuditLog::record('dynamic_form.ownership_transferred', $locked, [
                'previous_owner_id' => $previousOwnerId,
                'new_owner_id' => (int) $newOwner->getKey(),
                'source' => 'panel',
            ]);
        });
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (DynamicForm $form): void {
            if (blank($form->public_token)) {
                $form->public_token = static::generatePublicToken();
            }

            if (blank($form->slug)) {
                $form->slug = static::generateInternalSlug((string) $form->title, (string) $form->public_token);
            }

            if ($form->getAttribute('is_public_listed') === null) {
                $form->is_public_listed = false;
            }
        });

        static::saved(function (): void {
            ApiCacheInvalidator::forgetForModule('dynamic_forms');
        });

        static::deleted(function (): void {
            ApiCacheInvalidator::forgetForModule('dynamic_forms');
        });
    }
}
