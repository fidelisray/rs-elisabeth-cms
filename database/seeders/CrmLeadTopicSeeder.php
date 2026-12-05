<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CrmLeadTopic;
use App\Observers\WebFrontendWebhookObserver;
use Illuminate\Database\Seeder;

class CrmLeadTopicSeeder extends Seeder
{
    public function run(): void
    {
        $topics = [
            [
                'slug' => 'pendaftaran-jadwal-dokter',
                'name' => [
                    'id' => 'Pendaftaran & Jadwal Dokter',
                    'en' => 'Registration & Doctor Schedule',
                ],
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'biaya-estimasi-tindakan',
                'name' => [
                    'id' => 'Informasi Biaya & Estimasi Tindakan',
                    'en' => 'Cost & Procedure Estimation',
                ],
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'slug' => 'bpjs-asuransi-rekanan',
                'name' => [
                    'id' => 'BPJS Kesehatan & Asuransi Rekanan',
                    'en' => 'BPJS & Partner Insurance',
                ],
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'slug' => 'medical-check-up',
                'name' => [
                    'id' => 'Medical Check-Up (MCU)',
                    'en' => 'Medical Check-Up (MCU)',
                ],
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'slug' => 'penunjang-medis',
                'name' => [
                    'id' => 'Laboratorium, Radiologi & Farmasi',
                    'en' => 'Laboratory, Radiology & Pharmacy',
                ],
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'slug' => 'rawat-inap-fasilitas',
                'name' => [
                    'id' => 'Rawat Inap & Fasilitas Kamar',
                    'en' => 'Inpatient Care & Room Facilities',
                ],
                'sort_order' => 6,
                'is_active' => true,
            ],
        ];

        WebFrontendWebhookObserver::withoutDispatching(function () use ($topics): void {
            foreach ($topics as $topic) {
                CrmLeadTopic::withTrashed()->updateOrCreate(
                    ['slug' => $topic['slug']],
                    [
                        'name' => $topic['name'],
                        'sort_order' => $topic['sort_order'],
                        'is_active' => $topic['is_active'],
                        'deleted_at' => null,
                    ]
                );
            }
        });
    }
}
