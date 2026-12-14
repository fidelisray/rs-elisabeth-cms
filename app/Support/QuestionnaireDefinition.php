<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Single Source of Truth skema kuesioner kepuasan pasien (IGD, Rawat Jalan, Rawat Inap):
 * skala, urutan kode, 13 dimensi resmi Marketing, redaksi pernyataan laporan, dan teks form web.
 */
final class QuestionnaireDefinition
{
    public const SCALES = [
        'puas' => ['Sangat Tidak Puas', 'Tidak Puas', 'Puas', 'Sangat Puas'],
        'setuju' => ['Sangat Tidak Setuju', 'Tidak Setuju', 'Setuju', 'Sangat Setuju'],
        'mudah' => ['Sangat Tidak Mudah', 'Tidak Mudah', 'Mudah', 'Sangat Mudah'],
        'memadai' => ['Sangat Tidak Memadai', 'Tidak Memadai', 'Memadai', 'Sangat Memadai'],
    ];

    public const DEMOGRAPHICS = [
        'age_groups' => ['< 15 tahun', '15 - 64 tahun', '> 64 tahun'],
        'genders' => ['Laki-laki', 'Perempuan'],
        'payments' => ['Tunai', 'BPJS Kesehatan', 'Asuransi', 'Jaminan Perusahaan'],
    ];

    public const UNIT_LABELS = [
        'rawat-jalan' => 'Rawat Jalan',
        'rawat-inap' => 'Rawat Inap',
        'igd' => 'IGD',
    ];

    public const UNIT_REPORT_HEADERS = [
        'rawat-jalan' => 'RAWAT JALAN',
        'rawat-inap' => 'RAWAT INAP',
        'igd' => 'INSTALASI GAWAT DARURAT',
    ];

    public const QUESTIONS = [
        'igd' => [
            'speed_triage_arrival' => 'puas',
            'triage_efficiency' => 'puas',
            'post_triage_care_speed' => 'puas',
            'waiting_time_acceptable' => 'setuju',
            'medical_explanation' => 'puas',
            'informed_procedure_risks' => 'setuju',
            'staff_responsiveness' => 'setuju',
            'calm_communication' => 'puas',
            'emotional_support' => 'puas',
            'family_support' => 'setuju',
            'waiting_area_comfort' => 'puas',
            'family_information_clarity' => 'puas',
            'overall_igd_experience' => 'puas',
            'information_accessibility' => 'mudah',
            'recommend_igd' => 'setuju',
        ],
        'rawat-jalan' => [
            'waiting_room_comfort' => 'puas',
            'examination_room_comfort' => 'puas',
            'parking_staff' => 'puas',
            'doctor_schedule_punctuality' => 'puas',
            'doctor_explanation' => 'puas',
            'nurse_responsiveness' => 'puas',
            'staff_information_clarity' => 'puas',
            'staff_friendliness' => 'puas',
            'staff_problem_solving' => 'puas',
            'overall_outpatient_experience' => 'puas',
            'recommend_hospital' => 'setuju',
        ],
        'rawat-inap' => [
            'room_bed_comfort' => 'puas',
            'room_cleanliness' => 'puas',
            'room_facilities' => 'puas',
            'environment_peace' => 'puas',
            'doctor_visit_frequency' => 'puas',
            'doctor_explanation' => 'puas',
            'nurse_responsiveness' => 'puas',
            'nurse_care_quality' => 'puas',
            'medical_staff_info' => 'puas',
            'decision_involvement' => 'puas',
            'procedure_adequacy' => 'memadai',
            'family_communication' => 'puas',
            'food_quality' => 'puas',
            'diet_menu_suitability' => 'setuju',
            'diet_explanation' => 'puas',
            'overall_food_service' => 'puas',
            'overall_inpatient_experience' => 'puas',
            'information_ease' => 'mudah',
            'recommend_inpatient' => 'setuju',
        ],
    ];

