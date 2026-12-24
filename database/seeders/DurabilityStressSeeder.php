<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Enums\SiteThemePreset;
use App\Models\CrmLeadTopic;
use App\Models\DynamicForm;
use App\Models\LeadActivity;
use App\Models\PromotionCategory;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormVersionService;
use App\Support\ApiCacheInvalidator;
use App\Support\QuestionnaireDefinition;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Seeder khusus uji durabilitas beban tinggi (500-1.000 data per modul) dan integrasi lintas-project Docker.
 *
 * ATURAN KEAMANAN:
 * - Tidak pernah dipanggil oleh DatabaseSeeder.
 * - Wajib menyertakan environment variable ALLOW_DURABILITY_SEED=1 agar tidak dapat terpanggil tidak sengaja.
 */
class DurabilityStressSeeder extends Seeder
{
    private const CHUNK_SIZE = 200;

    private const SAMPLE_IMAGE_PATH = 'promotions/durability-sample-banner.webp';

    private const SAMPLE_PDF_PATH = 'online_libraries/durability-sample-guide.pdf';

    /**
     * @var list<string>
     */
    private const FEEDBACK_CATEGORIES = [
        'Pelayanan Medis (Dokter, Perawat, Bidan, dll)',
        'Pelayanan Non Medis (Prosedur pendaftaran, pembayaran, klaim asuransi, dll)',
        'Fasilitas & Sarana Prasarana',
        'Kebersihan & Kenyamanan Lingkungan',
        'Waktu Tunggu Pelayanan',
        'Keamanan & Parkir',
        'Sikap & Komunikasi Petugas',
    ];

    /**
     * @var list<string>
     */
    private const HOSPITAL_UNITS = [
        'IGD',
        'Rawat Jalan',
        'Rawat Inap',
        'Farmasi',
        'Laboratorium',
        'Radiologi',
        'Pendaftaran & Rekam Medis',
        'Kasir & Penjaminan',
        'Umum & Sarpras',
    ];

