<?php

declare(strict_types=1);

namespace App\Support;

class WhatsappLink
{
    /**
     * Tautan wa.me untuk nomor yang bisa memakai WhatsApp, atau null untuk telepon rumah dan nomor yang terlalu pendek.
     */
    public static function to(?string $phoneNumber, string $message): ?string
    {
        $digits = (string) preg_replace('/[^0-9]/', '', PublicFormInputGuard::normalizePhone((string) $phoneNumber));
        if (strlen($digits) < 9 || preg_match('/^0[^8]/', $digits) === 1) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