    /**
     * 13 dimensi resmi pelaporan bulanan Departemen Marketing per unit layanan.
     *
     * @var array<string, list<array{key: string, label: string, codes: list<string>}>>
     */
    public const DIMENSIONS = [
        'rawat-jalan' => [
            [
                'key' => 'comfort_facilities',
                'label' => 'Kenyamanan dan Fasilitas',
                'codes' => ['waiting_room_comfort', 'examination_room_comfort', 'parking_staff'],
            ],
            [
                'key' => 'care_quality',
                'label' => 'Kualitas Perawatan oleh Dokter dan Perawat',
                'codes' => ['doctor_schedule_punctuality', 'doctor_explanation', 'nurse_responsiveness'],
            ],
            [
                'key' => 'staff_communication',
                'label' => 'Komunikasi dengan petugas',
                'codes' => ['staff_information_clarity', 'staff_friendliness', 'staff_problem_solving'],
            ],
            [
                'key' => 'overall_experience',
                'label' => 'Kualitas Keseluruhan Pengalaman',
                'codes' => ['overall_outpatient_experience', 'recommend_hospital'],
            ],
        ],
        'rawat-inap' => [
            [
                'key' => 'comfort_facilities',
                'label' => 'Kenyamanan dan Fasilitas',
                'codes' => ['room_bed_comfort', 'room_cleanliness', 'room_facilities', 'environment_peace'],
            ],
            [
                'key' => 'care_quality',
                'label' => 'Kualitas Perawatan oleh Dokter dan Perawat',
                'codes' => ['doctor_visit_frequency', 'doctor_explanation', 'nurse_responsiveness', 'nurse_care_quality'],
            ],
            [
                'key' => 'medical_communication',
                'label' => 'Komunikasi dengan staf medis',
                'codes' => ['medical_staff_info', 'decision_involvement', 'procedure_adequacy', 'family_communication'],
            ],
            [
                'key' => 'food_nutrition',
                'label' => 'Layanan makanan dan nutrisi',
                'codes' => ['food_quality', 'diet_menu_suitability', 'diet_explanation', 'overall_food_service'],
            ],
            [
                'key' => 'overall_experience',
                'label' => 'Kualitas Keseluruhan Pengalaman',
                'codes' => ['overall_inpatient_experience', 'information_ease', 'recommend_inpatient'],
            ],
        ],
        'igd' => [
            [
                'key' => 'response_speed',
                'label' => 'Kecepatan respon',
                'codes' => ['speed_triage_arrival', 'triage_efficiency', 'post_triage_care_speed', 'waiting_time_acceptable'],
            ],
            [
                'key' => 'crisis_communication',
                'label' => 'Kualitas komunikasi dalam krisis',
                'codes' => ['medical_explanation', 'informed_procedure_risks', 'staff_responsiveness', 'calm_communication'],
            ],
            [
                'key' => 'emotional_support',
                'label' => 'Dukungan emosional untuk pasien dan keluarga',
                'codes' => ['emotional_support', 'family_support', 'waiting_area_comfort', 'family_information_clarity'],
            ],
            [
                'key' => 'overall_experience',
                'label' => 'Kualitas keseluruhan pengalaman',
                'codes' => ['overall_igd_experience', 'information_accessibility', 'recommend_igd'],
            ],
        ],
    ];

