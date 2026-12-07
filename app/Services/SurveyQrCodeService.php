<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\DynamicForm\DynamicFormShareService;
use InvalidArgumentException;

/**
 * Builds public URLs and printable QR codes for the 3 static patient satisfaction surveys
 * (Rawat Jalan, Rawat Inap, IGD) by reusing DynamicFormShareService's QR renderer.
 */
final class SurveyQrCodeService
{
    /**
     * @var list<string>
     */
    public const UNITS = ['rawat-jalan', 'rawat-inap', 'igd'];

    public function __construct(
        private readonly DynamicFormShareService $shareService,
    ) {}

    /**
     * @return array{
     *     is_configured: bool,
     *     base_url: ?string,
     *     units: list<array{
     *         key: string,
     *         label: string,
     *         relative_path: string,
     *         public_url: ?string,
     *         qr_url: ?string,
     *         qr_preview_data_uri: ?string
     *     }>
     * }
     */
    public function buildUnitsModalData(): array
    {
        $baseUrl = $this->shareService->resolvePublicBaseUrl();
        $paths = (array) config('web_frontend.questionnaire_paths', []);
        $labels = [
            'rawat-jalan' => __('Rawat Jalan'),
            'rawat-inap' => __('Rawat Inap'),
            'igd' => __('IGD'),
        ];

        $units = [];
        foreach (self::UNITS as $unitKey) {
            $relative = '/'.ltrim((string) ($paths[$unitKey] ?? "/kuesioner/{$unitKey}"), '/');
            $publicUrl = $baseUrl !== null ? $baseUrl.$relative : null;
            $qrUrl = $publicUrl !== null ? $publicUrl.'?source=qr_barcode' : null;

            $units[] = [
                'key' => $unitKey,
                'label' => $labels[$unitKey],
                'relative_path' => $relative,
                'public_url' => $publicUrl,
                'qr_url' => $qrUrl,
                'qr_preview_data_uri' => $qrUrl !== null ? $this->shareService->renderQrSvgDataUri($qrUrl) : null,
            ];
        }

        return [
            'is_configured' => $baseUrl !== null,
            'base_url' => $baseUrl,
            'units' => $units,
        ];
    }

    public function resolveQrUrlForUnit(string $unitKey): ?string
    {
        if (! in_array($unitKey, self::UNITS, true)) {
            throw new InvalidArgumentException("Unit survei tidak dikenal: {$unitKey}");
        }

        $baseUrl = $this->shareService->resolvePublicBaseUrl();
        if ($baseUrl === null) {
            return null;
        }

        $paths = (array) config('web_frontend.questionnaire_paths', []);
        $relative = '/'.ltrim((string) ($paths[$unitKey] ?? "/kuesioner/{$unitKey}"), '/');

        return $baseUrl.$relative.'?source=qr_barcode';
    }

    public function renderSvgForUnit(string $unitKey): ?string
    {
        $url = $this->resolveQrUrlForUnit($unitKey);

        return $url !== null ? $this->shareService->renderQrSvg($url, withXmlHeader: true) : null;
    }

    public function renderPngForUnit(string $unitKey): ?string
    {
        $url = $this->resolveQrUrlForUnit($unitKey);

        return $url !== null ? $this->shareService->renderQrPng($url) : null;
    }
}
