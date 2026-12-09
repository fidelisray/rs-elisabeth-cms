<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;

/**
 * Helper terpusat untuk normalisasi, validasi bilingual (ID & EN), evaluasi kelengkapan,
 * dan proyeksi API v1 pada 3 blok profil dokter terstruktur:
 * - specializations: Fokus Keahlian / Subspesialisasi
 * - education: Riwayat Pendidikan
 * - certifications: Sertifikat & Penghargaan (opsional untuk status kelengkapan)
 */
final class DoctorProfileContent
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     specializations: ?list<array<string, mixed>>,
     *     education: ?list<array<string, mixed>>,
     *     certifications: ?list<array<string, mixed>>
     * }
     */
    public static function prepare(array $data): array
    {
        $trimmed = self::trimStrings($data);

        return [
            'specializations' => self::normalizeSpecializations($trimmed['specializations'] ?? null),
            'education' => self::normalizeEducation($trimmed['education'] ?? null),
            'certifications' => self::normalizeCertifications($trimmed['certifications'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function validator(array $data): ValidatorContract
    {
        return Validator::make($data, [
            'specializations' => ['nullable', 'array', 'list'],
            'specializations.*' => ['required', 'array:name'],
            'specializations.*.name' => ['required', 'array:id,en'],
            'specializations.*.name.id' => ['required', 'string', 'max:150'],
            'specializations.*.name.en' => ['required', 'string', 'max:150'],

            'education' => ['nullable', 'array', 'list'],
            'education.*' => ['required', 'array:degree,institution,year'],
            'education.*.degree' => ['nullable', 'array:id,en'],
            'education.*.degree.id' => ['required_with:education.*.degree', 'nullable', 'string', 'max:150'],
            'education.*.degree.en' => ['required_with:education.*.degree', 'nullable', 'string', 'max:150'],
            'education.*.institution' => ['required', 'array:id,en'],
            'education.*.institution.id' => ['required', 'string', 'max:180'],
            'education.*.institution.en' => ['required', 'string', 'max:180'],
            'education.*.year' => ['nullable', 'string', 'max:20'],

            'certifications' => ['nullable', 'array', 'list'],
            'certifications.*' => ['required', 'array:title,issuer,year'],
            'certifications.*.title' => ['required', 'array:id,en'],
            'certifications.*.title.id' => ['required', 'string', 'max:180'],
            'certifications.*.title.en' => ['required', 'string', 'max:180'],
            'certifications.*.issuer' => ['nullable', 'array:id,en'],
            'certifications.*.issuer.id' => ['required_with:certifications.*.issuer', 'nullable', 'string', 'max:150'],
            'certifications.*.issuer.en' => ['required_with:certifications.*.issuer', 'nullable', 'string', 'max:150'],
            'certifications.*.year' => ['nullable', 'string', 'max:20'],
        ]);
    }

    /**
     * Memeriksa apakah suatu blok repeater memiliki minimal 1 entri valid pada locale tertentu
     * dan tidak ada entri yang kosong pada locale tersebut.
     *
     * @param  array<int, mixed>|null  $items
     */
    public static function hasFilledEntries(?array $items, string $locale, string $primaryKey): bool
    {
        if (! is_array($items) || $items === []) {
            return false;
        }

        foreach ($items as $item) {
            if (! is_array($item)) {
                return false;
            }

            $value = $item[$primaryKey][$locale] ?? null;
            if (! is_string($value) || self::cleanText($value) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Proyeksi daftar label Fokus Keahlian / Subspesialisasi untuk 1 locale aktif.
     *
     * @param  array<int, mixed>|null  $items
     * @return list<string>
     */
    public static function projectSpecializations(?array $items, string $locale): array
    {
        if (! is_array($items) || $items === []) {
            return [];
        }

        $projected = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = self::cleanText((string) ($item['name'][$locale] ?? ''));
            if ($label !== '') {
                $projected[] = $label;
            }
        }

        return $projected;
    }

    /**
     * Proyeksi daftar Riwayat Pendidikan untuk 1 locale aktif.
     *
     * @param  array<int, mixed>|null  $items
     * @return list<array{degree: ?string, institution: string, year: ?string}>
     */
    public static function projectEducation(?array $items, string $locale): array
    {
        if (! is_array($items) || $items === []) {
            return [];
        }

        $projected = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $institution = self::cleanText((string) ($item['institution'][$locale] ?? ''));
            $degreeRaw = is_array($item['degree'] ?? null) ? self::cleanText((string) ($item['degree'][$locale] ?? '')) : '';
            $yearRaw = isset($item['year']) && is_string($item['year']) ? self::cleanText($item['year']) : '';

            if ($institution === '' && $degreeRaw === '') {
                continue;
            }

            $projected[] = [
                'degree' => $degreeRaw !== '' ? $degreeRaw : null,
                'institution' => $institution,
                'year' => $yearRaw !== '' ? $yearRaw : null,
            ];
        }

        return $projected;
    }

    /**
     * Proyeksi daftar Sertifikat & Penghargaan untuk 1 locale aktif.
     *
     * @param  array<int, mixed>|null  $items
     * @return list<array{title: string, issuer: ?string, year: ?string}>
     */
    public static function projectCertifications(?array $items, string $locale): array
    {
        if (! is_array($items) || $items === []) {
            return [];
        }

        $projected = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = self::cleanText((string) ($item['title'][$locale] ?? ''));
            $issuerRaw = is_array($item['issuer'] ?? null) ? self::cleanText((string) ($item['issuer'][$locale] ?? '')) : '';
            $yearRaw = isset($item['year']) && is_string($item['year']) ? self::cleanText($item['year']) : '';

            if ($title === '') {
                continue;
            }

            $projected[] = [
                'title' => $title,
                'issuer' => $issuerRaw !== '' ? $issuerRaw : null,
                'year' => $yearRaw !== '' ? $yearRaw : null,
            ];
        }

        return $projected;
    }

    /**
     * @return ?list<array<string, mixed>>
     */
    private static function normalizeSpecializations(mixed $raw): ?array
    {
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        $items = [];
        foreach (array_values($raw) as $entry) {
            if (! is_array($entry)) {
                $items[] = $entry;

                continue;
            }

            $name = $entry['name'] ?? null;
            if (self::emptyPair($name)) {
                continue;
            }

            $items[] = [
                'name' => $name,
            ];
        }

        return $items === [] ? null : $items;
    }

    /**
     * @return ?list<array<string, mixed>>
     */
    private static function normalizeEducation(mixed $raw): ?array
    {
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        $items = [];
        foreach (array_values($raw) as $entry) {
            if (! is_array($entry)) {
                $items[] = $entry;

                continue;
            }

            $degree = self::emptyPair($entry['degree'] ?? null) ? null : $entry['degree'];
            $institution = $entry['institution'] ?? null;
            $year = isset($entry['year']) && is_string($entry['year']) && $entry['year'] !== ''
                ? $entry['year']
                : null;

            if ($degree === null && self::emptyPair($institution) && $year === null) {
                continue;
            }

            $items[] = [
                'degree' => $degree,
                'institution' => $institution,
                'year' => $year,
            ];
        }

        return $items === [] ? null : $items;
    }

    /**
     * @return ?list<array<string, mixed>>
     */
    private static function normalizeCertifications(mixed $raw): ?array
    {
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        $items = [];
        foreach (array_values($raw) as $entry) {
            if (! is_array($entry)) {
                $items[] = $entry;

                continue;
            }

            $title = $entry['title'] ?? null;
            $issuer = self::emptyPair($entry['issuer'] ?? null) ? null : $entry['issuer'];
            $year = isset($entry['year']) && is_string($entry['year']) && $entry['year'] !== ''
                ? $entry['year']
                : null;

            if (self::emptyPair($title) && $issuer === null && $year === null) {
                continue;
            }

            $items[] = [
                'title' => $title,
                'issuer' => $issuer,
                'year' => $year,
            ];
        }

        return $items === [] ? null : $items;
    }

    private static function trimStrings(mixed $value): mixed
    {
        if (is_string($value)) {
            return trim(str_replace("\xc2\xa0", ' ', $value));
        }

        return is_array($value) ? array_map(self::trimStrings(...), $value) : $value;
    }

    private static function emptyPair(mixed $value): bool
    {
        return $value === null || (
            is_array($value)
            && array_diff(array_keys($value), ['id', 'en']) === []
            && in_array($value['id'] ?? null, [null, ''], true)
            && in_array($value['en'] ?? null, [null, ''], true)
        );
    }

    private static function cleanText(string $value): string
    {
        $plain = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\xc2\xa0", ' ', $plain));
    }
}
