<?php

declare(strict_types=1);

namespace App\Support;

class CmsApiClients
{
    /**
     * Gabungkan klien utama Web Frontend dengan daftar klien tambahan dari JSON env.
     *
     * @return array<string, string>
     */
    public static function resolve(?string $webConsId, ?string $webSecret, ?string $extraClientsJson = null): array
    {
        $clients = [];

        if (is_string($webConsId) && trim($webConsId) !== '' && is_string($webSecret) && trim($webSecret) !== '') {
            $clients[trim($webConsId)] = $webSecret;
        }

        if (is_string($extraClientsJson) && trim($extraClientsJson) !== '') {
            $decoded = json_decode($extraClientsJson, true);

            if (is_array($decoded)) {
                foreach ($decoded as $consId => $secret) {
                    if (is_string($consId) && trim($consId) !== '' && is_string($secret) && trim($secret) !== '') {
                        $clients[trim($consId)] = $secret;
                    }
                }
            }
        }

        return $clients;
    }
}
