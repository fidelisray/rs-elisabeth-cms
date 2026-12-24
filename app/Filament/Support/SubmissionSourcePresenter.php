<?php

declare(strict_types=1);

namespace App\Filament\Support;

final class SubmissionSourcePresenter
{
    public static function label(?string $source): string
    {
        return match (trim((string) $source)) {
            'web_public', 'web' => __('Website'),
            'qr_barcode' => __('QR Code'),
            'whatsapp_cta' => __('WhatsApp'),
            '' => '-',
            default => (string) $source,
        };
    }

    public static function color(?string $source): string
    {
        return match (trim((string) $source)) {
            'web_public', 'web' => 'info',
            'qr_barcode' => 'primary',
            'whatsapp_cta' => 'success',
            default => 'gray',
        };
    }
}