    public function run(): void
    {
        if ((string) env('ALLOW_DURABILITY_SEED', '0') !== '1') {
            throw new RuntimeException(
                'DurabilityStressSeeder diblokir secara default. Set ALLOW_DURABILITY_SEED=1 secara eksplisit untuk menjalankan seeder beban uji.'
            );
        }

        $scale = max(0.01, min(1.0, (float) env('DURABILITY_SCALE', 1.0)));
        $counts = [
            'news' => max(6, (int) round(600 * $scale)),
            'articles' => max(6, (int) round(600 * $scale)),
            'promotions' => max(6, (int) round(600 * $scale)),
            'banner_promotions' => max(5, (int) round(500 * $scale)),
            'facility_services' => max(5, (int) round(500 * $scale)),
            'room_facilities' => max(5, (int) round(500 * $scale)),
            'online_libraries' => max(5, (int) round(500 * $scale)),
            'site_themes' => max(5, (int) round(500 * $scale)),
            'feedbacks' => max(6, (int) round(700 * $scale)),
            'questionnaire_responses' => max(12, (int) round(1000 * $scale)),
            'crm_leads' => max(6, (int) round(700 * $scale)),
            'dynamic_forms' => max(3, (int) round(15 * $scale)),
            'dynamic_form_submissions' => max(8, (int) round(800 * $scale)),
        ];

        $this->ensureSampleMediaAssets();

        $now = Carbon::now('Asia/Jakarta');
        $actorUser = User::query()->orderBy('id')->first();
        $actorUserId = $actorUser?->id;
        $actorEmail = $actorUser?->email ?? 'durability-seeder@rs-elisabeth.test';

        $sentinels = [];

        DB::transaction(function () use ($counts, $now, $actorUserId, $actorEmail, &$sentinels): void {
            $promoCategoryIds = $this->seedPromotionCategories($now, $actorUserId, $actorEmail, $sentinels);
            $leadTopicIds = $this->seedCrmLeadTopics($now, $actorUserId, $actorEmail, $sentinels);

            $this->seedNews($counts['news'], $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedArticles($counts['articles'], $now, $actorUserId, $actorEmail, $sentinels);
            $promoIds = $this->seedPromotions($counts['promotions'], $promoCategoryIds, $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedBannerPromotions($counts['banner_promotions'], $now, $actorUserId, $actorEmail, $sentinels);
            $facilityIds = $this->seedFacilityServices($counts['facility_services'], $now, $actorUserId, $actorEmail, $sentinels);
            $roomIds = $this->seedRoomFacilities($counts['room_facilities'], $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedOnlineLibraries($counts['online_libraries'], $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedSiteThemes($counts['site_themes'], $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedFeedbacks($counts['feedbacks'], $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedQuestionnairesAndBaselines($counts['questionnaire_responses'], $now, $actorUserId, $actorEmail);
            $this->seedCrmLeadsAndActivities($counts['crm_leads'], $leadTopicIds, $promoIds, $facilityIds, $roomIds, $now, $actorUserId, $actorEmail, $sentinels);
            $this->seedDynamicFormsAndSubmissions($counts['dynamic_forms'], $counts['dynamic_form_submissions'], $now, $actorUserId, $actorEmail, $sentinels);
        });

        // Invalidasi cache API lokal seluruh modul sekali saja tanpa mendispatch ribuan webhook palsu.
        ApiCacheInvalidator::forgetAllModules();

        $summary = [
            'counts' => [
                'news' => DB::table('news')->count(),
                'articles' => DB::table('articles')->count(),
                'promotion_categories' => DB::table('promotion_categories')->count(),
                'promotions' => DB::table('promotions')->count(),
                'banner_promotions' => DB::table('banner_promotions')->count(),
                'facility_services' => DB::table('facility_services')->count(),
                'room_facilities' => DB::table('room_facilities')->count(),
                'online_libraries' => DB::table('online_libraries')->count(),
                'site_themes' => DB::table('site_themes')->count(),
                'feedbacks' => DB::table('feedbacks')->count(),
                'feedback_categories' => DB::table('feedback_categories')->count(),
                'feedback_followups' => DB::table('feedback_followups')->count(),
                'questionnaire_responses' => DB::table('questionnaire_responses')->count(),
                'questionnaire_monthly_baselines' => DB::table('questionnaire_monthly_baselines')->count(),
                'crm_lead_topics' => DB::table('crm_lead_topics')->count(),
                'crm_leads' => DB::table('crm_leads')->count(),
                'lead_activities' => DB::table('lead_activities')->count(),
                'dynamic_forms' => DB::table('dynamic_forms')->count(),
                'dynamic_form_submissions' => DB::table('dynamic_form_submissions')->count(),
                'dynamic_form_submission_answers' => DB::table('dynamic_form_submission_answers')->count(),
            ],
            'sample_media_paths' => [
                self::SAMPLE_IMAGE_PATH,
                self::SAMPLE_PDF_PATH,
            ],
            'sentinels' => $sentinels,
        ];

        $this->command?->line('DURABILITY_SENTINELS_JSON='.json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function ensureSampleMediaAssets(): void
    {
        $disk = Storage::disk((string) config('filesystems.media_disk', 'public'));

        $webpBytes = null;
        if (function_exists('imagecreatetruecolor') && function_exists('imagewebp')) {
            $img = imagecreatetruecolor(32, 32);
            if ($img !== false) {
                $teal = imagecolorallocate($img, 15, 118, 110);
                if ($teal !== false) {
                    imagefilledrectangle($img, 0, 0, 31, 31, $teal);
                }
                ob_start();
                imagewebp($img, null, 80);
                $buffered = ob_get_clean();
                imagedestroy($img);
                if (is_string($buffered) && $buffered !== '') {
                    $webpBytes = $buffered;
                }
            }
        }
        if ($webpBytes === null) {
            $decoded = base64_decode('UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=', true);
            $webpBytes = $decoded !== false ? $decoded : '';
        }
        if ($webpBytes !== '') {
            $disk->put(self::SAMPLE_IMAGE_PATH, $webpBytes, [
                'visibility' => 'public',
                'ContentType' => 'image/webp',
            ]);
        }

        $minimalPdf = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            ."2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
            ."3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >> endobj\n"
            ."xref\n0 4\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \n"
            ."trailer << /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n";
        $disk->put(self::SAMPLE_PDF_PATH, $minimalPdf, [
            'visibility' => 'public',
            'ContentType' => 'application/pdf',
        ]);
    }

    /**
     * @param  array<string, mixed>  $sentinels
     * @return list<int>
     */
    private function seedPromotionCategories(Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): array
    {
        $existingSlugs = PromotionCategory::withTrashed()->pluck('slug')->all();
        $rows = [];

        $sentinelSlug = 'durability-mcu-unggulan';
        if (! in_array($sentinelSlug, $existingSlugs, true)) {
            $rows[] = [
                'name' => $this->bilingual('MCU Unggulan Durabilitas', 'Durability Flagship MCU'),
                'slug' => $sentinelSlug,
                'sort_order' => 1,
                'is_active' => true,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        for ($i = 1; $i <= 14; $i++) {
            $slug = sprintf('durability-promo-cat-%02d', $i);
            if (in_array($slug, $existingSlugs, true)) {
                continue;
            }
            $rows[] = [
                'name' => $this->bilingual("Kategori Promo Uji {$i}", "Stress Promo Category {$i}"),
                'slug' => $slug,
                'sort_order' => $i + 10,
                'is_active' => $i <= 12,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        if ($rows !== []) {
            DB::table('promotion_categories')->insert($rows);
        }

        $sentinels['promotion_category_slug'] = $sentinelSlug;

        return PromotionCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $sentinels
     * @return list<int>
     */
    private function seedCrmLeadTopics(Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): array
    {
        $existingSlugs = CrmLeadTopic::withTrashed()->pluck('slug')->all();
        $rows = [];

        $sentinelSlug = 'durability-konsultasi-mcu';
        if (! in_array($sentinelSlug, $existingSlugs, true)) {
            $rows[] = [
                'name' => $this->bilingual('Konsultasi Paket MCU Durabilitas', 'Durability MCU Package Inquiry'),
                'slug' => $sentinelSlug,
                'sort_order' => 1,
                'is_active' => true,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        for ($i = 1; $i <= 11; $i++) {
            $slug = sprintf('durability-lead-topic-%02d', $i);
            if (in_array($slug, $existingSlugs, true)) {
                continue;
            }
            $rows[] = [
                'name' => $this->bilingual("Topik Layanan Uji {$i}", "Stress Service Topic {$i}"),
                'slug' => $slug,
                'sort_order' => $i + 10,
                'is_active' => $i <= 9,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        if ($rows !== []) {
            DB::table('crm_lead_topics')->insert($rows);
        }

        $sentinels['lead_topic_slug'] = $sentinelSlug;

        return CrmLeadTopic::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedNews(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): void
    {
        $categories = [
            ['id' => 'Berita Rumah Sakit', 'en' => 'Hospital News'],
            ['id' => 'Kegiatan Sosial', 'en' => 'Community Outreach'],
            ['id' => 'Inovasi Layanan', 'en' => 'Service Innovation'],
            ['id' => 'Penghargaan & Akreditasi', 'en' => 'Awards & Accreditation'],
        ];

        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isDraft = ! $isSentinel && $i > (int) ($count * 0.80) && $i <= (int) ($count * 0.88);
            $isScheduled = ! $isSentinel && $i > (int) ($count * 0.88) && $i <= (int) ($count * 0.93);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.93);

            $slugId = $isSentinel ? 'berita-sentinel-durabilitas-rses' : sprintf('berita-durabilitas-rses-%04d', $i);
            $slugEn = $isSentinel ? 'rses-durability-sentinel-news' : sprintf('rses-durability-news-%04d', $i);
            $titleId = $isSentinel ? 'Berita Sentinel Peresmian Gedung Terpadu Durabilitas' : "Berita Rumah Sakit Durabilitas #{$i}";
            $titleEn = $isSentinel ? 'Durability Sentinel Integrated Building Launch News' : "Hospital Durability News #{$i}";

            $publishedAt = $isScheduled
                ? $now->copy()->addDays(15 + ($i % 30))
                : $now->copy()->subHours($i * 2);

            $cat = $categories[$i % count($categories)];
            $rows[] = [
                'title' => $this->bilingual($titleId, $titleEn),
                'slug' => $this->bilingual($slugId, $slugEn),
                'author' => 'Humas RS St. Elisabeth',
                'shorts' => $this->bilingual("Ringkasan berita uji durabilitas nomor {$i}.", "Durability news summary number {$i}."),
                'category' => $this->bilingual($cat['id'], $cat['en']),
                'content' => $this->bilingual(
                    "<p>Konten berita resmi RS St. Elisabeth Semarang untuk uji ketahanan data ke-{$i}.</p>",
                    "<p>Official St. Elisabeth Hospital Semarang news content for durability record #{$i}.</p>"
                ),
                'image_path' => self::SAMPLE_IMAGE_PATH,
                'is_published' => ! $isDraft,
                'published_at' => $isDraft ? null : $publishedAt,
                'scheduled_notified_at' => null,
                'created_at' => $now->copy()->subHours($i),
                'updated_at' => $now->copy()->subHours($i),
                'deleted_at' => $isTrashed ? $now->copy()->subMinutes($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('news', $rows);
        $sentinels['news'] = [
            'title_id' => 'Berita Sentinel Peresmian Gedung Terpadu Durabilitas',
            'title_en' => 'Durability Sentinel Integrated Building Launch News',
            'slug_id' => 'berita-sentinel-durabilitas-rses',
            'slug_en' => 'rses-durability-sentinel-news',
        ];
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedArticles(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): void
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isInactive = ! $isSentinel && $i > (int) ($count * 0.83) && $i <= (int) ($count * 0.93);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.93);

            $slugId = $isSentinel ? 'artikel-sentinel-jantung-durabilitas' : sprintf('artikel-kesehatan-durabilitas-%04d', $i);
            $slugEn = $isSentinel ? 'durability-sentinel-heart-article' : sprintf('durability-health-article-%04d', $i);
            $titleId = $isSentinel ? 'Panduan Sentinel Kesehatan Jantung Durabilitas' : "Artikel Edukasi Kesehatan Durabilitas #{$i}";
            $titleEn = $isSentinel ? 'Durability Sentinel Heart Health Guide' : "Health Education Durability Article #{$i}";

            $rows[] = [
                'title' => $this->bilingual($titleId, $titleEn),
                'slug' => $this->bilingual($slugId, $slugEn),
                'image_path' => self::SAMPLE_IMAGE_PATH,
                'shorts' => $this->bilingual("Ringkasan artikel edukasi nomor {$i}.", "Health article summary number {$i}."),
                'content' => $this->bilingual(
                    "<p>Panduan kesehatan lengkap berbasis medis untuk uji beban data artikel ke-{$i}.</p>",
                    "<p>Comprehensive medical health guide for article stress record #{$i}.</p>"
                ),
                'tags' => $this->bilingual('kesehatan, edukasi, rses-'.($i % 10), 'health, education, rses-'.($i % 10)),
                'author' => 'Tim Dokter RS St. Elisabeth',
                'is_active' => ! $isInactive,
                'published_at' => $now->copy()->subHours($i * 2),
                'scheduled_notified_at' => null,
                'views' => ($i * 17) % 1500,
                'created_at' => $now->copy()->subHours($i),
                'updated_at' => $now->copy()->subHours($i),
                'deleted_at' => $isTrashed ? $now->copy()->subMinutes($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('articles', $rows);
        $sentinels['article'] = [
            'title_id' => 'Panduan Sentinel Kesehatan Jantung Durabilitas',
            'title_en' => 'Durability Sentinel Heart Health Guide',
            'slug_id' => 'artikel-sentinel-jantung-durabilitas',
            'slug_en' => 'durability-sentinel-heart-article',
        ];
    }

    /**
     * @param  list<int>  $promoCategoryIds
     * @param  array<string, mixed>  $sentinels
     * @return list<int>
     */
    private function seedPromotions(int $count, array $promoCategoryIds, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): array
    {
        $rows = [];
        $today = $now->copy()->startOfDay();
        $firstCategoryId = $promoCategoryIds[0] ?? null;

        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isExpired = ! $isSentinel && $i > (int) ($count * 0.80) && $i <= (int) ($count * 0.88);
            $isUpcoming = ! $isSentinel && $i > (int) ($count * 0.88) && $i <= (int) ($count * 0.94);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.94);

            $startDate = $isExpired
                ? $today->copy()->subDays(90)->toDateString()
                : ($isUpcoming ? $today->copy()->addDays(20)->toDateString() : $today->copy()->subDays(10)->toDateString());
            $endDate = $isExpired
                ? $today->copy()->subDays(15)->toDateString()
                : ($isUpcoming ? $today->copy()->addDays(60)->toDateString() : $today->copy()->addDays(90)->toDateString());

            $slugId = $isSentinel ? 'promo-sentinel-mcu-jantung-durabilitas' : sprintf('promo-layanan-durabilitas-%04d', $i);
            $slugEn = $isSentinel ? 'durability-sentinel-cardiac-mcu-promo' : sprintf('durability-service-promo-%04d', $i);
            $titleId = $isSentinel ? 'Promo Sentinel MCU Jantung Komprehensif' : "Paket Promo Kesehatan Durabilitas #{$i}";
            $titleEn = $isSentinel ? 'Durability Sentinel Comprehensive Cardiac MCU' : "Health Promo Package Durability #{$i}";

            $catId = $isSentinel
                ? $firstCategoryId
                : ($promoCategoryIds !== [] ? $promoCategoryIds[$i % count($promoCategoryIds)] : null);

            $rows[] = [
                'title' => $this->bilingual($titleId, $titleEn),
                'slug' => $this->bilingual($slugId, $slugEn),
                'shorts' => $this->bilingual("Penawaran khusus layanan rumah sakit nomor {$i}.", "Special hospital service offer #{$i}."),
                'description' => $this->bilingual(
                    "<p>Rincian lengkap paket pemeriksaan promo durabilitas nomor {$i}.</p>",
                    "<p>Complete package details for durability promotion #{$i}.</p>"
                ),
                'image_path' => self::SAMPLE_IMAGE_PATH,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'is_active' => ! $isTrashed && ($i % 15 !== 0),
                'promotion_category_id' => $catId,
                'price_items' => json_encode([
                    ['label_id' => 'Paket Dasar', 'label_en' => 'Basic Package', 'price' => 450000 + (($i % 10) * 50000)],
                    ['label_id' => 'Paket Lengkap', 'label_en' => 'Full Package', 'price' => 950000 + (($i % 10) * 75000)],
                ], JSON_UNESCAPED_UNICODE),
                // Tepat 1 promo aktif featured agar mematuhi partial unique index promotions_single_featured_unique.
                'is_featured' => $isSentinel,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now->copy()->subMinutes($i),
                'deleted_at' => $isTrashed ? $now->copy()->subSeconds($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('promotions', $rows);
        $sentinels['promotion'] = [
            'title_id' => 'Promo Sentinel MCU Jantung Komprehensif',
            'title_en' => 'Durability Sentinel Comprehensive Cardiac MCU',
            'slug_id' => 'promo-sentinel-mcu-jantung-durabilitas',
            'slug_en' => 'durability-sentinel-cardiac-mcu-promo',
        ];

        return DB::table('promotions')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->limit(25)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedBannerPromotions(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): void
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isInactive = ! $isSentinel && $i > (int) ($count * 0.85) && $i <= (int) ($count * 0.94);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.94);

            $rows[] = [
                'title' => $this->bilingual(
                    $isSentinel ? 'Banner Sentinel Layanan Unggulan Durabilitas' : "Banner Promosi Durabilitas #{$i}",
                    $isSentinel ? 'Durability Sentinel Flagship Service Banner' : "Durability Promo Banner #{$i}"
                ),
                'slug' => $this->bilingual(
                    $isSentinel ? 'banner-sentinel-durabilitas' : sprintf('banner-durabilitas-%04d', $i),
                    $isSentinel ? 'durability-sentinel-banner' : sprintf('durability-banner-%04d', $i)
                ),
                'image_path' => self::SAMPLE_IMAGE_PATH,
                'is_active' => ! $isInactive && ! $isTrashed,
                'sort_order' => $i,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now->copy()->subMinutes($i),
                'deleted_at' => $isTrashed ? $now->copy()->subSeconds($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('banner_promotions', $rows);
        $sentinels['banner_title_id'] = 'Banner Sentinel Layanan Unggulan Durabilitas';
    }

    /**
     * @param  array<string, mixed>  $sentinels
     * @return list<int>
     */
    private function seedFacilityServices(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): array
    {
        $categories = ['Layanan Unggulan', 'Penunjang Medis', 'Klinik Spesialis', 'Rehabilitasi Medik'];
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isInactive = ! $isSentinel && $i > (int) ($count * 0.86) && $i <= (int) ($count * 0.94);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.94);

            $rows[] = [
                'name' => $this->bilingual(
                    $isSentinel ? 'Klinik Gizi Terpadu Sentinel Durabilitas' : "Fasilitas & Layanan Durabilitas #{$i}",
                    $isSentinel ? 'Durability Sentinel Integrated Nutrition Clinic' : "Facility & Service Durability #{$i}"
                ),
                'slug' => $this->bilingual(
                    $isSentinel ? 'klinik-gizi-sentinel-durabilitas' : sprintf('fasilitas-durabilitas-%04d', $i),
                    $isSentinel ? 'durability-sentinel-nutrition-clinic' : sprintf('durability-facility-%04d', $i)
                ),
                'description' => $this->bilingual(
                    "<p>Deskripsi lengkap fasilitas layanan rumah sakit nomor {$i}.</p>",
                    "<p>Complete description of hospital facility service #{$i}.</p>"
                ),
                'short_description' => $this->bilingual("Ringkasan fasilitas nomor {$i}.", "Facility summary #{$i}."),
                'image_path' => self::SAMPLE_IMAGE_PATH,
                'category' => $categories[$i % count($categories)],
                'highlights' => json_encode(['Layanan 24 Jam', 'Tenaga Medis Bersertifikat'], JSON_UNESCAPED_UNICODE),
                'wa_link_text' => $this->bilingual('Tanya Layanan', 'Inquire Service'),
                'wa_number' => null,
                'wa_prefilled_message' => $this->bilingual("Halo, saya ingin menanyakan layanan #{$i}.", "Hello, I would like to inquire about service #{$i}."),
                'has_appointment_cta' => $i % 2 === 0,
                'sort_order' => $i,
                'is_active' => ! $isInactive && ! $isTrashed,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now->copy()->subMinutes($i),
                'deleted_at' => $isTrashed ? $now->copy()->subSeconds($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('facility_services', $rows);
        $sentinels['facility_name_id'] = 'Klinik Gizi Terpadu Sentinel Durabilitas';

        return DB::table('facility_services')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->limit(25)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $sentinels
     * @return list<int>
     */
    private function seedRoomFacilities(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): array
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isInactive = ! $isSentinel && $i > (int) ($count * 0.86) && $i <= (int) ($count * 0.94);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.94);

            $rows[] = [
                'name' => $this->bilingual(
                    $isSentinel ? 'Ruang VVIP Elisabeth Sentinel Durabilitas' : "Kamar Perawatan Durabilitas #{$i}",
                    $isSentinel ? 'Durability Sentinel Elisabeth VVIP Suite' : "Inpatient Room Durability #{$i}"
                ),
                'slug' => $this->bilingual(
                    $isSentinel ? 'ruang-vvip-sentinel-durabilitas' : sprintf('kamar-durabilitas-%04d', $i),
                    $isSentinel ? 'durability-sentinel-vvip-suite' : sprintf('durability-room-%04d', $i)
                ),
                'tagline' => $this->bilingual("Kenyamanan perawatan tingkat tinggi #{$i}", "High-comfort inpatient care #{$i}"),
                'description' => $this->bilingual(
                    "<p>Detail lengkap ruang rawat inap nyaman dan higienis nomor {$i}.</p>",
                    "<p>Full details of comfortable hygienic inpatient room #{$i}.</p>"
                ),
                'room_size' => (24 + ($i % 30)).' m2',
                'bed_count' => (string) (1 + ($i % 4)),
                'max_companion' => (string) (1 + ($i % 2)),
                'image_path' => self::SAMPLE_IMAGE_PATH,
                'amenities' => json_encode([
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Oksigen Sentral', 'en' => 'Central Oxygen'], 'value' => null, 'show_in_comparison' => false],
                            ['name' => ['id' => 'Panggilan Perawat', 'en' => 'Nurse Call'], 'value' => null, 'show_in_comparison' => false],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'AC', 'en' => 'Air Conditioning'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Smart TV', 'en' => 'Smart TV'], 'value' => null, 'show_in_comparison' => false],
                        ],
                    ],
                ], JSON_UNESCAPED_UNICODE),
                'highlight_tags' => json_encode([
                    ['icon' => 'fa-solid fa-wifi', 'label' => ['id' => 'Wi-Fi Gratis', 'en' => 'Free Wi-Fi']],
                    ['icon' => 'fa-solid fa-tv', 'label' => ['id' => 'TV Pintar', 'en' => 'Smart TV']],
                ], JSON_UNESCAPED_UNICODE),
                'whatsapp_text' => $this->bilingual('Cek Ketersediaan Kamar', 'Check Room Availability'),
                'sort_order' => $i,
                'is_active' => ! $isInactive && ! $isTrashed,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now->copy()->subMinutes($i),
                'deleted_at' => $isTrashed ? $now->copy()->subSeconds($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('room_facilities', $rows);
        $sentinels['room'] = [
            'name_id' => 'Ruang VVIP Elisabeth Sentinel Durabilitas',
            'slug_id' => 'ruang-vvip-sentinel-durabilitas',
            'slug_en' => 'durability-sentinel-vvip-suite',
        ];

        return DB::table('room_facilities')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->limit(25)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedOnlineLibraries(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): void
    {
        $categories = [
            ['id' => 'Panduan Pasien', 'en' => 'Patient Guide'],
            ['id' => 'Edukasi Gizi', 'en' => 'Nutrition Education'],
            ['id' => 'Keselamatan Pasien', 'en' => 'Patient Safety'],
        ];

        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $isDraft = ! $isSentinel && $i > (int) ($count * 0.86) && $i <= (int) ($count * 0.94);
            $isTrashed = ! $isSentinel && $i > (int) ($count * 0.94);
            $cat = $categories[$i % count($categories)];

            $rows[] = [
                'title' => $this->bilingual(
                    $isSentinel ? 'Panduan Pasien Sentinel Durabilitas' : "Dokumen Perpustakaan Durabilitas #{$i}",
                    $isSentinel ? 'Durability Sentinel Patient Guide' : "Online Library Document Durability #{$i}"
                ),
                'slug' => $this->bilingual(
                    $isSentinel ? 'panduan-pasien-sentinel-durabilitas' : sprintf('perpustakaan-durabilitas-%04d', $i),
                    $isSentinel ? 'durability-sentinel-patient-guide' : sprintf('durability-library-%04d', $i)
                ),
                'description' => $this->bilingual(
                    "<p>Dokumen PDF edukasi pasien RS St. Elisabeth Semarang nomor {$i}.</p>",
                    "<p>Patient education PDF document of St. Elisabeth Hospital Semarang #{$i}.</p>"
                ),
                'category' => $this->bilingual($cat['id'], $cat['en']),
                'file_path' => self::SAMPLE_PDF_PATH,
                'file_name' => sprintf('dokumen-durabilitas-%04d.pdf', $i),
                'file_size' => 10240 + ($i * 128),
                'is_published' => ! $isDraft && ! $isTrashed,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now->copy()->subMinutes($i),
                'deleted_at' => $isTrashed ? $now->copy()->subSeconds($i) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => $isTrashed ? $actorUserId : null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => $isTrashed ? $actorEmail : null,
            ];
        }

        $this->chunkInsert('online_libraries', $rows);
        $sentinels['online_library'] = [
            'title_id' => 'Panduan Pasien Sentinel Durabilitas',
            'slug_id' => 'panduan-pasien-sentinel-durabilitas',
            'slug_en' => 'durability-sentinel-patient-guide',
        ];
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedSiteThemes(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): void
    {
        $presets = SiteThemePreset::cases();
        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $isActiveSentinel = $i === 1;
            $isSwapCandidate = $i === 2;
            $preset = $isActiveSentinel
                ? SiteThemePreset::Christmas
                : ($isSwapCandidate ? SiteThemePreset::LunarNewYear : $presets[$i % count($presets)]);

            $campaignVersion = $isActiveSentinel
                ? 'durability-christmas-live-v1'
                : ($isSwapCandidate ? 'durability-lunar-swap-v1' : sprintf('%s-durability-v%04d', $preset->value, $i));

            $name = $isActiveSentinel
                ? 'Tema Sentinel Natal Aktif Durabilitas'
                : ($isSwapCandidate ? 'Tema Sentinel Imlek Siap Tukar Durabilitas' : "Tema Musiman Durabilitas #{$i}");

            $startsAt = $isActiveSentinel ? $now->copy()->subDays(5) : null;
            $endsAt = $isActiveSentinel ? $now->copy()->addDays(30) : null;

            $rows[] = [
                'name' => $name,
                'theme_key' => $preset->value,
                'campaign_version' => $campaignVersion,
                'is_active' => $isActiveSentinel,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'snow_enabled' => true,
                'ornaments_enabled' => true,
                'greeting_modal_enabled' => true,
                'greeting_badge' => $this->bilingual("Ucapan {$preset->value} #{$i}", "{$preset->value} Greeting #{$i}"),
                'greeting_title' => $this->bilingual(
                    $isActiveSentinel ? 'Selamat Natal Durabilitas RS Elisabeth' : ($isSwapCandidate ? 'Selamat Tahun Baru Imlek Durabilitas' : "Ucapan Tema #{$i}"),
                    $isActiveSentinel ? 'Merry Christmas Durability St. Elisabeth' : ($isSwapCandidate ? 'Happy Lunar New Year Durability' : "Theme Greeting #{$i}")
                ),
                'greeting_message' => $this->bilingual(
                    "Damai sejahtera dan kesehatan menyertai Anda sekeluarga (edisi {$i}).",
                    "May peace and health be with you and your family (edition {$i})."
                ),
                'greeting_artwork_path' => null,
                'greeting_artwork_alt' => null,
                'greeting_frequency_hours' => 24,
                'start_notified_at' => null,
                'end_notified_at' => null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'deleted_by_user_id' => null,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'deleted_by' => null,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now->copy()->subMinutes($i),
                'deleted_at' => null,
            ];
        }

        $this->chunkInsert('site_themes', $rows);
        $sentinels['site_theme'] = [
            'active_name' => 'Tema Sentinel Natal Aktif Durabilitas',
            'active_key' => SiteThemePreset::Christmas->value,
            'active_version' => 'durability-christmas-live-v1',
            'swap_name' => 'Tema Sentinel Imlek Siap Tukar Durabilitas',
            'swap_key' => SiteThemePreset::LunarNewYear->value,
            'swap_version' => 'durability-lunar-swap-v1',
        ];
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedFeedbacks(int $count, Carbon $now, ?int $actorUserId, string $actorEmail, array &$sentinels): void
    {
        $statuses = ['baru', 'diproses', 'selesai'];
        $priorities = ['low', 'medium', 'high', 'critical'];
        $relations = ['Pasien Sendiri', 'Orang Tua', 'Pasangan', 'Anak', 'Keluarga Lain'];

        $feedbackRows = [];
        for ($i = 1; $i <= $count; $i++) {
            $status = $statuses[$i % count($statuses)];
            $priority = $priorities[$i % count($priorities)];
            $submittedAt = $now->copy()->subDays($i % 330)->subMinutes($i % 600);
            $ticket = sprintf('FB-2026%02d%02d-DR%04d', $submittedAt->month, $submittedAt->day, $i);
            $unit = self::HOSPITAL_UNITS[$i % count(self::HOSPITAL_UNITS)];
            $isSentinel = $i === 1;

            $feedbackRows[] = [
                'ticket_number' => $isSentinel ? 'FB-20261218-SNTL01' : $ticket,
                'reporter_name' => $isSentinel ? 'RahasiaSentinelPelaporPII' : "Pelapor Uji Durabilitas {$i}",
                'relation_to_patient' => $relations[$i % count($relations)],
                'relation_other' => null,
                'patient_name' => $isSentinel ? 'RahasiaSentinelPasienPII' : "Pasien Uji Durabilitas {$i}",
                'phone_number' => sprintf('0812%08d', 10000000 + $i),
                'category_other' => null,
                'complaint_detail' => "Detail masukan pasien uji beban nomor {$i} pada unit {$unit}.",
                'expected_solution' => "Usulan perbaikan alur pelayanan nomor {$i}.",
                'locale' => $i % 5 === 0 ? 'en' : 'id',
                'source' => 'web_public',
                'submitted_at' => $submittedAt,
                'status' => $status,
                'priority' => $priority,
                'assigned_unit' => $unit,
                'assigned_unit_other' => null,
                'sla_due_at' => $submittedAt->copy()->addDays(3),
                'resolved_at' => $status === 'selesai' ? $submittedAt->copy()->addHours(18) : null,
                'internal_note' => $status !== 'baru' ? "Koordinasi internal unit {$unit} tercatat untuk tiket #{$i}." : null,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
                'deleted_at' => null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
            ];
        }

        $this->chunkInsert('feedbacks', $feedbackRows);

        $feedbackIds = DB::table('feedbacks')
            ->orderBy('id')
            ->pluck('id', 'ticket_number')
            ->all();

        $catRows = [];
        $followupRows = [];
        $idx = 0;
        foreach ($feedbackIds as $ticket => $fid) {
            $idx++;
            $catRows[] = [
                'feedback_id' => (int) $fid,
                'category' => self::FEEDBACK_CATEGORIES[$idx % count(self::FEEDBACK_CATEGORIES)],
            ];

            if ($idx % 3 !== 0) {
                $unit = self::HOSPITAL_UNITS[$idx % count(self::HOSPITAL_UNITS)];
                $followupRows[] = [
                    'feedback_id' => (int) $fid,
                    'actor_user_id' => $actorUserId,
                    'actor_name' => 'Super Admin',
                    'status_from' => 'baru',
                    'status_to' => $idx % 2 === 0 ? 'selesai' : 'diproses',
                    'priority_from' => 'medium',
                    'priority_to' => $idx % 4 === 0 ? 'high' : 'medium',
                    'assigned_unit_from' => null,
                    'assigned_unit_to' => $unit,
                    'sla_due_at_from' => null,
                    'sla_due_at_to' => $now->copy()->addDays(2),
                    'note' => "Tindak lanjut unit {$unit} selesai diverifikasi.",
                    'created_at' => $now->copy()->subHours($idx % 200),
                ];
            }
        }

        $this->chunkInsert('feedback_categories', $catRows);
        $this->chunkInsert('feedback_followups', $followupRows);

        $sentinels['feedback'] = [
            'ticket' => 'FB-20261218-SNTL01',
            'pii_canary' => 'RahasiaSentinelPelaporPII',
        ];
    }

    private function seedQuestionnairesAndBaselines(int $count, Carbon $now, ?int $actorUserId, string $actorEmail): void
    {
        $units = array_keys(QuestionnaireDefinition::QUESTIONS);
        $ages = QuestionnaireDefinition::DEMOGRAPHICS['age_groups'];
        $genders = QuestionnaireDefinition::DEMOGRAPHICS['genders'];
        $payments = QuestionnaireDefinition::DEMOGRAPHICS['payments'];
        $year = (int) $now->year;

        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $unit = $units[$i % count($units)];
            $month = (($i - 1) % 12) + 1;
            $day = min(28, (($i - 1) % 28) + 1);
            $submittedAt = Carbon::create($year, $month, $day, 8 + ($i % 10), $i % 60, 0, 'Asia/Jakarta');
            if ($submittedAt->greaterThan($now)) {
                $submittedAt = $now->copy()->subHours($i % 120);
            }

            $questions = QuestionnaireDefinition::QUESTIONS[$unit];
            $ratings = [];
            $positive = 0;
            $total = count($questions);
            $qIdx = 0;
            foreach ($questions as $qCode => $scaleKey) {
                $qIdx++;
                // Variasikan skor realistis (~78% positif: index 2 atau 3, ~22% negatif: index 0 atau 1).
                $tier = (($i + $qIdx) % 9 === 0) ? 0 : ((($i + $qIdx) % 5 === 0) ? 1 : ((($i + $qIdx) % 2 === 0) ? 3 : 2));
                $ratings[$qCode] = QuestionnaireDefinition::SCALES[$scaleKey][$tier];
                if ($tier >= 2) {
                    $positive++;
                }
            }

            $rows[] = [
                'questionnaire_type' => $unit,
                'age_group' => $ages[$i % count($ages)],
                'gender' => $genders[$i % count($genders)],
                'payment_method' => $payments[$i % count($payments)],
                'ratings' => json_encode($ratings, JSON_UNESCAPED_UNICODE),
                'positive_answers_count' => $positive,
                'total_answers_count' => $total,
                'suggestions' => $i % 3 === 0 ? "Saran layanan {$unit} durabilitas #{$i}: pertahankan keramahan petugas." : null,
                'locale' => $i % 6 === 0 ? 'en' : 'id',
                'source' => 'qr_barcode',
                'submitted_at' => $submittedAt,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
                'deleted_at' => null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
            ];
        }

        $this->chunkInsert('questionnaire_responses', $rows);

        // 36 baseline bulanan (12 bulan x 3 unit, menggunakan kode pertanyaan pertama tiap unit).
        $baselineRows = [];
        foreach ($units as $unitIdx => $unit) {
            $firstQuestionCode = array_key_first(QuestionnaireDefinition::QUESTIONS[$unit]);
            if ($firstQuestionCode === null) {
                continue;
            }
            for ($month = 1; $month <= 12; $month++) {
                $baselineRows[] = [
                    'year' => $year,
                    'month' => $month,
                    'questionnaire_type' => $unit,
                    'question_code' => $firstQuestionCode,
                    'positive_percent' => round(80 + (($month + $unitIdx) % 15) + 0.25, 2),
                    'respondent_count' => 100 + ($month * 5),
                    'positive_count' => 85 + ($month * 4),
                    'source_note' => 'Durability Baseline Seed',
                    'created_at' => $now,
                    'updated_at' => $now,
                    'deleted_at' => null,
                    'created_by_user_id' => $actorUserId,
                    'updated_by_user_id' => $actorUserId,
                    'created_by' => $actorEmail,
                    'updated_by' => $actorEmail,
                ];
            }
        }

        $this->chunkInsert('questionnaire_monthly_baselines', $baselineRows);
    }

    /**
     * @param  list<int>  $leadTopicIds
     * @param  list<int>  $promoIds
     * @param  list<int>  $facilityIds
     * @param  list<int>  $roomIds
     * @param  array<string, mixed>  $sentinels
     */
    private function seedCrmLeadsAndActivities(
        int $count,
        array $leadTopicIds,
        array $promoIds,
        array $facilityIds,
        array $roomIds,
        Carbon $now,
        ?int $actorUserId,
        string $actorEmail,
        array &$sentinels,
    ): void {
        $statuses = ['new', 'contacted', 'qualified', 'converted', 'closed'];
        $sourceTypes = ['general', 'promotion', 'facility_service', 'room_facility'];

        $leadRows = [];
        for ($i = 1; $i <= $count; $i++) {
            $isSentinel = $i === 1;
            $status = $isSentinel ? 'new' : $statuses[$i % count($statuses)];
            $sourceType = $isSentinel ? 'general' : $sourceTypes[$i % count($sourceTypes)];
            $submittedAt = $now->copy()->subDays($i % 180)->subMinutes($i % 600);

            // Patuhi CHECK constraint crm_leads_source_exclusivity_check:
            // general -> source_id NULL, lead_topic_id terisi; non-general -> lead_topic_id NULL, source_id terisi.
            $sourceId = null;
            $leadTopicId = null;
            if ($sourceType === 'general') {
                $leadTopicId = $leadTopicIds !== [] ? $leadTopicIds[$i % count($leadTopicIds)] : null;
            } elseif ($sourceType === 'promotion') {
                $sourceId = $promoIds !== [] ? $promoIds[$i % count($promoIds)] : null;
            } elseif ($sourceType === 'facility_service') {
                $sourceId = $facilityIds !== [] ? $facilityIds[$i % count($facilityIds)] : null;
            } else {
                $sourceId = $roomIds !== [] ? $roomIds[$i % count($roomIds)] : null;
            }

            $leadRows[] = [
                'lead_code' => $isSentinel ? 'LD-20261218-SNTL01' : sprintf('LD-2026%02d%02d-%05d', $submittedAt->month, $submittedAt->day, $i),
                'full_name' => $isSentinel ? 'Prospek Sentinel Durabilitas' : "Calon Pasien Durabilitas {$i}",
                'phone_number' => sprintf('0813%08d', 20000000 + $i),
                'email' => sprintf('prospek.durability.%04d@example.test', $i),
                'message' => "Permintaan informasi layanan rumah sakit uji beban nomor {$i}.",
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_title_snapshot' => "Referensi {$sourceType} #{$i}",
                'utm_source' => $i % 3 === 0 ? 'instagram' : 'website',
                'utm_campaign' => 'durability-2026',
                'locale' => $i % 5 === 0 ? 'en' : 'id',
                'source_channel' => 'web_form',
                'status' => $status,
                'assigned_to_user_id' => $actorUserId,
                'follow_up_note' => $status !== 'new' ? "Sudah dihubungi tim marketing untuk prospek #{$i}." : null,
                'submitted_at' => $submittedAt,
                'contacted_at' => in_array($status, ['contacted', 'qualified', 'converted', 'closed'], true) ? $submittedAt->copy()->addHours(2) : null,
                'qualified_at' => in_array($status, ['qualified', 'converted'], true) ? $submittedAt->copy()->addHours(6) : null,
                'converted_at' => $status === 'converted' ? $submittedAt->copy()->addDay() : null,
                'closed_at' => $status === 'closed' ? $submittedAt->copy()->addDays(2) : null,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
                'deleted_at' => null,
                'lead_topic_id' => $leadTopicId,
            ];
        }

        $this->chunkInsert('crm_leads', $leadRows);

        $leadIds = DB::table('crm_leads')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $activityRows = [];
        foreach ($leadIds as $idx => $lid) {
            $activityRows[] = [
                'lead_id' => (int) $lid,
                'type' => LeadActivity::TYPE_RECEIVED,
                'from_status' => null,
                'to_status' => 'new',
                'note' => 'Prospek diterima dari formulir publik website.',
                'user_id' => $actorUserId,
                'created_at' => $now->copy()->subMinutes($idx % 500),
                'updated_at' => $now->copy()->subMinutes($idx % 500),
            ];
        }

        $this->chunkInsert('lead_activities', $activityRows);
        $sentinels['crm_lead'] = [
            'lead_code' => 'LD-20261218-SNTL01',
            'full_name' => 'Prospek Sentinel Durabilitas',
        ];
    }

    /**
     * @param  array<string, mixed>  $sentinels
     */
    private function seedDynamicFormsAndSubmissions(
        int $formCount,
        int $submissionCount,
        Carbon $now,
        ?int $actorUserId,
        string $actorEmail,
        array &$sentinels,
    ): void {
        /** @var DynamicFormVersionService $versionService */
        $versionService = app(DynamicFormVersionService::class);

        $sentinelForm = DynamicForm::withoutEvents(function () use ($actorUserId, $actorEmail): DynamicForm {
            return DynamicForm::create([
                'title' => 'Survei Kepuasan Layanan Durabilitas Sentinel',
                'slug' => 'survei-durabilitas-sentinel',
                'public_token' => DynamicForm::generatePublicToken(),
                'description' => '<p>Formulir dinamis multi-bagian untuk uji ketahanan analitik, filter GIN JSONB, dan unggah lampiran privat.</p>',
                'mode' => DynamicFormMode::Questionnaire,
                'locale' => 'id',
                'status' => DynamicFormStatus::Draft,
                'allow_multiple_submissions' => true,
                'is_public_listed' => false,
                'ticket_prefix' => 'DRF',
                'confirmation_message' => 'Terima kasih, jawaban survei durabilitas Anda berhasil disimpan di CMS.',
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
            ]);
        });

        $versionService->syncDraftStructure($sentinelForm, [
            [
                'section_key' => 'sec_identitas',
                'title' => 'Data Kunjungan',
                'description' => 'Lengkapi informasi dasar kunjungan Anda.',
                'fields' => [
                    [
                        'field_key' => 'nama_responden',
                        'type' => 'short_text',
                        'label' => 'Nama Lengkap Responden',
                        'is_required' => true,
                        'options' => ['subtype' => 'text'],
                    ],
                    [
                        'field_key' => 'unit_kunjungan',
                        'type' => 'radio',
                        'label' => 'Unit layanan yang dikunjungi',
                        'is_required' => true,
                        'options' => [
                            'choices' => [
                                ['key' => 'poli_jantung', 'label' => 'Poli Jantung'],
                                ['key' => 'poli_anak', 'label' => 'Poli Anak'],
                                ['key' => 'radiologi', 'label' => 'Radiologi'],
                                ['key' => 'farmasi', 'label' => 'Farmasi'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'section_key' => 'sec_penilaian',
                'title' => 'Penilaian & Lampiran',
                'description' => 'Nilai pengalaman Anda dan tambahkan bukti lampiran opsional.',
                'fields' => [
                    [
                        'field_key' => 'skor_layanan',
                        'type' => 'rating',
                        'label' => 'Penilaian keseluruhan layanan',
                        'is_required' => true,
                        'options' => ['max_stars' => 5, 'icon' => 'star'],
                    ],
                    [
                        'field_key' => 'saran_singkat',
                        'type' => 'long_text',
                        'label' => 'Saran pengembangan layanan',
                        'is_required' => false,
                    ],
                    [
                        'field_key' => 'lampiran_bukti',
                        'type' => 'file_upload',
                        'label' => 'Lampiran Dokumen Pendukung (Opsional)',
                        'is_required' => false,
                        'options' => [
                            'allowed_extensions' => ['png', 'jpg', 'jpeg', 'pdf'],
                            'max_file_size_mb' => 2,
                            'max_files' => 1,
                        ],
                    ],
                ],
            ],
        ], false);

        $publishedVersion = $versionService->publishDraftVersion($sentinelForm, $actorEmail);

        // Buat form tambahan variatif (published, draft, closed).
        for ($f = 2; $f <= $formCount; $f++) {
            $mode = $f % 3 === 0 ? DynamicFormMode::Feedback : DynamicFormMode::Questionnaire;
            $form = DynamicForm::withoutEvents(function () use ($f, $mode, $actorUserId, $actorEmail): DynamicForm {
                return DynamicForm::create([
                    'title' => "Formulir Kustom Durabilitas #{$f}",
                    'slug' => sprintf('formulir-durabilitas-%02d', $f),
                    'public_token' => DynamicForm::generatePublicToken(),
                    'description' => "<p>Formulir tambahan uji durabilitas katalog nomor {$f}.</p>",
                    'mode' => $mode,
                    'locale' => $f % 4 === 0 ? 'en' : 'id',
                    'status' => DynamicFormStatus::Draft,
                    'allow_multiple_submissions' => true,
                    'is_public_listed' => false,
                    'ticket_prefix' => 'DFB',
                    'confirmation_message' => 'Terima kasih atas partisipasi Anda.',
                    'created_by_user_id' => $actorUserId,
                    'updated_by_user_id' => $actorUserId,
                    'created_by' => $actorEmail,
                    'updated_by' => $actorEmail,
                ]);
            });

            $versionService->syncDraftStructure($form, [
                [
                    'section_key' => 'sec_utama',
                    'title' => 'Pertanyaan Utama',
                    'description' => 'Bagian utama survei.',
                    'fields' => [
                        [
                            'field_key' => 'komentar',
                            'type' => 'short_text',
                            'label' => 'Komentar Singkat',
                            'is_required' => true,
                            'options' => ['subtype' => 'text'],
                        ],
                    ],
                ],
            ], false);

            if ($f <= 10) {
                $versionService->publishDraftVersion($form, $actorEmail);
            } elseif ($f >= $formCount - 1) {
                $versionService->publishDraftVersion($form, $actorEmail);
                $form->updateQuietly(['status' => DynamicFormStatus::Closed]);
            }
        }

        // Bulk insert 800 submissions + ~3.200 normalized answers untuk sentinelForm (uji GIN JSONB analytics).
        $units = ['poli_jantung', 'poli_anak', 'radiologi', 'farmasi'];
        $subRows = [];
        for ($i = 1; $i <= $submissionCount; $i++) {
            $submittedAt = $now->copy()->subDays($i % 120)->subMinutes($i % 720);
            $unitVal = $units[$i % count($units)];
            $scoreVal = 1 + ($i % 5);
            $answersPayload = [
                'nama_responden' => "Responden Durabilitas {$i}",
                'unit_kunjungan' => $unitVal,
                'skor_layanan' => $scoreVal,
                'saran_singkat' => "Saran responden survei kustom nomor {$i}.",
            ];

            $subRows[] = [
                'dynamic_form_id' => $sentinelForm->id,
                'dynamic_form_version_id' => $publishedVersion->id,
                'ticket_number' => sprintf('DRF-2026%02d%02d-%05d', $submittedAt->month, $submittedAt->day, $i),
                'status' => null,
                'internal_note' => null,
                'answers' => json_encode($answersPayload, JSON_UNESCAPED_UNICODE),
                'locale' => 'id',
                'source' => 'web_public',
                'respondent_identifier_hash' => hash('sha256', "durability-respondent-{$i}"),
                'submitted_at' => $submittedAt,
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
                'created_by' => $actorEmail,
                'updated_by' => $actorEmail,
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
                'deleted_at' => null,
            ];
        }

        $this->chunkInsert('dynamic_form_submissions', $subRows);

        $subs = DB::table('dynamic_form_submissions')
            ->where('dynamic_form_id', $sentinelForm->id)
            ->orderBy('id')
            ->get(['id', 'answers', 'submitted_at']);

        $answerRows = [];
        foreach ($subs as $sub) {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode((string) $sub->answers, true) ?: [];
            $ts = $sub->submitted_at;

            $answerRows[] = [
                'submission_id' => (int) $sub->id,
                'dynamic_form_id' => $sentinelForm->id,
                'dynamic_form_version_id' => $publishedVersion->id,
                'field_key' => 'nama_responden',
                'field_type' => 'short_text',
                'row_key' => null,
                'value_text' => (string) ($decoded['nama_responden'] ?? ''),
                'value_number' => null,
                'value_json' => json_encode((string) ($decoded['nama_responden'] ?? ''), JSON_UNESCAPED_UNICODE),
                'created_at' => $ts,
            ];
            $answerRows[] = [
                'submission_id' => (int) $sub->id,
                'dynamic_form_id' => $sentinelForm->id,
                'dynamic_form_version_id' => $publishedVersion->id,
                'field_key' => 'unit_kunjungan',
                'field_type' => 'radio',
                'row_key' => null,
                'value_text' => (string) ($decoded['unit_kunjungan'] ?? ''),
                'value_number' => null,
                'value_json' => json_encode((string) ($decoded['unit_kunjungan'] ?? ''), JSON_UNESCAPED_UNICODE),
                'created_at' => $ts,
            ];
            $answerRows[] = [
                'submission_id' => (int) $sub->id,
                'dynamic_form_id' => $sentinelForm->id,
                'dynamic_form_version_id' => $publishedVersion->id,
                'field_key' => 'skor_layanan',
                'field_type' => 'rating',
                'row_key' => null,
                'value_text' => (string) ($decoded['skor_layanan'] ?? ''),
                'value_number' => (int) ($decoded['skor_layanan'] ?? 0),
                'value_json' => json_encode((int) ($decoded['skor_layanan'] ?? 0)),
                'created_at' => $ts,
            ];
            $answerRows[] = [
                'submission_id' => (int) $sub->id,
                'dynamic_form_id' => $sentinelForm->id,
                'dynamic_form_version_id' => $publishedVersion->id,
                'field_key' => 'saran_singkat',
                'field_type' => 'long_text',
                'row_key' => null,
                'value_text' => (string) ($decoded['saran_singkat'] ?? ''),
                'value_number' => null,
                'value_json' => json_encode((string) ($decoded['saran_singkat'] ?? ''), JSON_UNESCAPED_UNICODE),
                'created_at' => $ts,
            ];
        }

        $this->chunkInsert('dynamic_form_submission_answers', $answerRows);

        $sentinels['dynamic_form'] = [
            'id' => $sentinelForm->id,
            'slug' => $sentinelForm->slug,
            'public_token' => $sentinelForm->public_token,
            'title' => $sentinelForm->title,
            'submissions_count' => $submissionCount,
        ];
    }

    private function bilingual(string $id, string $en): string
    {
        return (string) json_encode(['id' => $id, 'en' => $en], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function chunkInsert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