    /**
     * Redaksi pernyataan lengkap resmi untuk laporan matriks bulanan, Excel, dan PDF Marketing.
     *
     * @var array<string, array<string, string>>
     */
    public const STATEMENTS = [
        'rawat-jalan' => [
            'waiting_room_comfort' => 'Penilaian terhadap kenyamanan ruang tunggu',
            'examination_room_comfort' => 'Kepuasan dengan kenyamanan dan kualitas fasilitas di ruang pemeriksaan dokter',
            'parking_staff' => 'Penilaian ketersediaan dan keramahan petugas parkir',
            'doctor_schedule_punctuality' => 'Kepuasan dengan ketepatan jadwal praktek dokter',
            'doctor_explanation' => 'Kepuasan dengan penjelasan dokter tentang kondisi kesehatan dan rencana perawatan yang akan dijalani',
            'nurse_responsiveness' => 'Penilaian ketersediaan dan responsivitas perawat dalam memenuhi kebutuhan pasien',
            'staff_information_clarity' => 'Kepuasan dengan informasi yang diberikan oleh petugas (pendaftaran, apoteker, analis, radiografer, kasir) mengenai prosedur yang akan dilakukan, pembiayaan, dan obat-obatan yang harus dikonsumsi',
            'staff_friendliness' => 'Kepuasan dengan keramahan petugas (pendaftaran, apoteker, analis, radiografer, kasir) dalam memberikan informasi',
            'staff_problem_solving' => 'Kepuasan dengan kemampuan petugas dalam memberikan saran dan Solusi atas keluhan',
            'overall_outpatient_experience' => 'Penilaian keseluruhan pengalaman selama melakukan pelayanan rawat jalan di Rumah Sakit St. Elisabeth Semarang',
            'recommend_hospital' => 'Anda akan merekomendasikan rumah sakit ini kepada teman atau keluarga',
        ],
        'rawat-inap' => [
            'room_bed_comfort' => 'Penilaian terhadap kenyamanan kamar dan tempat tidur selama masa rawat inap',
            'room_cleanliness' => 'Penilaian terhadap kebersihan kamar dan kamar mandi yang Anda gunakan selama masa rawat inap',
            'room_facilities' => 'Kepuasan dengan ketersediaan dan kualitas fasilitas di kamar (misalnya, AC, TV, perlengkapan mandi)',
            'environment_peace' => 'Ketenangan dan keamanan lingkungan selama Anda dirawat inap',
            'doctor_visit_frequency' => 'Kepuasan dengan frekuensi kunjungan dokter selama masa rawat inap',
            'doctor_explanation' => 'Kepuasan akan penjelasan Dokter tentang kondisi kesehatan Anda dan rencana perawatan yang akan dijalani',
            'nurse_responsiveness' => 'Penilaian ketersediaan dan responsivitas perawat dalam memenuhi kebutuhan selama masa rawat inap',
            'nurse_care_quality' => 'Kepuasan dengan kualitas perawatan yang diberikan oleh perawat selama masa rawat inap',
            'medical_staff_info' => 'Kepuasan akan kejelasan informasi yang diberikan oleh staf medis mengenai kondisi kesehatan, prosedur yang akan dilakukan, dan obat-obatan yang harus Anda konsumsi',
            'decision_involvement' => 'Keterlibatan dalam pengambilan keputusan mengenai perawatan dan pengobatan yang diterima baik',
            'procedure_adequacy' => 'Penjelasan tentang prosedur medis yang akan dilakukan, termasuk risiko dan manfaatnya memadai',
            'family_communication' => 'Komunikasi yang dilakukan oleh staf medis dengan keluarga mengenai kondisi dan perawatan selama masa rawat inap baik',
            'food_quality' => 'Penilaian terhadap kualitas dan rasa makanan yang disediakan selama masa rawat inap',
            'diet_menu_suitability' => 'Ketersediaan pilihan menu yang sesuai dengan kebutuhan diet selama masa rawat inap',
            'diet_explanation' => 'Penjelasan tentang pentingnya diet dan bagaimana makanan yang disediakan mendukung proses penyembuhan baik',
            'overall_food_service' => 'Kepuasan secara keseluruhan dengan layanan makanan yang disediakan selama masa rawat inap',
            'overall_inpatient_experience' => 'Kepuasan keseluruhan pengalaman Anda selama masa rawat inap',
            'information_ease' => 'Kemudahan mendapatkan informasi yang dibutuhkan selama masa rawat inap',
            'recommend_inpatient' => 'Keinginan untuk Merekomendasikan Rumah Sakit',
        ],
        'igd' => [
            'speed_triage_arrival' => 'Kecepatan ditangani oleh petugas IGD setelah tiba',
            'triage_efficiency' => 'Penilaian terhadap kecepatan dan efisiensi dalam proses triase (penilaian awal kondisi) yang dijalani',
            'post_triage_care_speed' => 'Kecepatan menerima perawatan atau intervensi medis setelah proses triase',
            'waiting_time_acceptable' => 'Waktu tunggu untuk menerima perawatan lanjutan setelah penilaian awal dapat diterima',
            'medical_explanation' => 'Kepuasan terkait penjelasan dokter atau perawat tentang kondisi kesehatan dan langkah-langkah perawatan yang akan diambil',
            'informed_procedure_risks' => 'Kepuasan pemberitahuan tentang prosedur medis yang akan dilakukan, termasuk risiko dan manfaatnya',
            'staff_responsiveness' => 'Dokter atau perawat responsif dalam menjawab pertanyaan atau kekhawatiran Anda selama berada di IGD',
            'calm_communication' => 'Seberapa baik staf medis menyampaikan informasi penting dengan tenang dan jelas, meskipun dalam situasi darurat atau krisis',
            'emotional_support' => 'Seberapa baik perawat atau dokter memberikan dukungan emosional kepada Anda selama perawatan di IGD',
            'family_support' => 'Keluarga Anda merasa diperhatikan dan diberikan dukungan emosional oleh staf IGD',
            'waiting_area_comfort' => 'Penilaian terhadap kenyamanan dan fasilitas di area tunggu IGD untuk keluarga',
            'family_information_clarity' => 'Seberapa baik keluarga Anda menerima informasi yang konsisten dan jelas tentang kondisi dan perawatan Anda selama di IGD',
            'overall_igd_experience' => 'Penilaian pengalaman di Instalasi Gawat Darurat secara keseluruhan',
            'information_accessibility' => 'Seberapa mudah Anda mendapatkan informasi yang Anda butuhkan selama berada di IGD',
            'recommend_igd' => 'Anda akan merekomendasikan Instalasi Gawat Darurat RS St. Elisabeth Semarang kepada teman atau keluarga',
        ],
    ];

