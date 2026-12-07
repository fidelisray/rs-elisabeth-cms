<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Enums\FeedbackPriority;
use App\Enums\HospitalComplaintUnit;
use App\Http\Requests\Api\Cms\StoreFeedbackApiRequest;
use App\Http\Requests\Api\Cms\StoreQuestionnaireApiRequest;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\Feedback;
use App\Models\FeedbackFollowup;
use App\Models\LeadActivity;
use App\Models\QuestionnaireResponse;
use App\Models\Role;
use App\Models\User;
use App\Observers\WebFrontendWebhookObserver;
use App\Services\DashboardKpiService;
use App\Services\QuestionnaireAnalyticsService;
use App\Support\QuestionnaireDefinition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeder standalone data simulasi presentasi Direksi (bebas PII nyata):
 * - 240 Kuesioner Kepuasan Pasien (Rawat Jalan 84, Rawat Inap 78, IGD 78) lintas 4 periode grafik
 * - 40 Kritik & Saran Pasien lengkap dengan kategori, seluruh 5 status SLA, & timeline FeedbackFollowup
 * - 24 Prospek Pasien (CrmLead) lintas 5 tahap pipeline lengkap dengan timeline LeadActivity
 *
 * Tidak pernah didaftarkan di DatabaseSeeder dan dilindungi guard produksi (opt-in eksplisit).
 */
class PresentationDemoSeeder extends Seeder
{
    public const DEMO_MARKER = 'presentation_demo_seeder';

