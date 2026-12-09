<?php

declare(strict_types=1);

use App\Support\BilingualJsonConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE "doctors" DROP CONSTRAINT IF EXISTS "doctors_location_translations_check"');
            DB::statement('ALTER TABLE "doctors" DROP CONSTRAINT IF EXISTS "doctors_experience_translations_check"');
            DB::statement('ALTER TABLE "doctors" DROP CONSTRAINT IF EXISTS "doctors_education_translations_check"');
        }

        Schema::table('doctors', function (Blueprint $table): void {
            if (! Schema::hasColumn('doctors', 'specializations')) {
                $table->jsonb('specializations')->nullable()->after('bio');
            }

            if (! Schema::hasColumn('doctors', 'certifications')) {
                $table->jsonb('certifications')->nullable()->after('education');
            }
        });

        // Konversi aman data education lama ({"id": "...", "en": "..."}) ke item pertama struktur array dwibahasa.
        DB::table('doctors')
            ->whereNotNull('education')
            ->orderBy('id')
            ->select(['id', 'education'])
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $decoded = is_string($row->education)
                        ? json_decode($row->education, true)
                        : $row->education;

                    if (! is_array($decoded) || array_is_list($decoded)) {
                        continue;
                    }

                    $idText = trim(str_replace("\xc2\xa0", ' ', strip_tags((string) ($decoded['id'] ?? ''))));
                    $enText = trim(str_replace("\xc2\xa0", ' ', strip_tags((string) ($decoded['en'] ?? ''))));

                    if ($idText === '' && $enText === '') {
                        DB::table('doctors')->where('id', $row->id)->update(['education' => null]);

                        continue;
                    }

                    $converted = [[
                        'degree' => null,
                        'institution' => [
                            'id' => $idText !== '' ? $idText : $enText,
                            'en' => $enText !== '' ? $enText : $idText,
                        ],
                        'year' => null,
                    ]];

                    DB::table('doctors')->where('id', $row->id)->update([
                        'education' => json_encode($converted, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });

        $columnsToDrop = array_values(array_filter(
            ['location', 'experience'],
            static fn (string $column): bool => Schema::hasColumn('doctors', $column),
        ));

        if ($columnsToDrop !== []) {
            Schema::table('doctors', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        Schema::table('doctors', function (Blueprint $table): void {
            if (! Schema::hasColumn('doctors', 'location')) {
                $table->jsonb('location')->nullable()->after('bio');
            }

            if (! Schema::hasColumn('doctors', 'experience')) {
                $table->jsonb('experience')->nullable()->after('location');
            }
        });

        // Kembalikan item pertama struktur education baru ke format objek bilingual lama bila ada.
        DB::table('doctors')
            ->whereNotNull('education')
            ->orderBy('id')
            ->select(['id', 'education'])
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $decoded = is_string($row->education)
                        ? json_decode($row->education, true)
                        : $row->education;

                    if (! is_array($decoded) || ! array_is_list($decoded)) {
                        continue;
                    }

                    $first = $decoded[0] ?? null;
                    if (! is_array($first)) {
                        DB::table('doctors')->where('id', $row->id)->update(['education' => null]);

                        continue;
                    }

                    $instId = trim((string) ($first['institution']['id'] ?? ''));
                    $instEn = trim((string) ($first['institution']['en'] ?? ''));
                    $degId = trim((string) ($first['degree']['id'] ?? ''));
                    $degEn = trim((string) ($first['degree']['en'] ?? ''));

                    $idText = $instId !== '' ? $instId : $degId;
                    $enText = $instEn !== '' ? $instEn : $degEn;

                    if ($idText === '' && $enText === '') {
                        DB::table('doctors')->where('id', $row->id)->update(['education' => null]);

                        continue;
                    }

                    DB::table('doctors')->where('id', $row->id)->update([
                        'education' => json_encode([
                            'id' => $idText !== '' ? $idText : $enText,
                            'en' => $enText !== '' ? $enText : $idText,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });

        $columnsToDrop = array_values(array_filter(
            ['specializations', 'certifications'],
            static fn (string $column): bool => Schema::hasColumn('doctors', $column),
        ));

        if ($columnsToDrop !== []) {
            Schema::table('doctors', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }

        BilingualJsonConstraints::add('doctors', [], ['location', 'experience', 'education']);
    }
};