    /**
     * Teks pertanyaan pengisian publik untuk Web Frontend (GET /api/v1/cms/questionnaires/schema).
     *
     * @var array<string, array<string, string>>
     */
    public const QUESTION_PROMPTS = [
        'igd' => [
            'speed_triage_arrival' => 'Seberapa cepat Anda ditangani oleh petugas IGD setelah tiba?',
            'triage_efficiency' => 'Bagaimana penilaian Anda terhadap kecepatan dan efisiensi dalam proses triase (penilaian awal kondisi) yang Anda jalani?',
            'post_triage_care_speed' => 'Seberapa puas Anda akan kecepatan Anda menerima perawatan atau intervensi medis setelah proses triase?',
            'waiting_time_acceptable' => 'Anda merasa waktu tunggu untuk menerima perawatan lanjutan setelah penilaian awal dapat diterima',
            'medical_explanation' => 'Seberapa puas Anda terkait penjelasan dokter atau perawat tentang kondisi kesehatan Anda dan langkah-langkah perawatan yang akan diambil?',
            'informed_procedure_risks' => 'Anda diberitahu tentang prosedur medis yang akan dilakukan, termasuk risiko dan manfaatnya',
            'staff_responsiveness' => 'Dokter atau perawat responsif dalam menjawab pertanyaan atau kekhawatiran Anda selama berada di IGD',
            'calm_communication' => 'Seberapa baik staf medis menyampaikan informasi penting dengan tenang dan jelas, meskipun dalam situasi darurat atau krisis?',
            'emotional_support' => 'Seberapa baik perawat atau dokter memberikan dukungan emosional kepada Anda selama perawatan di IGD?',
            'family_support' => 'Keluarga Anda merasa diperhatikan dan diberikan dukungan emosional oleh staf IGD',
            'waiting_area_comfort' => 'Bagaimana penilaian Anda terhadap kenyamanan dan fasilitas di area tunggu IGD untuk keluarga?',
            'family_information_clarity' => 'Seberapa baik keluarga Anda menerima informasi yang konsisten dan jelas tentang kondisi dan perawatan Anda selama di IGD?',
            'overall_igd_experience' => 'Secara keseluruhan, bagaimana Anda menilai pengalaman Anda di Instalasi Gawat Darurat?',
            'information_accessibility' => 'Seberapa mudah Anda mendapatkan informasi yang Anda butuhkan selama berada di IGD?',
            'recommend_igd' => 'Anda akan merekomendasikan Unit Gawat Darurat RS St. Elisabeth Semarang kepada teman atau keluarga',
        ],
        'rawat-jalan' => [
            'waiting_room_comfort' => 'Bagaimana penilaian Anda terhadap kenyamanan ruang tunggu rawat jalan?',
            'examination_room_comfort' => 'Seberapa puas Anda dengan kenyamanan dan kualitas fasilitas di ruang pemeriksaan dokter?',
            'parking_staff' => 'Bagaimana Anda menilai ketersediaan dan keramahan petugas parkir?',
            'doctor_schedule_punctuality' => 'Seberapa puas Anda dengan ketepatan jadwal praktek dokter?',
            'doctor_explanation' => 'Seberapa puas Anda dengan penjelasan Dokter tentang kondisi kesehatan Anda dan rencana perawatan yang akan dijalani?',
            'nurse_responsiveness' => 'Bagaimana Anda menilai ketersediaan dan responsivitas perawat dalam memenuhi kebutuhan Anda?',
            'staff_information_clarity' => 'Seberapa puas Anda dengan informasi yang diberikan oleh petugas (pendaftaran, apoteker, analis, radiografer, kasir) mengenai prosedur yang akan dilakukan, pembiayaan, dan obat-obatan yang harus Anda konsumsi?',
            'staff_friendliness' => 'Seberapa puas Anda dengan keramahan petugas (pendaftaran, apoteker, analis, radiografer, kasir) dalam memberikan informasi kepada anda?',
            'staff_problem_solving' => 'Seberapa puas anda dengan kemampuan petugas kami dalam memberikan saran dan Solusi atas keluhan anda?',
            'overall_outpatient_experience' => 'Bagaimana Anda menilai keseluruhan pengalaman Anda selama melakukan pelayanan rawat jalan di Rumah Sakit St. Elisabeth Semarang?',
            'recommend_hospital' => 'Anda akan merekomendasikan rumah sakit ini kepada teman atau keluarga',
        ],
        'rawat-inap' => [
            'room_bed_comfort' => 'Bagaimana penilaian Anda terhadap kenyamanan kamar dan tempat tidur selama masa rawat inap?',
            'room_cleanliness' => 'Bagaimana penilaian Anda terhadap kebersihan kamar dan kamar mandi yang Anda gunakan selama masa rawat inap?',
            'room_facilities' => 'Seberapa puas Anda dengan ketersediaan dan kualitas fasilitas di kamar (misalnya, AC, TV, perlengkapan mandi)?',
            'environment_peace' => 'Bagaimana Anda menilai ketenangan dan keamanan lingkungan selama Anda dirawat inap?',
            'doctor_visit_frequency' => 'Seberapa puas Anda dengan frekuensi kunjungan dokter selama masa rawat inap Anda?',
            'doctor_explanation' => 'Seberapa puas Anda akan penjelasan Dokter tentang kondisi kesehatan Anda dan rencana perawatan yang akan dijalani?',
            'nurse_responsiveness' => 'Bagaimana Anda menilai ketersediaan dan responsivitas perawat dalam memenuhi kebutuhan Anda selama masa rawat inap?',
            'nurse_care_quality' => 'Seberapa puas Anda dengan kualitas perawatan yang diberikan oleh perawat selama masa rawat inap?',
            'medical_staff_info' => 'Seberapa puas Anda akan kejelasan informasi yang diberikan oleh staf medis mengenai kondisi kesehatan Anda, prosedur yang akan dilakukan, dan obat-obatan yang harus Anda konsumsi?',
            'decision_involvement' => 'Seberapa baik Anda dilibatkan dalam pengambilan keputusan mengenai perawatan dan pengobatan yang Anda terima?',
            'procedure_adequacy' => 'Seberapa memadai penjelasan tentang prosedur medis yang akan dilakukan, termasuk risiko dan manfaatnya?',
            'family_communication' => 'Seberapa baik komunikasi yang dilakukan oleh staf medis dengan keluarga Anda mengenai kondisi dan perawatan Anda selama masa rawat inap?',
            'food_quality' => 'Bagaimana penilaian Anda terhadap kualitas dan rasa makanan yang disediakan selama masa rawat inap?',
            'diet_menu_suitability' => 'Anda mendapatkan pilihan menu yang sesuai dengan kebutuhan diet Anda selama masa rawat inap',
            'diet_explanation' => 'Seberapa baik Anda diberi penjelasan tentang pentingnya diet dan bagaimana makanan yang disediakan mendukung proses penyembuhan Anda?',
            'overall_food_service' => 'Seberapa puas Anda secara keseluruhan dengan layanan makanan yang disediakan selama masa rawat inap?',
            'overall_inpatient_experience' => 'Bagaimana Anda menilai keseluruhan pengalaman Anda selama masa rawat inap di RS Elisabeth Semarang?',
            'information_ease' => 'Seberapa mudah Anda mendapatkan informasi yang Anda butuhkan selama masa rawat inap?',
            'recommend_inpatient' => 'Anda akan merekomendasikan RS St. Elisabeth Semarang kepada teman atau keluarga',
        ],
    ];