    /**
     * @var list<string>
     */
    private const SIMULATED_NAMES = [
        'Budi Santoso',
        'Rina Wulandari',
        'Agus Prasetyo',
        'Dewi Kartika',
        'Hendra Wijaya',
        'Siti Nurhaliza',
        'Yosef Kurniawan',
        'Maria Christina',
        'Slamet Raharjo',
        'Lestari Handayani',
        'Dwi Saputra',
        'Indah Permatasari',
        'Antonius Wibowo',
        'Ratna Puspita',
        'Eko Setiawan',
        'Yuliana Susanti',
        'Fajar Nugroho',
        'Novi Anggraini',
        'Wahyu Hidayat',
        'Theresia Utami',
        'Bayu Mahendra',
        'Sri Wahyuni',
        'Rizky Ramadhan',
        'Clara Septiani',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const STRONG_ASPECTS = [
        'rawat-jalan' => ['doctor_explanation', 'staff_friendliness', 'examination_room_comfort'],
        'rawat-inap' => ['nurse_care_quality', 'room_cleanliness', 'doctor_explanation'],
        'igd' => ['speed_triage_arrival', 'medical_explanation', 'staff_responsiveness'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ATTENTION_ASPECTS = [
        'rawat-jalan' => ['doctor_schedule_punctuality', 'parking_staff', 'waiting_room_comfort'],
        'rawat-inap' => ['food_quality', 'environment_peace', 'doctor_visit_frequency'],
        'igd' => ['waiting_time_acceptable', 'waiting_area_comfort', 'family_information_clarity'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const QUESTIONNAIRE_SUGGESTIONS = [
        'rawat-jalan' => [
            'Pelayanan dokter dan perawat poliklinik sangat ramah, mohon ketepatan jam praktik dokter terus dijaga.',
            'Ruang periksa bersih dan nyaman, namun kapasitas kursi tunggu pagi hari di poliklinik penyakit dalam perlu ditambah.',
            'Alur pendaftaran online sangat membantu mempersingkat antrean, terima kasih RS St. Elisabeth.',
            'Mohon penataan area parkir kendaraan roda empat pada jam sibuk pagi agar pasien lansia lebih mudah turun.',
            'Penjelasan dokter sangat jelas dan mudah dipahami oleh pasien serta keluarga.',
            'Waktu tunggu pengambilan obat di farmasi rawat jalan sudah membaik, semoga dapat dipertahankan.',
            'Petugas pendaftaran dan perawat poli sangat sigap membantu pasien baru.',
            'Mohon informasi estimasi waktu panggilan dokter ditampilkan lebih jelas di layar antrean poliklinik.',
        ],
        'rawat-inap' => [
            'Perawat bangsal sangat telaten, ramah, dan responsif setiap kali keluarga membutuhkan bantuan.',
            'Kebersihan kamar rawat inap sangat terjaga, menu diet pasien mohon dibuat sedikit lebih variatif.',
            'Penjelasan dokter saat visite sangat menenangkan keluarga pasien, terima kasih atas pelayanannya.',
            'Mohon koordinasi jam visite dokter agar keluarga dapat hadir mendampingi saat penjelasan kondisi medis.',
            'Suasana ruang perawatan cukup nyaman, namun kebisingan koridor pada malam hari mohon lebih diperhatikan.',
            'Pelayanan gizi dan ketepatan pengantaran makanan pasien sudah baik dan higienis.',
            'Proses administrasi kepulangan pasien berjalan lancar dengan panduan petugas yang jelas.',
            'Fasilitas kamar lengkap dan terawat, sangat membantu masa pemulihan pasien.',
        ],
        'igd' => [
            'Penanganan triase saat pasien tiba sangat cepat dan dokter jaga segera memberikan tindakan awal.',
            'Respons perawat IGD luar biasa sigap, namun ruang tunggu keluarga di luar IGD terasa cukup padat saat malam.',
            'Penjelasan kondisi gawat darurat dan prosedur tindakan oleh dokter IGD sangat informatif.',
            'Mohon informasi berkala kepada keluarga yang menunggu di luar agar tidak cemas menunggu hasil pemeriksaan.',
            'Pelayanan IGD sangat profesional dan menenangkan pasien yang sedang kesakitan.',
            'Waktu tunggu hasil laboratorium cito dan transfer ke ruang rawat inap diharapkan dapat lebih dipercepat.',
            'Terima kasih tim IGD RS St. Elisabeth atas penanganan cepat dan penuh empati.',
            'Akses informasi biaya awal serta prosedur rujukan rawat inap sudah dijelaskan dengan baik oleh petugas.',
        ],
    ];

    public function run(): void
    {
        $allowProduction = filter_var(
            (string) env('ALLOW_PRESENTATION_DEMO_SEED', 'false'),
            FILTER_VALIDATE_BOOLEAN,
        );

        $result = self::seedDemoData($allowProduction);

        if ($this->command !== null) {
            $this->command->info(sprintf(
                'PresentationDemoSeeder selesai: Kuesioner +%d (aktif %d), Kritik & Saran +%d (aktif %d), Prospek Pasien +%d (aktif %d).',
                $result['created']['questionnaires'],
                $result['active']['questionnaires'],
                $result['created']['feedbacks'],
                $result['active']['feedbacks'],
                $result['created']['crm_leads'],
                $result['active']['crm_leads'],
            ));
        }
    }

    /**
     * @return array{questionnaires: int, feedbacks: int, crm_leads: int}
     */
    public static function activeDemoCounts(): array
    {
        return [
            'questionnaires' => QuestionnaireResponse::query()
                ->where('created_by', self::DEMO_MARKER)
                ->count(),
            'feedbacks' => Feedback::query()
                ->where('created_by', self::DEMO_MARKER)
                ->count(),
            'crm_leads' => CrmLead::query()
                ->where('created_by', self::DEMO_MARKER)
                ->count(),
        ];
    }

    /**
     * @return array{
     *     created: array{questionnaires: int, feedbacks: int, crm_leads: int},
     *     skipped: array{questionnaires: bool, feedbacks: bool, crm_leads: bool},
     *     active: array{questionnaires: int, feedbacks: int, crm_leads: int}
     * }
     */
    public static function seedDemoData(bool $allowProduction = false): array
    {
        self::assertSafeEnvironment($allowProduction);

        $instance = new self;
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $existing = self::activeDemoCounts();

        $created = [
            'questionnaires' => 0,
            'feedbacks' => 0,
            'crm_leads' => 0,
        ];
        $skipped = [
            'questionnaires' => $existing['questionnaires'] > 0,
            'feedbacks' => $existing['feedbacks'] > 0,
            'crm_leads' => $existing['crm_leads'] > 0,
        ];

        WebFrontendWebhookObserver::withoutDispatching(function () use ($instance, $now, &$created, $skipped): void {
            DB::transaction(function () use ($instance, $now, &$created, $skipped): void {
                if (! $skipped['questionnaires']) {
                    $created['questionnaires'] = $instance->seedQuestionnaires($now);
                }

                if (! $skipped['feedbacks']) {
                    $created['feedbacks'] = $instance->seedFeedbacks($now);
                }

                if (! $skipped['crm_leads']) {
                    $created['crm_leads'] = $instance->seedCrmLeads($now);
                }
            });
        });

        QuestionnaireAnalyticsService::invalidateCache();
        DashboardKpiService::invalidateCache();

        return [
            'created' => $created,
            'skipped' => $skipped,
            'active' => self::activeDemoCounts(),
        ];
    }

    /**
     * Soft-delete khusus data simulasi bertanda DEMO_MARKER tanpa menyentuh data asli
     * dan tetap mematuhi HardDeleteGuard serta immutability FeedbackFollowup.
     *
     * @return array{questionnaires: int, feedbacks: int, crm_leads: int}
     */
    public static function clearDemoData(bool $allowProduction = false): array
    {
        self::assertSafeEnvironment($allowProduction);

        $deleted = [
            'questionnaires' => 0,
            'feedbacks' => 0,
            'crm_leads' => 0,
        ];

        WebFrontendWebhookObserver::withoutDispatching(function () use (&$deleted): void {
            DB::transaction(function () use (&$deleted): void {
                QuestionnaireResponse::query()
                    ->where('created_by', self::DEMO_MARKER)
                    ->get()
                    ->each(function (QuestionnaireResponse $item) use (&$deleted): void {
                        $item->delete();
                        $deleted['questionnaires']++;
                    });

                Feedback::query()
                    ->where('created_by', self::DEMO_MARKER)
                    ->get()
                    ->each(function (Feedback $item) use (&$deleted): void {
                        $item->delete();
                        $deleted['feedbacks']++;
                    });

                CrmLead::query()
                    ->where('created_by', self::DEMO_MARKER)
                    ->get()
                    ->each(function (CrmLead $item) use (&$deleted): void {
                        $item->delete();
                        $deleted['crm_leads']++;
                    });
            });
        });

        QuestionnaireAnalyticsService::invalidateCache();
        DashboardKpiService::invalidateCache();

        return $deleted;
    }

    public static function assertSafeEnvironment(bool $allowProduction = false): void
    {
        if (app()->isProduction() && ! $allowProduction) {
            throw new RuntimeException(
                'Aksi data demo presentasi diblokir pada APP_ENV=production demi keamanan. '
                .'Jika ini server pre-production/staging presentasi, jalankan ulang dengan flag --allow-production '
                .'atau set ALLOW_PRESENTATION_DEMO_SEED=true secara eksplisit.'
            );
        }
    }

    /**
     * Menyebarkan 240 respons kuesioner (Rawat Jalan 84, Rawat Inap 78, IGD 78)
     * melintasi seluruh 4 tab grafik (Hari 30d, Minggu 12w, Bulan 12m, Tahun 5y).
     */
    private function seedQuestionnaires(Carbon $now): int
    {
        $unitConfigs = [
            'rawat-jalan' => ['base_positive' => 0.89, 'extra_recent_days' => 14],
            'rawat-inap' => ['base_positive' => 0.90, 'extra_recent_days' => 8],
            'igd' => ['base_positive' => 0.85, 'extra_recent_days' => 8],
        ];

        $count = 0;

        foreach ($unitConfigs as $type => $unitConfig) {
            $slots = $this->buildQuestionnaireTimeSlots($now, $unitConfig['extra_recent_days']);
            $totalSlots = count($slots);

            foreach ($slots as $index => $slot) {
                $submittedAt = $slot['submitted_at'];
                $progress = $slot['progress'];

                $ratings = $this->generateQuestionnaireRatings(
                    type: $type,
                    basePositive: $unitConfig['base_positive'],
                    progress: $progress,
                    seedKey: sprintf('qa:%s:%d:%d', $type, $index, $totalSlots),
                );

                $ageGroup = $this->pickWeightedOption(
                    StoreQuestionnaireApiRequest::AGE_GROUPS,
                    $type === 'igd' ? [0.16, 0.62, 0.22] : ($type === 'rawat-inap' ? [0.10, 0.56, 0.34] : [0.12, 0.68, 0.20]),
                    sprintf('age:%s:%d', $type, $index),
                );
                $gender = $this->pickWeightedOption(
                    StoreQuestionnaireApiRequest::GENDERS,
                    [0.46, 0.54],
                    sprintf('gender:%s:%d', $type, $index),
                );
                $payment = $this->pickWeightedOption(
                    StoreQuestionnaireApiRequest::PAYMENTS,
                    $type === 'rawat-inap' ? [0.18, 0.52, 0.20, 0.10] : [0.24, 0.48, 0.18, 0.10],
                    sprintf('payment:%s:%d', $type, $index),
                );

                $suggestionsPool = self::QUESTIONNAIRE_SUGGESTIONS[$type];
                $includeSuggestion = $type === 'rawat-jalan' || ($index % 3 !== 2);
                $suggestion = $includeSuggestion
                    ? $suggestionsPool[$index % count($suggestionsPool)]
                    : null;

                $response = new QuestionnaireResponse([
                    'questionnaire_type' => $type,
                    'age_group' => $ageGroup,
                    'gender' => $gender,
                    'payment_method' => $payment,
                    'ratings' => $ratings,
                    'suggestions' => $suggestion,
                    'locale' => ($index % 10 === 0) ? 'en' : 'id',
                    'source' => 'qr_barcode',
                    'submitted_at' => $submittedAt,
                    'created_by' => self::DEMO_MARKER,
                ]);
                $response->created_at = $submittedAt;
                $response->updated_at = $submittedAt;
                $response->save();

                $count++;
            }
        }

        return $count;
    }

    /**
     * Membangun titik waktu deterministik:
     * - 30 hari terakhir (1/hari + extra pada hari-hari terbaru)
     * - 8 minggu tambahan (minggu ke-4 s.d. ke-11 lalu, 2/minggu)
     * - 9 bulan tambahan (bulan ke-3 s.d. ke-11 lalu, 2/bulan)
     * - 4 tahun historis tambahan (Y-4: 1, Y-3: 1, Y-2: 2, Y-1: 2)
     *
     * @return list<array{submitted_at: Carbon, progress: float}>
     */
    private function buildQuestionnaireTimeSlots(Carbon $now, int $extraRecentDays): array
    {
        $slots = [];

        // 1. Historis multi-tahun (Y-4 s.d. Y-1) -> 6 respons/unit
        $historicalYears = [
            ['years_ago' => 4, 'month' => 7, 'day' => 15, 'hour' => 10, 'progress' => 0.05],
            ['years_ago' => 3, 'month' => 7, 'day' => 18, 'hour' => 11, 'progress' => 0.20],
            ['years_ago' => 2, 'month' => 5, 'day' => 12, 'hour' => 9, 'progress' => 0.35],
            ['years_ago' => 2, 'month' => 10, 'day' => 19, 'hour' => 14, 'progress' => 0.42],
            ['years_ago' => 1, 'month' => 4, 'day' => 14, 'hour' => 10, 'progress' => 0.55],
            ['years_ago' => 1, 'month' => 9, 'day' => 22, 'hour' => 15, 'progress' => 0.62],
        ];
        foreach ($historicalYears as $item) {
            $year = $now->year - $item['years_ago'];
            $dt = Carbon::create($year, $item['month'], $item['day'], $item['hour'], 25, 0, $now->timezone);
            if ($dt->lessThan($now)) {
                $slots[] = ['submitted_at' => $dt, 'progress' => $item['progress']];
            }
        }

        // 2. Bulan ke-11 s.d. bulan ke-3 sebelum bulan berjalan -> 18 respons/unit
        $currentMonthStart = $now->copy()->startOfMonth()->startOfDay();
        for ($monthsAgo = 11; $monthsAgo >= 3; $monthsAgo--) {
            $monthAnchor = $currentMonthStart->copy()->subMonths($monthsAgo);
            $monthProgress = 0.65 + ((11 - $monthsAgo) / 11) * 0.18;

            $slots[] = [
                'submitted_at' => $monthAnchor->copy()->addDays(7)->setTime(9, 30),
                'progress' => $monthProgress,
            ];
            $slots[] = [
                'submitted_at' => $monthAnchor->copy()->addDays(20)->setTime(14, 15),
                'progress' => $monthProgress + 0.02,
            ];
        }

        // 3. Minggu ke-11 s.d. minggu ke-4 sebelum minggu berjalan -> 16 respons/unit
        $currentWeekStart = $now->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        for ($weeksAgo = 11; $weeksAgo >= 4; $weeksAgo--) {
            $weekAnchor = $currentWeekStart->copy()->subWeeks($weeksAgo);
            $weekProgress = 0.80 + ((11 - $weeksAgo) / 11) * 0.10;

            $slots[] = [
                'submitted_at' => $weekAnchor->copy()->addDays(1)->setTime(10, 15),
                'progress' => $weekProgress,
            ];
            $slots[] = [
                'submitted_at' => $weekAnchor->copy()->addDays(4)->setTime(15, 20),
                'progress' => $weekProgress + 0.01,
            ];
        }

        // 4. 30 hari terakhir (padat untuk grafik harian 14d Dasbor & 30d Kuesioner)
        for ($daysAgo = 29; $daysAgo >= 0; $daysAgo--) {
            $dayProgress = 0.88 + ((29 - $daysAgo) / 29) * 0.12;
            $baseHour = $daysAgo === 0 ? max(8, min(11, $now->hour - 1)) : (9 + ($daysAgo % 7));
            $primaryDt = $now->copy()->subDays($daysAgo)->setTime($baseHour, 10 + ($daysAgo % 40));
            if ($primaryDt->greaterThan($now)) {
                $primaryDt = $now->copy()->subMinutes(20 + $daysAgo);
            }

            $slots[] = [
                'submitted_at' => $primaryDt,
                'progress' => $dayProgress,
            ];

            if ($daysAgo < $extraRecentDays) {
                $secondHour = $daysAgo === 0 ? max(8, min(13, $now->hour)) : (13 + ($daysAgo % 6));
                $secondDt = $now->copy()->subDays($daysAgo)->setTime($secondHour, 5 + (($daysAgo * 7) % 45));
                if ($secondDt->greaterThan($now)) {
                    $secondDt = $now->copy()->subMinutes(5 + ($daysAgo * 2));
                }

                $slots[] = [
                    'submitted_at' => $secondDt,
                    'progress' => min(1.0, $dayProgress + 0.02),
                ];
            }
        }

        return $slots;
    }

    /**
     * @return array<string, string>
     */
    private function generateQuestionnaireRatings(
        string $type,
        float $basePositive,
        float $progress,
        string $seedKey,
    ): array {
        $questions = QuestionnaireDefinition::QUESTIONS[$type];
        $strongSet = self::STRONG_ASPECTS[$type] ?? [];
        $attentionSet = self::ATTENTION_ASPECTS[$type] ?? [];

        // Kurva tren naik organik dari -0.10 (historis awal) menuju +0.04 (bulan berjalan)
        $trendOffset = -0.10 + ($progress * 0.14);
        $ratings = [];

        foreach ($questions as $code => $scaleKey) {
            $scaleOptions = QuestionnaireDefinition::SCALES[$scaleKey];
            $aspectOffset = 0.0;

            if (in_array($code, $strongSet, true)) {
                $aspectOffset = 0.11;
            } elseif (in_array($code, $attentionSet, true)) {
                $aspectOffset = -0.19;
            }

            $positiveThreshold = max(0.55, min(0.98, $basePositive + $trendOffset + $aspectOffset));
            $roll = $this->deterministicRoll("{$seedKey}:{$code}:pos");
            $tierRoll = $this->deterministicRoll("{$seedKey}:{$code}:tier");

            if ($roll <= $positiveThreshold) {
                $ratings[$code] = $tierRoll <= 0.56 ? $scaleOptions[3] : $scaleOptions[2];
            } else {
                $ratings[$code] = $tierRoll <= 0.78 ? $scaleOptions[1] : $scaleOptions[0];
            }
        }

        return $ratings;
    }

    /**
     * Menyebarkan 40 tiket Kritik & Saran lengkap dengan seluruh 5 status SLA,
     * 4 prioritas, multi-kategori, dan timeline kronologis FeedbackFollowup.
     */
    private function seedFeedbacks(Carbon $now): int
    {
        $actor = $this->resolvePrimarySuperAdmin();
        $actorId = $actor?->getKey();
        $actorName = $actor?->name ?? 'Tim Mutu & Layanan Pelanggan';

        $scenarios = $this->feedbackScenarioMatrix();
        $templates = $this->feedbackContentTemplates();
        $relations = StoreFeedbackApiRequest::RELATIONS;
        $createdCount = 0;

        foreach ($scenarios as $idx => $scenario) {
            $tpl = $templates[$idx % count($templates)];
            $reporterName = self::SIMULATED_NAMES[$idx % count(self::SIMULATED_NAMES)];
            $relation = $relations[$idx % count($relations)];
            $relationOther = $relation === 'Lainnya' ? 'Keponakan Pasien' : null;
            $patientName = $relation === 'Diri Sendiri'
                ? $reporterName
                : self::SIMULATED_NAMES[($idx + 7) % count(self::SIMULATED_NAMES)];

            $priority = FeedbackPriority::from($scenario['priority']);
            $status = $scenario['status'];
            $slaProfile = $scenario['sla'];
            $unit = $tpl['unit'];

            [$submittedAt, $slaDueAt, $resolvedAt] = $this->computeFeedbackTimestamps(
                now: $now,
                priority: $priority,
                slaProfile: $slaProfile,
                daysAgoHint: $scenario['days_ago'],
                idx: $idx,
            );

            $ticketNumber = $this->allocateUniqueFeedbackTicket($submittedAt, $idx + 1);
            $categories = $tpl['categories'];
            $categoryOther = in_array('Lainnya', $categories, true)
                ? ($tpl['category_other'] ?? 'Papan Petunjuk Arah & Informasi')
                : null;

            $internalNote = match ($status) {
                'selesai' => sprintf(
                    'Koordinasi dengan kepala unit %s telah selesai dilaksanakan. Tindak lanjut perbaikan disampaikan kepada pelapor dan diverifikasi selesai.',
                    $unit->bakuLabel(),
                ),
                'diproses' => sprintf(
                    'Tiket telah didisposisikan ke unit %s untuk klarifikasi lapangan dan evaluasi perbaikan layanan.',
                    $unit->bakuLabel(),
                ),
                default => null,
            };

            $feedback = new Feedback([
                'ticket_number' => $ticketNumber,
                'reporter_name' => $reporterName,
                'relation_to_patient' => $relation,
                'relation_other' => $relationOther,
                'patient_name' => $patientName,
                'phone_number' => sprintf('08120000%04d', 1001 + $idx),
                'categories' => $categories,
                'category_other' => $categoryOther,
                'complaint_detail' => $tpl['detail'],
                'expected_solution' => $tpl['solution'],
                'locale' => ($idx % 12 === 0) ? 'en' : 'id',
                'source' => 'web_public',
                'submitted_at' => $submittedAt,
                'status' => $status,
                'priority' => $priority->value,
                'assigned_unit' => $status === 'baru' && $idx % 2 === 0 ? null : $unit->value,
                'assigned_unit_other' => null,
                'sla_due_at' => $slaDueAt,
                'resolved_at' => $resolvedAt,
                'internal_note' => $internalNote,
                'created_by' => self::DEMO_MARKER,
            ]);
            $feedback->created_at = $submittedAt;
            $feedback->updated_at = $resolvedAt ?? $submittedAt;
            $feedback->save();

            $this->seedFeedbackFollowups(
                feedback: $feedback,
                unit: $unit,
                priority: $priority,
                submittedAt: $submittedAt,
                slaDueAt: $slaDueAt,
                resolvedAt: $resolvedAt,
                actorId: $actorId,
                actorName: $actorName,
            );

            $createdCount++;
        }

        return $createdCount;
    }

    /**
     * 40 tiket terdistribusi:
     * - 26 selesai (22 tepat waktu, 4 terlambat)
     * - 9 diproses (5 on_track, 2 approaching, 2 breached incl. 1 critical)
     * - 5 baru (3 on_track, 1 approaching high, 1 breached critical)
     *
     * @return list<array{status: string, priority: string, sla: string, days_ago: int}>
     */
    private function feedbackScenarioMatrix(): array
    {
        return [
            // 5 Baru
            ['status' => 'baru', 'priority' => 'critical', 'sla' => 'breached', 'days_ago' => 1],
            ['status' => 'baru', 'priority' => 'high', 'sla' => 'approaching', 'days_ago' => 1],
            ['status' => 'baru', 'priority' => 'high', 'sla' => 'on_track', 'days_ago' => 0],
            ['status' => 'baru', 'priority' => 'medium', 'sla' => 'on_track', 'days_ago' => 0],
            ['status' => 'baru', 'priority' => 'low', 'sla' => 'on_track', 'days_ago' => 0],

            // 9 Diproses
            ['status' => 'diproses', 'priority' => 'critical', 'sla' => 'breached', 'days_ago' => 2],
            ['status' => 'diproses', 'priority' => 'high', 'sla' => 'breached', 'days_ago' => 3],
            ['status' => 'diproses', 'priority' => 'high', 'sla' => 'approaching', 'days_ago' => 2],
            ['status' => 'diproses', 'priority' => 'medium', 'sla' => 'approaching', 'days_ago' => 2],
            ['status' => 'diproses', 'priority' => 'high', 'sla' => 'on_track', 'days_ago' => 1],
            ['status' => 'diproses', 'priority' => 'medium', 'sla' => 'on_track', 'days_ago' => 1],
            ['status' => 'diproses', 'priority' => 'medium', 'sla' => 'on_track', 'days_ago' => 1],
            ['status' => 'diproses', 'priority' => 'low', 'sla' => 'on_track', 'days_ago' => 2],
            ['status' => 'diproses', 'priority' => 'low', 'sla' => 'on_track', 'days_ago' => 2],

            // 4 Selesai Terlambat
            ['status' => 'selesai', 'priority' => 'critical', 'sla' => 'resolved_late', 'days_ago' => 18],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_late', 'days_ago' => 27],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_late', 'days_ago' => 42],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_late', 'days_ago' => 64],

            // 22 Selesai Tepat Waktu (tersebar lintas 90 hari terakhir)
            ['status' => 'selesai', 'priority' => 'critical', 'sla' => 'resolved_on_time', 'days_ago' => 4],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_on_time', 'days_ago' => 5],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 6],
            ['status' => 'selesai', 'priority' => 'low', 'sla' => 'resolved_on_time', 'days_ago' => 8],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 10],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_on_time', 'days_ago' => 12],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 14],
            ['status' => 'selesai', 'priority' => 'low', 'sla' => 'resolved_on_time', 'days_ago' => 16],
            ['status' => 'selesai', 'priority' => 'critical', 'sla' => 'resolved_on_time', 'days_ago' => 20],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 22],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_on_time', 'days_ago' => 25],
            ['status' => 'selesai', 'priority' => 'low', 'sla' => 'resolved_on_time', 'days_ago' => 28],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 33],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_on_time', 'days_ago' => 38],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 45],
            ['status' => 'selesai', 'priority' => 'low', 'sla' => 'resolved_on_time', 'days_ago' => 50],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_on_time', 'days_ago' => 54],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 60],
            ['status' => 'selesai', 'priority' => 'low', 'sla' => 'resolved_on_time', 'days_ago' => 68],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 74],
            ['status' => 'selesai', 'priority' => 'high', 'sla' => 'resolved_on_time', 'days_ago' => 80],
            ['status' => 'selesai', 'priority' => 'medium', 'sla' => 'resolved_on_time', 'days_ago' => 86],
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: ?Carbon}
     */
    private function computeFeedbackTimestamps(
        Carbon $now,
        FeedbackPriority $priority,
        string $slaProfile,
        int $daysAgoHint,
        int $idx,
    ): array {
        $slaHours = $priority->slaHours();
        $approachingHours = $priority->approachingHours();

        if ($slaProfile === 'breached') {
            $overdueHours = 4 + ($idx % 7);
            $slaDueAt = $now->copy()->subHours($overdueHours);
            $submittedAt = $slaDueAt->copy()->subHours($slaHours);

            return [$submittedAt, $slaDueAt, null];
        }

        if ($slaProfile === 'approaching') {
            $remainingHours = max(2, min($approachingHours - 1, 3 + ($idx % 4)));
            $slaDueAt = $now->copy()->addHours($remainingHours);
            $submittedAt = $slaDueAt->copy()->subHours($slaHours);

            return [$submittedAt, $slaDueAt, null];
        }

        if ($slaProfile === 'on_track') {
            $hoursSinceSubmit = 2 + ($idx % 5);
            $submittedAt = $now->copy()->subHours($hoursSinceSubmit);
            $slaDueAt = $submittedAt->copy()->addHours($slaHours);

            return [$submittedAt, $slaDueAt, null];
        }

        $submittedAt = $now->copy()->subDays(max(3, $daysAgoHint))->setTime(8 + ($idx % 9), 15 + ($idx % 35));
        $slaDueAt = $submittedAt->copy()->addHours($slaHours);

        if ($slaProfile === 'resolved_late') {
            $resolvedAt = $slaDueAt->copy()->addHours(6 + ($idx % 12));

            return [$submittedAt, $slaDueAt, $resolvedAt];
        }

        $resolveHours = max(3, (int) floor($slaHours * 0.45) + ($idx % 6));
        $resolvedAt = $submittedAt->copy()->addHours(min($slaHours - 1, $resolveHours));

        return [$submittedAt, $slaDueAt, $resolvedAt];
    }

    private function seedFeedbackFollowups(
        Feedback $feedback,
        HospitalComplaintUnit $unit,
        FeedbackPriority $priority,
        Carbon $submittedAt,
        Carbon $slaDueAt,
        ?Carbon $resolvedAt,
        ?int $actorId,
        string $actorName,
    ): void {
        if ($feedback->status === 'baru') {
            return;
        }

        $step1At = $submittedAt->copy()->addHours(2);
        FeedbackFollowup::create([
            'feedback_id' => $feedback->getKey(),
            'actor_user_id' => $actorId,
            'actor_name' => $actorName,
            'status_from' => 'baru',
            'status_to' => 'diproses',
            'priority_from' => FeedbackPriority::Medium->value,
            'priority_to' => $priority->value,
            'assigned_unit_from' => null,
            'assigned_unit_to' => $unit->value,
            'sla_due_at_from' => null,
            'sla_due_at_to' => $slaDueAt,
            'note' => sprintf(
                'Keluhan diterima Tim Layanan Pelanggan dan didisposisikan ke unit %s untuk verifikasi kronologi.',
                $unit->bakuLabel(),
            ),
            'created_at' => $step1At,
        ]);

        if ($feedback->status === 'selesai' && $resolvedAt !== null) {
            $midAt = $step1At->copy()->addHours(max(1, (int) floor($step1At->diffInHours($resolvedAt) / 2)));
            if ($midAt->lessThan($resolvedAt)) {
                FeedbackFollowup::create([
                    'feedback_id' => $feedback->getKey(),
                    'actor_user_id' => $actorId,
                    'actor_name' => $actorName,
                    'status_from' => 'diproses',
                    'status_to' => 'diproses',
                    'priority_from' => $priority->value,
                    'priority_to' => $priority->value,
                    'assigned_unit_from' => $unit->value,
                    'assigned_unit_to' => $unit->value,
                    'sla_due_at_from' => $slaDueAt,
                    'sla_due_at_to' => $slaDueAt,
                    'note' => sprintf(
                        'Kepala unit %s telah melakukan klarifikasi internal dan menyusun langkah perbaikan operasional.',
                        $unit->bakuLabel(),
                    ),
                    'created_at' => $midAt,
                ]);
            }

            FeedbackFollowup::create([
                'feedback_id' => $feedback->getKey(),
                'actor_user_id' => $actorId,
                'actor_name' => $actorName,
                'status_from' => 'diproses',
                'status_to' => 'selesai',
                'priority_from' => $priority->value,
                'priority_to' => $priority->value,
                'assigned_unit_from' => $unit->value,
                'assigned_unit_to' => $unit->value,
                'sla_due_at_from' => $slaDueAt,
                'sla_due_at_to' => $slaDueAt,
                'note' => 'Hasil tindak lanjut dan solusi perbaikan telah disampaikan langsung kepada pelapor; tiket ditutup.',
                'created_at' => $resolvedAt,
            ]);
        }
    }

    /**
     * @return list<array{unit: HospitalComplaintUnit, categories: list<string>, category_other?: string, detail: string, solution: string}>
     */
    private function feedbackContentTemplates(): array
    {
        $catMedis = StoreFeedbackApiRequest::CATEGORIES[0];
        $catNonMedis = StoreFeedbackApiRequest::CATEGORIES[1];
        $catFasilitas = StoreFeedbackApiRequest::CATEGORIES[2];
        $catTarif = StoreFeedbackApiRequest::CATEGORIES[3];
        $catEtika = StoreFeedbackApiRequest::CATEGORIES[4];
        $catLainnya = StoreFeedbackApiRequest::CATEGORIES[5];

        return [
            [
                'unit' => HospitalComplaintUnit::Igd,
                'categories' => [$catMedis],
                'detail' => 'Pasien datang ke IGD pada sore hari dengan keluhan sesak, proses transfer ke ruang observasi membutuhkan waktu tunggu cukup lama karena pergantian shift.',
                'solution' => 'Mohon koordinasi serah terima shift IGD dipercepat dan keluarga diberi pembaruan status pasien secara berkala.',
            ],
            [
                'unit' => HospitalComplaintUnit::Farmasi,
                'categories' => [$catNonMedis],
                'detail' => 'Antrean pengambilan obat racikan rawat jalan pada jam 11.00 WIB berlangsung lebih dari 45 menit tanpa estimasi waktu pada layar antrean.',
                'solution' => 'Mohon ditampilkan estimasi waktu selesai untuk resep racikan dan non-racikan pada monitor ruang tunggu farmasi.',
            ],
            [
                'unit' => HospitalComplaintUnit::RawatJalan,
                'categories' => [$catMedis, $catFasilitas],
                'detail' => 'Jadwal mulai praktik poliklinik spesialis mundur sekitar 35 menit sementara ruang tunggu di lantai dua terasa kurang sejuk saat penuh.',
                'solution' => 'Mohon pemberitahuan perubahan jam praktik diinformasikan lebih awal melalui petugas poli serta pengecekan suhu AC ruang tunggu.',
            ],
            [
                'unit' => HospitalComplaintUnit::KasirKlaim,
                'categories' => [$catNonMedis, $catTarif],
                'detail' => 'Proses verifikasi rincian tagihan dan klaim asuransi swasta saat kepulangan rawat inap memerlukan beberapa kali konfirmasi berkas terpisah.',
                'solution' => 'Mohon disiapkan daftar cek berkas klaim sejak H-1 rencana pulang agar proses administrasi kasir lebih ringkas.',
            ],
            [
                'unit' => HospitalComplaintUnit::RawatInap,
                'categories' => [$catFasilitas],
                'detail' => 'Air panas pada kamar mandi ruang perawatan lantai tiga sempat tidak mengalir stabil pada pagi hari.',
                'solution' => 'Mohon pengecekan rutin sistem pemanas air oleh tim teknisi sebelum kamar ditempati pasien baru.',
            ],
            [
                'unit' => HospitalComplaintUnit::PendaftaranRm,
                'categories' => [$catNonMedis, $catEtika],
                'detail' => 'Saat mendaftar pasien lansia yang belum familiar dengan anjungan mandiri, intonasi arahan di loket pendaftaran dirasa kurang sabar.',
                'solution' => 'Mohon pendampingan khusus bagi pasien lansia di area pendaftaran dan penguatan komunikasi empatik petugas loket.',
            ],
            [
                'unit' => HospitalComplaintUnit::KeamananParkir,
                'categories' => [$catFasilitas, $catLainnya],
                'category_other' => 'Akses Drop-off & Parkir',
                'detail' => 'Antrean kendaraan di pintu masuk parkir pagi hari menumpuk hingga jalur drop-off lobi utama.',
                'solution' => 'Mohon penambahan petugas pengatur lalu lintas pada pukul 07.00-09.30 WIB serta pemisahan lajur drop-off pasien.',
            ],
            [
                'unit' => HospitalComplaintUnit::Gizi,
                'categories' => [$catFasilitas],
                'detail' => 'Makanan diet pasien rawat inap tiba dalam kondisi sudah kurang hangat pada jam makan siang.',
                'solution' => 'Mohon evaluasi wadah penghangat makanan dan ketepatan rute pengantaran ke setiap bangsal.',
            ],
            [
                'unit' => HospitalComplaintUnit::Radiologi,
                'categories' => [$catMedis, $catNonMedis],
                'detail' => 'Pasien belum memperoleh kepastian kapan hasil pembacaan foto rontgen dapat diakses oleh dokter poliklinik tujuan.',
                'solution' => 'Mohon standar waktu penyampaian hasil radiologi diinformasikan jelas kepada pasien setelah pemeriksaan selesai.',
            ],
            [
                'unit' => HospitalComplaintUnit::Laboratorium,
                'categories' => [$catTarif, $catNonMedis],
                'detail' => 'Rincian estimasi biaya panel pemeriksaan laboratorium tambahan belum dijelaskan lengkap sebelum pengambilan sampel.',
                'solution' => 'Mohon petugas mengonfirmasi rincian estimasi biaya seluruh panel pemeriksaan sebelum tindakan dilakukan.',
            ],
            [
                'unit' => HospitalComplaintUnit::IpsrsKebersihan,
                'categories' => [$catFasilitas, $catLainnya],
                'category_other' => 'Petunjuk Arah Koridor',
                'detail' => 'Papan penunjuk arah menuju instalasi rehabilitasi medik di persimpangan koridor kurang terlihat jelas bagi pengunjung baru.',
                'solution' => 'Mohon pembaruan signage petunjuk arah dengan kontras huruf dan pencahayaan yang lebih terang.',
            ],
            [
                'unit' => HospitalComplaintUnit::Keperawatan,
                'categories' => [$catEtika, $catMedis],
                'detail' => 'Keluarga pasien mengharapkan penjelasan lebih rinci mengenai jadwal pemberian obat infus pada pergantian jaga malam.',
                'solution' => 'Mohon perawat jaga menyampaikan ringkasan jadwal obat harian di papan informasi kamar pasien.',
            ],
            [
                'unit' => HospitalComplaintUnit::PelayananMedis,
                'categories' => [$catMedis],
                'detail' => 'Keluarga menginginkan waktu konsultasi yang lebih cukup untuk menanyakan rencana perawatan pasca pulang dari dokter penanggung jawab.',
                'solution' => 'Mohon disediakan sesi edukasi rencana pulang (discharge planning) secara terstruktur bagi pasien dan keluarga.',
            ],
        ];
    }

    /**
     * Menyebarkan 24 Prospek Pasien (CrmLead) lintas 5 tahap pipeline + LeadActivity.
     */
    private function seedCrmLeads(Carbon $now): int
    {
        if (CrmLeadTopic::query()->where('is_active', true)->count() === 0) {
            Model::unguarded(static function (): void {
                (new CrmLeadTopicSeeder)->run();
            });
        }

        /** @var Collection<int, CrmLeadTopic> $topics */
        $topics = CrmLeadTopic::query()->where('is_active', true)->orderBy('sort_order')->get();
        /** @var Collection<int, User> $picUsers */
        $picUsers = CrmLead::eligiblePicUsersQuery()->get();
        $defaultPic = $picUsers->first();

        $leadSpecs = [
            // 5 New (Masuk)
            ['status' => CrmLeadStatus::New, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket Medical Check-Up Jantung Eksekutif', 'utm_source' => 'instagram', 'utm_campaign' => 'mcu_jantung_2026', 'days_ago' => 0, 'message' => 'Mohon informasi jadwal tersedia dan persiapan puasa untuk Paket MCU Jantung Eksekutif akhir pekan ini.'],
            ['status' => CrmLeadStatus::New, 'source' => CrmLeadSourceType::RoomFacility, 'title' => 'Ruang Perawatan President Suite', 'utm_source' => 'google', 'utm_campaign' => 'pencarian_rawat_inap', 'days_ago' => 0, 'message' => 'Saya ingin menanyakan tarif per malam, ketersediaan, serta fasilitas penunggu untuk kamar President Suite.'],
            ['status' => CrmLeadStatus::New, 'source' => CrmLeadSourceType::FacilityService, 'title' => 'Klinik Rehabilitasi Medik & Fisioterapi', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 1, 'message' => 'Apakah layanan fisioterapi pasca operasi lutut dapat menggunakan rujukan BPJS Kesehatan?'],
            ['status' => CrmLeadStatus::New, 'source' => CrmLeadSourceType::General, 'title' => null, 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 1, 'message' => 'Mohon informasi prosedur pendaftaran pasien baru dan jadwal dokter spesialis saraf minggu depan.'],
            ['status' => CrmLeadStatus::New, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket Skrining Diabetes & Metabolik', 'utm_source' => 'facebook', 'utm_campaign' => 'skrining_diabetes', 'days_ago' => 1, 'message' => 'Apakah paket skrining diabetes sudah termasuk pemeriksaan HbA1c dan konsultasi dokter penyakit dalam?'],

            // 5 Contacted (Dihubungi)
            ['status' => CrmLeadStatus::Contacted, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket Persalinan Nyaman St. Elisabeth', 'utm_source' => 'instagram', 'utm_campaign' => 'persalinan_2026', 'days_ago' => 2, 'message' => 'Mohon brosur rincian paket persalinan normal dan SC untuk kelas VIP beserta jadwal konsultasi obgyn.'],
            ['status' => CrmLeadStatus::Contacted, 'source' => CrmLeadSourceType::FacilityService, 'title' => 'Unit Radiologi & CT-Scan 128 Slice', 'utm_source' => 'google', 'utm_campaign' => 'layanan_radiologi', 'days_ago' => 3, 'message' => 'Ingin menanyakan estimasi biaya CT-Scan kepala tanpa kontras dan apakah perlu reservasi sebelumnya.'],
            ['status' => CrmLeadStatus::Contacted, 'source' => CrmLeadSourceType::RoomFacility, 'title' => 'Kamar Rawat Inap VIP Utama', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 4, 'message' => 'Mohon informasi syarat naik kelas ke kamar VIP Utama bagi peserta asuransi rekanan.'],
            ['status' => CrmLeadStatus::Contacted, 'source' => CrmLeadSourceType::General, 'title' => null, 'utm_source' => 'instagram', 'utm_campaign' => 'info_layanan_rs', 'days_ago' => 5, 'message' => 'Bagaimana prosedur penjaminan asuransi perusahaan untuk rawat jalan poliklinik spesialis?'],
            ['status' => CrmLeadStatus::Contacted, 'source' => CrmLeadSourceType::FacilityService, 'title' => 'Klinik Gizi Medik Terpadu', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 6, 'message' => 'Saya ingin mendaftar konsultasi program gizi medik untuk pemulihan pasca perawatan.'],

            // 4 Qualified (Kualifikasi)
            ['status' => CrmLeadStatus::Qualified, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket MCU Korporat & Karyawan', 'utm_source' => 'google', 'utm_campaign' => 'mcu_korporat_2026', 'days_ago' => 7, 'message' => 'Perusahaan kami berencana melakukan MCU tahunan untuk 45 karyawan, mohon penawaran paket korporat.'],
            ['status' => CrmLeadStatus::Qualified, 'source' => CrmLeadSourceType::RoomFacility, 'title' => 'Kamar Rawat Inap Kelas I Standar', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 8, 'message' => 'Rencana tindakan operasi elektif minggu depan, mohon konfirmasi prosedur reservasi kamar Kelas I.'],
            ['status' => CrmLeadStatus::Qualified, 'source' => CrmLeadSourceType::FacilityService, 'title' => 'Pusat Layanan Jantung & Ekokardiografi', 'utm_source' => 'instagram', 'utm_campaign' => 'layanan_jantung', 'days_ago' => 10, 'message' => 'Mohon jadwal pemeriksaan treadmill dan ekokardiografi bersama dokter spesialis jantung.'],
            ['status' => CrmLeadStatus::Qualified, 'source' => CrmLeadSourceType::General, 'title' => null, 'utm_source' => 'google', 'utm_campaign' => 'estimasi_tindakan', 'days_ago' => 11, 'message' => 'Mohon kisaran estimasi biaya tindakan endoskopi saluran cerna dengan dokter penyakit dalam.'],

            // 7 Converted (Terkonversi)
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket Medical Check-Up Jantung Eksekutif', 'utm_source' => 'instagram', 'utm_campaign' => 'mcu_jantung_2026', 'days_ago' => 12, 'message' => 'Saya ingin mendaftarkan kedua orang tua untuk Paket MCU Jantung Eksekutif hari Kamis pagi.'],
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket Vaksinasi Influenza & Dewasa', 'utm_source' => 'facebook', 'utm_campaign' => 'vaksinasi_keluarga', 'days_ago' => 14, 'message' => 'Apakah stok vaksin influenza kuadrivalen tersedia untuk 3 anggota keluarga akhir pekan ini?'],
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::FacilityService, 'title' => 'Klinik Rehabilitasi Medik & Fisioterapi', 'utm_source' => 'google', 'utm_campaign' => 'fisioterapi_semarang', 'days_ago' => 16, 'message' => 'Mohon jadwal terapi fisioterapi untuk pemulihan bahu beku pada sesi sore hari.'],
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::RoomFacility, 'title' => 'Kamar Rawat Inap Suite Keluarga', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 19, 'message' => 'Ingin memesan kamar Suite Keluarga untuk jadwal rawat inap terencana bersama dokter kandungan.'],
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::General, 'title' => null, 'utm_source' => 'google', 'utm_campaign' => 'pendaftaran_online', 'days_ago' => 22, 'message' => 'Mohon bantuan penjadwalan konsultasi dokter spesialis ortopedi untuk keluhan nyeri lutut.'],
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket Skrining Diabetes & Metabolik', 'utm_source' => 'instagram', 'utm_campaign' => 'skrining_diabetes', 'days_ago' => 25, 'message' => 'Ingin reservasi paket skrining diabetes lengkap beserta konsultasi hasil laboratorium.'],
            ['status' => CrmLeadStatus::Converted, 'source' => CrmLeadSourceType::FacilityService, 'title' => 'Laboratorium Klinik & Cek Darah Lengkap', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 28, 'message' => 'Mohon informasi layanan pengambilan sampel darah pagi hari sebelum jam kerja.'],

            // 3 Closed (Ditutup)
            ['status' => CrmLeadStatus::Closed, 'source' => CrmLeadSourceType::Promotion, 'title' => 'Paket MCU Pra-Nikah', 'utm_source' => 'instagram', 'utm_campaign' => 'mcu_pranikah', 'days_ago' => 21, 'message' => 'Mohon informasi paket pemeriksaan pra-nikah dan waktu keluarnya hasil laboratorium.'],
            ['status' => CrmLeadStatus::Closed, 'source' => CrmLeadSourceType::RoomFacility, 'title' => 'Kamar Rawat Inap VIP Utama', 'utm_source' => null, 'utm_campaign' => null, 'days_ago' => 26, 'message' => 'Menanyakan estimasi kamar perawatan untuk persiapan operasi bulan depan.'],
            ['status' => CrmLeadStatus::Closed, 'source' => CrmLeadSourceType::General, 'title' => null, 'utm_source' => 'google', 'utm_campaign' => 'info_bpjs', 'days_ago' => 30, 'message' => 'Ingin menanyakan alur rujukan berjenjang untuk poli mata di RS St. Elisabeth.'],
        ];

        $createdCount = 0;

        foreach ($leadSpecs as $idx => $spec) {
            $status = $spec['status'];
            $sourceType = $spec['source'];
            $submittedAt = $now->copy()->subDays($spec['days_ago'])->setTime(8 + ($idx % 8), 10 + (($idx * 9) % 45));
            if ($submittedAt->greaterThan($now)) {
                $submittedAt = $now->copy()->subMinutes(15 + ($idx * 5));
            }

            $leadTopic = ($sourceType === CrmLeadSourceType::General && $topics->isNotEmpty())
                ? $topics[$idx % $topics->count()]
                : null;
            $sourceTitle = $spec['title'] ?? ($leadTopic ? (string) $leadTopic->getTranslation('name', 'id') : 'Permintaan Informasi Umum');

            $assignedUser = ($status !== CrmLeadStatus::New && $picUsers->isNotEmpty())
                ? $picUsers[$idx % $picUsers->count()]
                : null;

            $contactedAt = null;
            $qualifiedAt = null;
            $convertedAt = null;
            $closedAt = null;
            $followUpNote = null;

            if ($status !== CrmLeadStatus::New) {
                $contactedAt = $submittedAt->copy()->addHours(2);
                $followUpNote = 'Telah dihubungi melalui WhatsApp dan diberikan rincian informasi layanan beserta jadwal tersedia.';
            }
            if (in_array($status, [CrmLeadStatus::Qualified, CrmLeadStatus::Converted], true)) {
                $qualifiedAt = $contactedAt?->copy()->addHours(5);
                $followUpNote = 'Calon pasien mengonfirmasi kebutuhan layanan dan mencocokkan tanggal kunjungan dengan jadwal dokter.';
            }
            if ($status === CrmLeadStatus::Converted) {
                $convertedAt = $qualifiedAt?->copy()->addHours(14);
                $followUpNote = 'Reservasi kunjungan berhasil terdaftar pada sistem pendaftaran dan pasien mengonfirmasi kehadiran.';
            }
            if ($status === CrmLeadStatus::Closed) {
                $closedAt = $contactedAt?->copy()->addDays(2);
                $followUpNote = 'Informasi telah diterima lengkap; calon pasien menunda rencana kunjungan hingga bulan berikutnya.';
            }

            $fullName = self::SIMULATED_NAMES[($idx + 3) % count(self::SIMULATED_NAMES)];
            $emailLocal = strtolower(str_replace(' ', '.', $fullName));

            $lead = new CrmLead([
                'lead_code' => $this->allocateUniqueLeadCode($submittedAt, $idx + 1),
                'full_name' => $fullName,
                'phone_number' => sprintf('08130000%04d', 2001 + $idx),
                'email' => ($idx % 4 === 0) ? null : "{$emailLocal}.demo@example.test",
                'message' => $spec['message'],
                'source_type' => $sourceType->value,
                'source_id' => null,
                'lead_topic_id' => $leadTopic?->getKey(),
                'source_title_snapshot' => $sourceTitle,
                'utm_source' => $spec['utm_source'],
                'utm_campaign' => $spec['utm_campaign'],
                'locale' => ($idx % 8 === 0) ? 'en' : 'id',
                'source_channel' => 'web_public',
                'status' => $status->value,
                'assigned_to_user_id' => $assignedUser?->getKey(),
                'follow_up_note' => $followUpNote,
                'submitted_at' => $submittedAt,
                'contacted_at' => $contactedAt,
                'qualified_at' => $qualifiedAt,
                'converted_at' => $convertedAt,
                'closed_at' => $closedAt,
                'created_by' => self::DEMO_MARKER,
            ]);
            $lead->created_at = $submittedAt;
            $lead->updated_at = $closedAt ?? $convertedAt ?? $qualifiedAt ?? $contactedAt ?? $submittedAt;
            $lead->save();

            // Event CrmLead::created() sudah membuat entri TYPE_RECEIVED otomatis.
            // Tambahkan aktivitas progres pipeline kronologis untuk prospek di luar status 'new'.
            $actorId = $assignedUser?->getKey() ?? $defaultPic?->getKey();
            if ($assignedUser !== null && $contactedAt !== null) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_PIC_ASSIGNED,
                    'from_status' => null,
                    'to_status' => null,
                    'note' => 'Ditugaskan ke '.$assignedUser->name,
                    'user_id' => $actorId,
                    'created_at' => $contactedAt->copy()->subMinutes(15),
                    'updated_at' => $contactedAt->copy()->subMinutes(15),
                ]);
            }

            if ($contactedAt !== null) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_STATUS_CHANGED,
                    'from_status' => CrmLeadStatus::New->value,
                    'to_status' => CrmLeadStatus::Contacted->value,
                    'note' => 'Tim Layanan Pelanggan menghubungi calon pasien via WhatsApp.',
                    'user_id' => $actorId,
                    'created_at' => $contactedAt,
                    'updated_at' => $contactedAt,
                ]);
            }

            if ($qualifiedAt !== null) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_STATUS_CHANGED,
                    'from_status' => CrmLeadStatus::Contacted->value,
                    'to_status' => CrmLeadStatus::Qualified->value,
                    'note' => 'Kebutuhan layanan dan estimasi jadwal telah terkonfirmasi.',
                    'user_id' => $actorId,
                    'created_at' => $qualifiedAt,
                    'updated_at' => $qualifiedAt,
                ]);
            }

            if ($convertedAt !== null) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_STATUS_CHANGED,
                    'from_status' => CrmLeadStatus::Qualified->value,
                    'to_status' => CrmLeadStatus::Converted->value,
                    'note' => 'Calon pasien berhasil terkonversi menjadi pendaftaran layanan.',
                    'user_id' => $actorId,
                    'created_at' => $convertedAt,
                    'updated_at' => $convertedAt,
                ]);
            }

            if ($closedAt !== null) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_STATUS_CHANGED,
                    'from_status' => CrmLeadStatus::Contacted->value,
                    'to_status' => CrmLeadStatus::Closed->value,
                    'note' => $followUpNote,
                    'user_id' => $actorId,
                    'created_at' => $closedAt,
                    'updated_at' => $closedAt,
                ]);
            }

            $createdCount++;
        }

        return $createdCount;
    }

    private function resolvePrimarySuperAdmin(): ?User
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', static function ($query): void {
                $query->where('name', Role::SUPER_ADMIN)
                    ->where('guard_name', Role::DEFAULT_GUARD);
            })
            ->first();
    }

    private function allocateUniqueFeedbackTicket(Carbon $submittedAt, int $sequence): string
    {
        $datePart = $submittedAt->format('Ymd');
        $attempt = 0;

        do {
            $suffix = $attempt === 0
                ? sprintf('DM%04d', $sequence)
                : sprintf('D%X%03d', $attempt, $sequence);
            $candidate = "FB-{$datePart}-{$suffix}";
            $attempt++;
        } while (Feedback::withTrashed()->where('ticket_number', $candidate)->exists());

        return $candidate;
    }

    private function allocateUniqueLeadCode(Carbon $submittedAt, int $sequence): string
    {
        $datePart = $submittedAt->format('Ymd');
        $attempt = 0;

        do {
            $suffix = $attempt === 0
                ? sprintf('DM%04d', $sequence)
                : sprintf('D%X%03d', $attempt, $sequence);
            $candidate = "LD-{$datePart}-{$suffix}";
            $attempt++;
        } while (CrmLead::withTrashed()->where('lead_code', $candidate)->exists());

        return $candidate;
    }

    /**
     * Generator angka pseudorandom deterministik [0.0, 1.0] tanpa memutasi global mt_srand().
     */
    private function deterministicRoll(string $key): float
    {
        $hash = sprintf('%u', crc32($key));

        return ((float) $hash) / 4294967295.0;
    }

    /**
     * @param  list<string>  $options
     * @param  list<float>  $weights
     */
    private function pickWeightedOption(array $options, array $weights, string $seedKey): string
    {
        $roll = $this->deterministicRoll($seedKey);
        $cumulative = 0.0;

        foreach ($options as $index => $option) {
            $cumulative += $weights[$index] ?? 0.0;
            if ($roll <= $cumulative) {
                return $option;
            }
        }

        return $options[array_key_last($options)];
    }
}
