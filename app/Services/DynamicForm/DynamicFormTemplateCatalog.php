<?php

declare(strict_types=1);

namespace App\Services\DynamicForm;

use App\Enums\DynamicFormMode;
use App\Models\DynamicForm;
use Illuminate\Support\Str;

/**
 * Katalog terkurasi berisi 4 preset template standar rumah sakit untuk Dynamic Forms
 * dalam Bahasa Indonesia (ID) dan Bahasa Inggris (EN), lengkap dengan aturan logika
 * percabangan bawaan (0 migrasi database, 0 menu sidebar tambahan).
 */
class DynamicFormTemplateCatalog
{
    public const EVENT_REGISTRATION = 'event_registration';

    public const UNIT_SATISFACTION = 'unit_satisfaction';

    public const POLYCLINIC_FEEDBACK = 'polyclinic_feedback';

    public const MCU_INTEREST = 'mcu_interest';

    public function __construct(
        private readonly DynamicFormVersionService $versionService,
    ) {}

    /**
     * Daftar ringkasan metadata preset untuk pilihan modal "Buat dari Template".
     *
     * @return array<string, array{key: string, label: string, description: string, mode: DynamicFormMode, sections_count: int, fields_count: int}>
     */
    public function catalogMetadata(): array
    {
        return [
            self::EVENT_REGISTRATION => [
                'key' => self::EVENT_REGISTRATION,
                'label' => __('Pendaftaran Acara & Seminar RS'),
                'description' => __('Registrasi peserta seminar kesehatan, pilihan sesi kehadiran, dan kolom kebutuhan khusus bersyarat.'),
                'mode' => DynamicFormMode::Questionnaire,
                'sections_count' => 2,
                'fields_count' => 7,
            ],
            self::UNIT_SATISFACTION => [
                'key' => self::UNIT_SATISFACTION,
                'label' => __('Survei Kepuasan Unit Layanan'),
                'description' => __('Evaluasi unit layanan dengan rating bintang, matriks kualitas petugas, dan kolom alasan bila skor rendah.'),
                'mode' => DynamicFormMode::Questionnaire,
                'sections_count' => 2,
                'fields_count' => 6,
            ],
            self::POLYCLINIC_FEEDBACK => [
                'key' => self::POLYCLINIC_FEEDBACK,
                'label' => __('Masukan Layanan Poliklinik'),
                'description' => __('Formulir mode Kritik & Saran untuk poliklinik lengkap dengan kategori kendala dan preferensi tindak lanjut.'),
                'mode' => DynamicFormMode::Feedback,
                'sections_count' => 2,
                'fields_count' => 6,
            ],
            self::MCU_INTEREST => [
                'key' => self::MCU_INTEREST,
                'label' => __('Formulir Minat Paket MCU'),
                'description' => __('Penjaringan minat paket Medical Check-Up individu/perusahaan dengan percabangan kolom instansi & jadwal.'),
                'mode' => DynamicFormMode::Questionnaire,
                'sections_count' => 2,
                'fields_count' => 7,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function selectOptions(): array
    {
        $options = [];
        foreach ($this->catalogMetadata() as $key => $meta) {
            $options[$key] = sprintf('%s (%d %s)', $meta['label'], $meta['fields_count'], __('Pertanyaan'));
        }

        return $options;
    }

    public function has(string $templateKey): bool
    {
        return array_key_exists($templateKey, $this->catalogMetadata());
    }

    /**
     * Susun payload lengkap siap pakai untuk $this->form->fill(...) pada CreateDynamicForm Wizard.
     *
     * @return array<string, mixed>|null
     */
    public function buildWizardPrefill(string $templateKey, string $locale = 'id'): ?array
    {
        $normalizedLocale = $locale === 'en' ? 'en' : 'id';

        $definition = match ($templateKey) {
            self::EVENT_REGISTRATION => $this->eventRegistrationTemplate($normalizedLocale),
            self::UNIT_SATISFACTION => $this->unitSatisfactionTemplate($normalizedLocale),
            self::POLYCLINIC_FEEDBACK => $this->polyclinicFeedbackTemplate($normalizedLocale),
            self::MCU_INTEREST => $this->mcuInterestTemplate($normalizedLocale),
            default => null,
        };

        if ($definition === null) {
            return null;
        }

        $sections = $this->versionService->normalizeSectionsInput($definition['sections']);
        $logicConfig = $this->versionService->extractLogicConfigFromSections($sections);

        return [
            'title' => $definition['title'],
            'slug' => $this->generateUniqueSlug($definition['base_slug']),
            'mode' => $definition['mode']->value,
            'locale' => $normalizedLocale,
            'description' => $definition['description'],
            'sections' => $sections,
            'logic_config' => $logicConfig,
            'allow_multiple_submissions' => true,
            'is_public_listed' => true,
            'confirmation_message' => $definition['confirmation_message'],
            'closed_message' => $definition['closed_message'],
            'publish_now' => false,
        ];
    }

    private function generateUniqueSlug(string $baseSlug): string
    {
        $cleanBase = Str::slug($baseSlug) ?: 'formulir-baru';
        $candidate = $cleanBase;
        $counter = 2;

        while (DynamicForm::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $cleanBase.'-'.$counter;
            $counter++;
        }

        return $candidate;
    }

    /**
     * @return array{title: string, base_slug: string, mode: DynamicFormMode, description: string, confirmation_message: string, closed_message: string, sections: list<array<string, mixed>>}
     */
    private function eventRegistrationTemplate(string $locale): array
    {
        $en = $locale === 'en';

        return [
            'title' => $en ? 'Hospital Health Seminar Registration' : 'Pendaftaran Seminar Kesehatan RS St. Elisabeth',
            'base_slug' => $en ? 'hospital-health-seminar-registration' : 'pendaftaran-seminar-kesehatan',
            'mode' => DynamicFormMode::Questionnaire,
            'description' => $en
                ? '<p>Register for our upcoming hospital health seminar. Please fill in your participant details accurately.</p>'
                : '<p>Silakan lengkapi formulir pendaftaran seminar kesehatan RS St. Elisabeth Semarang berikut ini.</p>',
            'confirmation_message' => $en
                ? 'Thank you for registering. Our event committee will confirm your seat shortly.'
                : 'Terima kasih telah mendaftar. Panitia acara akan segera mengonfirmasi kehadiran Anda.',
            'closed_message' => $en
                ? 'Registration for this seminar is currently closed.'
                : 'Pendaftaran seminar ini saat ini telah ditutup.',
            'sections' => [
                [
                    'section_key' => 'sec_peserta',
                    'title' => $en ? 'Participant Information' : 'Data Peserta',
                    'description' => $en ? 'Basic identity for event attendance.' : 'Identitas dasar untuk daftar hadir acara.',
                    'fields' => [
                        [
                            'field_key' => 'nama_peserta',
                            'type' => 'short_text',
                            'label' => $en ? 'Full Name' : 'Nama Lengkap',
                            'is_required' => true,
                            'options' => ['subtype' => 'text'],
                        ],
                        [
                            'field_key' => 'no_whatsapp',
                            'type' => 'short_text',
                            'label' => $en ? 'Active Phone / WhatsApp Number' : 'Nomor Telepon / WhatsApp Aktif',
                            'is_required' => true,
                            'options' => ['subtype' => 'phone'],
                        ],
                        [
                            'field_key' => 'email_peserta',
                            'type' => 'short_text',
                            'label' => $en ? 'Email Address' : 'Alamat Email',
                            'is_required' => false,
                            'options' => ['subtype' => 'email'],
                        ],
                        [
                            'field_key' => 'kategori_peserta',
                            'type' => 'radio',
                            'label' => $en ? 'Participant Category' : 'Kategori Peserta',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'umum', 'label' => $en ? 'General Public / Patient' : 'Masyarakat Umum / Pasien'],
                                    ['key' => 'tenaga_kesehatan', 'label' => $en ? 'Healthcare Professional' : 'Tenaga Kesehatan'],
                                    ['key' => 'instansi', 'label' => $en ? 'Corporate / Institution' : 'Perwakilan Instansi / Perusahaan'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'nama_instansi',
                            'type' => 'short_text',
                            'label' => $en ? 'Institution / Organization Name' : 'Nama Instansi / Perusahaan',
                            'is_required' => true,
                            'options' => ['subtype' => 'text'],
                            'conditional_logic' => [
                                'visibility' => [
                                    'enabled' => true,
                                    'match' => 'any',
                                    'rules' => [
                                        ['source_field_key' => 'kategori_peserta', 'operator' => 'equals', 'value' => 'tenaga_kesehatan'],
                                        ['source_field_key' => 'kategori_peserta', 'operator' => 'equals', 'value' => 'instansi'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'section_key' => 'sec_sesi',
                    'title' => $en ? 'Attendance Preferences' : 'Preferensi Kehadiran',
                    'description' => $en ? 'Select your preferred seminar session.' : 'Pilih sesi seminar yang akan diikuti.',
                    'fields' => [
                        [
                            'field_key' => 'pilihan_sesi',
                            'type' => 'dropdown',
                            'label' => $en ? 'Attendance Mode' : 'Metode Kehadiran',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'onsite', 'label' => $en ? 'On-site at Hospital Auditorium' : 'Hadir Langsung di Auditorium RS'],
                                    ['key' => 'online', 'label' => $en ? 'Online Webinar' : 'Daring (Online Webinar)'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'pertanyaan_narasumber',
                            'type' => 'long_text',
                            'label' => $en ? 'Questions for the Speaker (Optional)' : 'Pertanyaan untuk Narasumber (Opsional)',
                            'is_required' => false,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, base_slug: string, mode: DynamicFormMode, description: string, confirmation_message: string, closed_message: string, sections: list<array<string, mixed>>}
     */
    private function unitSatisfactionTemplate(string $locale): array
    {
        $en = $locale === 'en';

        return [
            'title' => $en ? 'Service Unit Satisfaction Survey' : 'Survei Kepuasan Unit Layanan RS',
            'base_slug' => $en ? 'service-unit-satisfaction-survey' : 'survei-kepuasan-unit-layanan',
            'mode' => DynamicFormMode::Questionnaire,
            'description' => $en
                ? '<p>Help us improve our hospital service quality by sharing your visit experience.</p>'
                : '<p>Masukan Anda sangat berarti untuk peningkatan mutu layanan di RS St. Elisabeth Semarang.</p>',
            'confirmation_message' => $en
                ? 'Thank you for completing our service quality survey.'
                : 'Terima kasih atas partisipasi Anda dalam survei kepuasan layanan kami.',
            'closed_message' => $en
                ? 'This survey period has ended.'
                : 'Periode pengisian survei ini telah berakhir.',
            'sections' => [
                [
                    'section_key' => 'sec_kunjungan',
                    'title' => $en ? 'Visit Profile' : 'Profil Kunjungan',
                    'description' => $en ? 'Select the hospital service unit you visited.' : 'Pilih unit layanan yang Anda kunjungi.',
                    'fields' => [
                        [
                            'field_key' => 'unit_layanan',
                            'type' => 'dropdown',
                            'label' => $en ? 'Service Unit Visited' : 'Unit Layanan yang Dikunjungi',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'rawat_jalan', 'label' => $en ? 'Outpatient Clinic' : 'Poliklinik Rawat Jalan'],
                                    ['key' => 'farmasi', 'label' => $en ? 'Pharmacy' : 'Instalasi Farmasi'],
                                    ['key' => 'laboratorium', 'label' => $en ? 'Laboratory' : 'Laboratorium'],
                                    ['key' => 'radiologi', 'label' => $en ? 'Radiology' : 'Radiologi'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'tanggal_kunjungan',
                            'type' => 'date',
                            'label' => $en ? 'Visit Date' : 'Tanggal Kunjungan',
                            'is_required' => true,
                        ],
                    ],
                ],
                [
                    'section_key' => 'sec_evaluasi',
                    'title' => $en ? 'Service Quality Assessment' : 'Penilaian Mutu Layanan',
                    'description' => $en ? 'Rate our staff and facility readiness.' : 'Berikan penilaian atas pelayanan petugas dan fasilitas kami.',
                    'fields' => [
                        [
                            'field_key' => 'rating_keseluruhan',
                            'type' => 'rating',
                            'label' => $en ? 'Overall Service Rating' : 'Penilaian Pelayanan Secara Keseluruhan',
                            'is_required' => true,
                            'options' => ['max_stars' => 5, 'icon' => 'star'],
                        ],
                        [
                            'field_key' => 'kendala_skor_rendah',
                            'type' => 'long_text',
                            'label' => $en ? 'What could we improve from your visit?' : 'Hal apa yang perlu segera kami perbaiki dari kunjungan Anda?',
                            'is_required' => true,
                            'conditional_logic' => [
                                'visibility' => [
                                    'enabled' => true,
                                    'match' => 'all',
                                    'rules' => [
                                        ['source_field_key' => 'rating_keseluruhan', 'operator' => 'lte', 'value' => '3'],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'matriks_aspek',
                            'type' => 'matrix_grid',
                            'label' => $en ? 'Service Aspect Breakdown' : 'Penilaian per Aspek Pelayanan',
                            'is_required' => true,
                            'options' => [
                                'rows' => [
                                    ['key' => 'kecepatan', 'label' => $en ? 'Service Speed' : 'Kecepatan Pelayanan'],
                                    ['key' => 'keramahan', 'label' => $en ? 'Staff Friendliness' : 'Keramahan Petugas'],
                                    ['key' => 'kebersihan', 'label' => $en ? 'Area Cleanliness' : 'Kebersihan Area'],
                                ],
                                'columns' => [
                                    ['key' => 'kurang', 'label' => $en ? 'Poor' : 'Kurang', 'score' => 1],
                                    ['key' => 'cukup', 'label' => $en ? 'Fair' : 'Cukup', 'score' => 2],
                                    ['key' => 'baik', 'label' => $en ? 'Good' : 'Baik', 'score' => 3],
                                    ['key' => 'sangat_baik', 'label' => $en ? 'Excellent' : 'Sangat Baik', 'score' => 4],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'rekomendasi_nps',
                            'type' => 'linear_scale',
                            'label' => $en ? 'How likely are you to recommend this unit?' : 'Seberapa besar kemungkinan Anda merekomendasikan layanan ini?',
                            'is_required' => true,
                            'options' => [
                                'min_value' => 1,
                                'max_value' => 5,
                                'min_label' => $en ? 'Not Likely' : 'Sangat Tidak Mungkin',
                                'max_label' => $en ? 'Very Likely' : 'Sangat Mungkin',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, base_slug: string, mode: DynamicFormMode, description: string, confirmation_message: string, closed_message: string, sections: list<array<string, mixed>>}
     */
    private function polyclinicFeedbackTemplate(string $locale): array
    {
        $en = $locale === 'en';

        return [
            'title' => $en ? 'Polyclinic Service Feedback Form' : 'Formulir Masukan Layanan Poliklinik',
            'base_slug' => $en ? 'polyclinic-service-feedback' : 'masukan-layanan-poliklinik',
            'mode' => DynamicFormMode::Feedback,
            'description' => $en
                ? '<p>Submit your feedback or suggestions regarding outpatient polyclinic services so our team can follow up promptly.</p>'
                : '<p>Sampaikan masukan atau saran terkait layanan poliklinik rawat jalan agar tim kami dapat segera menindaklanjutinya.</p>',
            'confirmation_message' => $en
                ? 'Your feedback has been recorded. Our patient relations team will review it.'
                : 'Masukan Anda telah tercatat dan akan ditinjau oleh tim terkait.',
            'closed_message' => $en
                ? 'This feedback form is temporarily closed.'
                : 'Formulir masukan ini sementara ditutup.',
            'sections' => [
                [
                    'section_key' => 'sec_poli',
                    'title' => $en ? 'Polyclinic & Category' : 'Poliklinik & Kategori Masukan',
                    'description' => $en ? 'Identify the clinic and feedback category.' : 'Pilih poliklinik tujuan dan kategori masukan Anda.',
                    'fields' => [
                        [
                            'field_key' => 'poliklinik_tujuan',
                            'type' => 'dropdown',
                            'label' => $en ? 'Polyclinic Visited' : 'Poliklinik yang Dikunjungi',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'penyakit_dalam', 'label' => $en ? 'Internal Medicine' : 'Penyakit Dalam'],
                                    ['key' => 'anak', 'label' => $en ? 'Pediatrics' : 'Kesehatan Anak'],
                                    ['key' => 'kandungan', 'label' => $en ? 'Obstetrics & Gynecology' : 'Kebidanan & Kandungan'],
                                    ['key' => 'jantung', 'label' => $en ? 'Cardiology' : 'Jantung & Pembuluh Darah'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'kategori_masukan',
                            'type' => 'checkbox',
                            'label' => $en ? 'Feedback Topics' : 'Topik Masukan',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'waktu_tunggu', 'label' => $en ? 'Waiting Time & Queue' : 'Waktu Tunggu & Antrean'],
                                    ['key' => 'pelayanan_medis', 'label' => $en ? 'Medical & Nursing Care' : 'Pelayanan Dokter & Perawat'],
                                    ['key' => 'fasilitas_ruang', 'label' => $en ? 'Waiting Room Comfort' : 'Kenyamanan Ruang Tunggu'],
                                    ['key' => 'administrasi', 'label' => $en ? 'Registration & Administration' : 'Pendaftaran & Administrasi'],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'section_key' => 'sec_detail',
                    'title' => $en ? 'Feedback Details' : 'Uraian Masukan & Tindak Lanjut',
                    'description' => $en ? 'Describe your experience and whether you would like to be contacted.' : 'Uraikan masukan Anda serta apakah berkenan dihubungi kembali.',
                    'fields' => [
                        [
                            'field_key' => 'uraian_masukan',
                            'type' => 'long_text',
                            'label' => $en ? 'Detailed Feedback / Suggestion' : 'Uraian Masukan / Saran',
                            'is_required' => true,
                        ],
                        [
                            'field_key' => 'harapan_perbaikan',
                            'type' => 'long_text',
                            'label' => $en ? 'Expected Improvement' : 'Harapan Perbaikan',
                            'is_required' => false,
                        ],
                        [
                            'field_key' => 'ingin_dihubungi',
                            'type' => 'radio',
                            'label' => $en ? 'Would you like our team to contact you?' : 'Apakah Anda bersedia dihubungi untuk tindak lanjut?',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'ya', 'label' => $en ? 'Yes, please contact me' : 'Ya, silakan hubungi saya'],
                                    ['key' => 'tidak', 'label' => $en ? 'No, anonymous feedback' : 'Tidak, cukup sebagai masukan anonim'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'kontak_pelapor',
                            'type' => 'short_text',
                            'label' => $en ? 'Phone / WhatsApp Number for Follow-Up' : 'Nomor Telepon / WhatsApp untuk Tindak Lanjut',
                            'is_required' => true,
                            'options' => ['subtype' => 'phone'],
                            'conditional_logic' => [
                                'visibility' => [
                                    'enabled' => true,
                                    'match' => 'all',
                                    'rules' => [
                                        ['source_field_key' => 'ingin_dihubungi', 'operator' => 'equals', 'value' => 'ya'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, base_slug: string, mode: DynamicFormMode, description: string, confirmation_message: string, closed_message: string, sections: list<array<string, mixed>>}
     */
    private function mcuInterestTemplate(string $locale): array
    {
        $en = $locale === 'en';

        return [
            'title' => $en ? 'Medical Check-Up (MCU) Package Interest Form' : 'Formulir Minat Paket Medical Check-Up (MCU)',
            'base_slug' => $en ? 'mcu-package-interest' : 'minat-paket-mcu',
            'mode' => DynamicFormMode::Questionnaire,
            'description' => $en
                ? '<p>Request Medical Check-Up package details, pricing, and preferred examination schedule from our Marketing team.</p>'
                : '<p>Dapatkan informasi rincian pemeriksaan, estimasi biaya, dan penjadwalan paket Medical Check-Up RS St. Elisabeth Semarang.</p>',
            'confirmation_message' => $en
                ? 'Thank you for your interest. Our MCU Marketing team will reach out via WhatsApp or phone.'
                : 'Terima kasih atas minat Anda. Tim Pemasaran MCU kami akan segera menghubungi Anda.',
            'closed_message' => $en
                ? 'MCU package registration is temporarily closed.'
                : 'Pengajuan minat paket MCU sedang ditutup sementara.',
            'sections' => [
                [
                    'section_key' => 'sec_pemohon',
                    'title' => $en ? 'Applicant Details' : 'Data Pemohon',
                    'description' => $en ? 'Provide your contact information so our MCU team can assist you.' : 'Lengkapi kontak agar tim MCU dapat menghubungi Anda.',
                    'fields' => [
                        [
                            'field_key' => 'nama_pemohon',
                            'type' => 'short_text',
                            'label' => $en ? 'Full Name' : 'Nama Lengkap',
                            'is_required' => true,
                            'options' => ['subtype' => 'text'],
                        ],
                        [
                            'field_key' => 'no_wa_pemohon',
                            'type' => 'short_text',
                            'label' => $en ? 'Active Phone / WhatsApp Number' : 'Nomor Telepon / WhatsApp Aktif',
                            'is_required' => true,
                            'options' => ['subtype' => 'phone'],
                        ],
                        [
                            'field_key' => 'jenis_peserta',
                            'type' => 'radio',
                            'label' => $en ? 'Examination Type' : 'Jenis Peserta MCU',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'individu', 'label' => $en ? 'Individual / Personal' : 'Individu / Pribadi'],
                                    ['key' => 'perusahaan', 'label' => $en ? 'Corporate / Group' : 'Perusahaan / Kolektif'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'nama_perusahaan',
                            'type' => 'short_text',
                            'label' => $en ? 'Company Name & Estimated Participants' : 'Nama Perusahaan & Perkiraan Jumlah Peserta',
                            'is_required' => true,
                            'options' => ['subtype' => 'text'],
                            'conditional_logic' => [
                                'visibility' => [
                                    'enabled' => true,
                                    'match' => 'all',
                                    'rules' => [
                                        ['source_field_key' => 'jenis_peserta', 'operator' => 'equals', 'value' => 'perusahaan'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'section_key' => 'sec_paket',
                    'title' => $en ? 'Package & Preferred Schedule' : 'Pilihan Paket & Rencana Jadwal',
                    'description' => $en ? 'Choose your preferred MCU tier and target examination date.' : 'Pilih paket MCU yang diminati dan rencana tanggal pemeriksaan.',
                    'fields' => [
                        [
                            'field_key' => 'paket_mcu',
                            'type' => 'dropdown',
                            'label' => $en ? 'Desired MCU Package' : 'Paket MCU yang Diminati',
                            'is_required' => true,
                            'options' => [
                                'choices' => [
                                    ['key' => 'dasar', 'label' => $en ? 'Basic Wellness MCU' : 'Paket MCU Dasar'],
                                    ['key' => 'eksekutif', 'label' => $en ? 'Executive Comprehensive MCU' : 'Paket MCU Eksekutif'],
                                    ['key' => 'jantung', 'label' => $en ? 'Cardiac Screening MCU' : 'Paket Skrining Jantung'],
                                    ['key' => 'konsultasi', 'label' => $en ? 'Need Package Recommendation' : 'Butuh Rekomendasi Paket'],
                                ],
                            ],
                        ],
                        [
                            'field_key' => 'rencana_tanggal',
                            'type' => 'date',
                            'label' => $en ? 'Preferred Examination Date (Optional)' : 'Rencana Tanggal Pemeriksaan (Opsional)',
                            'is_required' => false,
                        ],
                        [
                            'field_key' => 'catatan_tambahan',
                            'type' => 'long_text',
                            'label' => $en ? 'Additional Notes / Special Requests' : 'Catatan Tambahan / Permintaan Khusus',
                            'is_required' => false,
                        ],
                    ],
                ],
            ],
        ];
    }
}
