<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PromotionCategory;
use App\Observers\WebFrontendWebhookObserver;
use Illuminate\Database\Seeder;

class PromotionCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'slug' => 'vaksinasi',
                'name' => [
                    'id' => 'Vaksinasi',
                    'en' => 'Vaccination',
                ],
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'laboratorium',
                'name' => [
                    'id' => 'Laboratorium',
                    'en' => 'Laboratory',
                ],
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'slug' => 'rehabilitasi',
                'name' => [
                    'id' => 'Rehabilitasi',
                    'en' => 'Rehabilitation',
                ],
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'slug' => 'medical-check-up',
                'name' => [
                    'id' => 'Medical Check-Up',
                    'en' => 'Medical Check-Up',
                ],
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'slug' => 'jantung',
                'name' => [
                    'id' => 'Jantung',
                    'en' => 'Cardiology',
                ],
                'sort_order' => 5,
                'is_active' => true,
            ],
        ];

        WebFrontendWebhookObserver::withoutDispatching(function () use ($categories): void {
            foreach ($categories as $category) {
                PromotionCategory::withTrashed()->updateOrCreate(
                    ['slug' => $category['slug']],
                    [
                        'name' => $category['name'],
                        'sort_order' => $category['sort_order'],
                        'is_active' => $category['is_active'],
                        'deleted_at' => null,
                    ]
                );
            }
        });
    }
}