    public const SUGGESTION_PROMPTS = [
        'igd' => 'Apakah ada saran atau masukan yang Anda miliki untuk meningkatkan layanan di Unit Gawat Darurat kami?',
        'rawat-jalan' => 'Apakah ada saran atau masukan yang Anda miliki untuk meningkatkan layanan rawat jalan di rumah sakit kami?',
        'rawat-inap' => 'Apakah ada saran atau masukan yang Anda miliki untuk meningkatkan layanan rawat inap di rumah sakit kami?',
    ];

    /** Label singkat operasional untuk pembacaan ringkas; kode lama tetap bisa ditampilkan. */
    public static function label(string $code): string
    {
        return [
            'speed_triage_arrival' => 'Kecepatan penanganan saat tiba',
            'triage_efficiency' => 'Efisiensi triase',
            'post_triage_care_speed' => 'Kecepatan perawatan setelah triase',
            'waiting_time_acceptable' => 'Kewajaran waktu tunggu',
            'medical_explanation' => 'Penjelasan medis',
            'informed_procedure_risks' => 'Informasi prosedur dan risiko',
            'staff_responsiveness' => 'Respons petugas',
            'calm_communication' => 'Komunikasi yang menenangkan',
            'emotional_support' => 'Dukungan emosional',
            'family_support' => 'Dukungan kepada keluarga',
            'waiting_area_comfort' => 'Kenyamanan ruang tunggu',
            'family_information_clarity' => 'Kejelasan informasi kepada keluarga',
            'overall_igd_experience' => 'Pengalaman IGD keseluruhan',
            'information_accessibility' => 'Akses informasi',
            'recommend_igd' => 'Rekomendasi IGD',
            'waiting_room_comfort' => 'Kenyamanan ruang tunggu',
            'examination_room_comfort' => 'Kenyamanan ruang pemeriksaan',
            'parking_staff' => 'Pelayanan petugas parkir',
            'doctor_schedule_punctuality' => 'Ketepatan jadwal dokter',
            'doctor_explanation' => 'Penjelasan dokter',
            'nurse_responsiveness' => 'Respons perawat',
            'staff_information_clarity' => 'Kejelasan informasi petugas',
            'staff_friendliness' => 'Keramahan petugas',
            'staff_problem_solving' => 'Penyelesaian masalah oleh petugas',
            'overall_outpatient_experience' => 'Pengalaman rawat jalan keseluruhan',
            'recommend_hospital' => 'Rekomendasi rumah sakit',
            'room_bed_comfort' => 'Kenyamanan kamar dan tempat tidur',
            'room_cleanliness' => 'Kebersihan kamar',
            'room_facilities' => 'Fasilitas kamar',
            'environment_peace' => 'Ketenangan lingkungan',
            'doctor_visit_frequency' => 'Frekuensi kunjungan dokter',
            'nurse_care_quality' => 'Kualitas asuhan perawat',
            'medical_staff_info' => 'Informasi tenaga medis',
            'decision_involvement' => 'Keterlibatan dalam keputusan',
            'procedure_adequacy' => 'Kecukupan prosedur',
            'family_communication' => 'Komunikasi dengan keluarga',
            'food_quality' => 'Kualitas makanan',
            'diet_menu_suitability' => 'Kesesuaian menu diet',
            'diet_explanation' => 'Penjelasan diet',
            'overall_food_service' => 'Pelayanan makanan keseluruhan',
            'overall_inpatient_experience' => 'Pengalaman rawat inap keseluruhan',
            'information_ease' => 'Kemudahan informasi',
            'recommend_inpatient' => 'Rekomendasi rawat inap',
        ][$code] ?? $code;
    }

