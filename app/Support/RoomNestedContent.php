<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

class RoomNestedContent
{
    public const MAIN_GROUP = [
        'id' => 'Fasilitas Utama',
        'en' => 'Primary Facilities',
    ];

    public const ADDITIONAL_GROUP = [
        'id' => 'Fasilitas Tambahan',
        'en' => 'Supplementary Facilities',
    ];

    public static function combineAmenities(array $mainItems, array $additionalItems = []): array
    {
        if (empty($mainItems) && empty($additionalItems)) {
            return [];
        }

        $amenities = [
            [
                'group' => self::MAIN_GROUP,
                'items' => array_values($mainItems),
            ],
        ];

        if (! empty($additionalItems)) {
            $amenities[] = [
                'group' => self::ADDITIONAL_GROUP,
                'items' => array_values($additionalItems),
            ];
        }

        return $amenities;
    }

    public static function splitAmenities(?array $amenities): array
    {
        $main = [];
        $additional = [];

        if (empty($amenities)) {
            return ['main' => [], 'additional' => []];
        }

        $hasKnownGroup = false;
        foreach ($amenities as $group) {
            $groupId = $group['group']['id'] ?? '';
            $groupEn = $group['group']['en'] ?? '';

            if (in_array($groupId, ['Fasilitas Utama', 'Fasilitas Kamar'], true)
                || in_array($groupEn, ['Primary Facilities', 'Main Facilities', 'Room Facilities'], true)
                || in_array($groupId, ['Fasilitas Tambahan'], true)
                || in_array($groupEn, ['Supplementary Facilities', 'Additional Facilities'], true)) {
                $hasKnownGroup = true;
                break;
            }
        }

        if ($hasKnownGroup) {
            foreach ($amenities as $group) {
                $groupId = $group['group']['id'] ?? '';
                $groupEn = $group['group']['en'] ?? '';
                $items = is_array($group['items'] ?? null) ? $group['items'] : [];

                if (in_array($groupId, ['Fasilitas Utama', 'Fasilitas Kamar'], true)
                    || in_array($groupEn, ['Primary Facilities', 'Main Facilities', 'Room Facilities'], true)) {
                    $main = array_merge($main, $items);
                } else {
                    $additional = array_merge($additional, $items);
                }
            }
        } else {
            foreach ($amenities as $index => $group) {
                $items = is_array($group['items'] ?? null) ? $group['items'] : [];
                if ($index === 0) {
                    $main = array_merge($main, $items);
                } else {
                    $additional = array_merge($additional, $items);
                }
            }
        }

        return [
            'main' => array_values($main),
            'additional' => array_values($additional),
        ];
    }

    public static function prepare(array $data): array
    {
        $data = self::trimStrings($data);

        foreach (['amenities', 'highlight_tags'] as $field) {
            if (is_array($data[$field] ?? null)) {
                $data[$field] = array_values($data[$field]);
            }
        }

        if (! is_array($data['amenities'] ?? null)) {
            return $data;
        }

        foreach ($data['amenities'] as &$group) {
            if (! is_array($group) || ! is_array($group['items'] ?? null)) {
                continue;
            }

            $group['items'] = array_values($group['items']);

            foreach ($group['items'] as &$item) {
                if (is_array($item) && self::emptyPair($item['value'] ?? null)) {
                    $item['value'] = null;
                }
            }
            unset($item);
        }
        unset($group);

        return $data;
    }

    public static function validator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($data, [
            'amenities' => ['nullable', 'array', 'list'],
            'amenities.*' => ['required', 'array:group,items'],
            'amenities.*.group' => ['required', 'array:id,en'],
            'amenities.*.group.id' => ['required', 'string', 'max:100'],
            'amenities.*.group.en' => ['required', 'string', 'max:100'],
            'amenities.*.items' => ['present', 'array', 'list'],
            'amenities.0.items' => ['required_with:amenities.0', 'array', 'list', 'min:1'],
            'amenities.*.items.*' => ['required', 'array:name,value,show_in_comparison'],
            'amenities.*.items.*.name' => ['required', 'array:id,en'],
            'amenities.*.items.*.name.id' => ['required', 'string', 'max:100'],
            'amenities.*.items.*.name.en' => ['required', 'string', 'max:100'],
            'amenities.*.items.*.value' => ['nullable', 'array:id,en'],
            'amenities.*.items.*.value.id' => ['required_with:amenities.*.items.*.value', 'nullable', 'string', 'max:255'],
            'amenities.*.items.*.value.en' => ['required_with:amenities.*.items.*.value', 'nullable', 'string', 'max:255'],
            'amenities.*.items.*.show_in_comparison' => ['required', 'boolean'],
            'highlight_tags' => ['nullable', 'array', 'list'],
            'highlight_tags.*' => ['required', 'array:icon,label'],
            'highlight_tags.*.icon' => ['required', 'string', 'max:100'],
            'highlight_tags.*.label' => ['required', 'array:id,en'],
            'highlight_tags.*.label.id' => ['required', 'string', 'max:100'],
            'highlight_tags.*.label.en' => ['required', 'string', 'max:100'],
            'whatsapp_text' => ['nullable', 'array:id,en'],
            'whatsapp_text.id' => ['required_with:whatsapp_text', 'string', 'max:255'],
            'whatsapp_text.en' => ['required_with:whatsapp_text', 'string', 'max:255'],
        ]);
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
        return $value === null || (is_array($value) && array_diff(array_keys($value), ['id', 'en']) === []
            && in_array($value['id'] ?? null, [null, ''], true) && in_array($value['en'] ?? null, [null, ''], true));
    }

    /** Project only display text; shared order, flags, and icons remain identical. */
    public static function amenities(?array $groups, string $locale): array
    {
        $projected = [];

        foreach ($groups ?? [] as $group) {
            if (! is_array($group)) {
                continue;
            }

            $groupLabel = is_array($group['group'] ?? null)
                ? (string) ($group['group'][$locale] ?? '')
                : '';

            $rawItems = is_array($group['items'] ?? null) ? $group['items'] : [];
            $items = [];

            foreach ($rawItems as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $name = is_array($item['name'] ?? null)
                    ? (string) ($item['name'][$locale] ?? '')
                    : '';
                $rawValue = is_array($item['value'] ?? null)
                    ? ($item['value'][$locale] ?? null)
                    : null;

                $items[] = [
                    'name' => $name,
                    'value' => is_string($rawValue) && trim($rawValue) !== '' ? $rawValue : null,
                    'show_in_comparison' => (bool) ($item['show_in_comparison'] ?? false),
                ];
            }

            $projected[] = [
                'group' => $groupLabel,
                'items' => $items,
            ];
        }

        return $projected;
    }

    public static function highlightTags(?array $tags, string $locale): array
    {
        $projected = [];

        foreach ($tags ?? [] as $tag) {
            if (! is_array($tag)) {
                continue;
            }

            $projected[] = [
                'icon' => is_string($tag['icon'] ?? null) ? $tag['icon'] : '',
                'label' => is_array($tag['label'] ?? null) ? (string) ($tag['label'][$locale] ?? '') : '',
            ];
        }

        return $projected;
    }
}