    /** Redaksi pernyataan lengkap sesuai dokumen pelaporan Marketing. */
    public static function statement(string $unit, string $code): string
    {
        return self::STATEMENTS[$unit][$code] ?? self::label($code);
    }

    /** Memetakan label skala literal (4 skala) menjadi skor Likert 1..4. */
    public static function scoreForAnswer(mixed $answer): ?int
    {
        if (! is_string($answer)) {
            return null;
        }

        $trimmed = trim($answer);
        if ($trimmed === '') {
            return null;
        }

        foreach (self::SCALES as $scaleLabels) {
            $index = array_search($trimmed, $scaleLabels, true);
            if ($index !== false) {
                return (int) $index + 1;
            }
        }

        return null;
    }

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     items: list<array{code: string, scale: string, label: string, statement: string, prompt: string}>
     * }>
     */
    public static function dimensionsForUnit(string $unit): array
    {
        $groups = [];
        $unitQuestions = self::QUESTIONS[$unit] ?? [];

        foreach (self::DIMENSIONS[$unit] ?? [] as $dimension) {
            $items = [];
            foreach ($dimension['codes'] as $code) {
                if (! array_key_exists($code, $unitQuestions)) {
                    continue;
                }

                $items[] = [
                    'code' => $code,
                    'scale' => $unitQuestions[$code],
                    'label' => self::label($code),
                    'statement' => self::statement($unit, $code),
                    'prompt' => self::QUESTION_PROMPTS[$unit][$code] ?? self::statement($unit, $code),
                ];
            }

            $groups[] = [
                'key' => $dimension['key'],
                'label' => $dimension['label'],
                'items' => $items,
            ];
        }

        return $groups;
    }

    /**
     * Susun payload skema penuh untuk endpoint GET /api/v1/cms/questionnaires/schema.
     *
     * @return array<string, mixed>
     */
    public static function toApiSchema(): array
    {
        $units = [];

        foreach (['rawat-jalan', 'rawat-inap', 'igd'] as $unitKey) {
            $questions = [];
            foreach (self::QUESTIONS[$unitKey] as $code => $scale) {
                $questions[] = [
                    'code' => $code,
                    'scale' => $scale,
                    'text' => self::QUESTION_PROMPTS[$unitKey][$code] ?? self::statement($unitKey, $code),
                    'statement' => self::statement($unitKey, $code),
                    'short_label' => self::label($code),
                ];
            }

            $units[$unitKey] = [
                'type' => $unitKey,
                'label' => self::UNIT_LABELS[$unitKey],
                'report_header' => self::UNIT_REPORT_HEADERS[$unitKey],
                'is_suggestion_required' => $unitKey === 'rawat-jalan',
                'suggestion_prompt' => self::SUGGESTION_PROMPTS[$unitKey],
                'dimensions' => self::dimensionsForUnit($unitKey),
                'questions' => $questions,
            ];
        }

        $schema = [
            'scales' => self::SCALES,
            'demographics' => self::DEMOGRAPHICS,
            'allowed_sources' => ['qr_barcode', 'web_public'],
            'units' => $units,
        ];

        $schema['version_hash'] = substr(hash('sha256', (string) json_encode($schema)), 0, 16);

        return $schema;
    }
}
