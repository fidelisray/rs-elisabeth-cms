<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PublicFormInputGuard;
use PHPUnit\Framework\TestCase;

/**
 * Contoh kasus disalin dari rs-elisabeth-web agar kiriman yang diterima website tidak ditolak CMS.
 */
class PublicFormInputGuardTest extends TestCase
{
    public function test_phone_numbers_patients_can_be_reached_on_are_normalized_and_accepted(): void
    {
        foreach ($this->cases()['phones']['valid'] as $raw => $expected) {
            $normalized = PublicFormInputGuard::normalizePhone((string) $raw);

            $this->assertSame($expected, $normalized, "Normalisasi: {$raw}");
            $this->assertTrue(PublicFormInputGuard::isValidPhone($normalized), "Seharusnya diterima: {$raw}");
            $this->assertSame($normalized, PublicFormInputGuard::normalizePhone($normalized), "Normalisasi ulang: {$raw}");
        }
    }

    public function test_unusable_or_tampered_phone_numbers_are_rejected(): void
    {
        foreach ($this->cases()['phones']['invalid'] as $raw) {
            $this->assertFalse(PublicFormInputGuard::isValidPhone(PublicFormInputGuard::normalizePhone($raw)), "Seharusnya ditolak: {$raw}");
        }
    }

    public function test_ordinary_complaints_are_not_mistaken_for_sql_injection(): void
    {
        foreach ($this->cases()['messages']['safe'] as $message) {
            $this->assertFalse(PublicFormInputGuard::containsSqlInjectionSignature($message), "Seharusnya diterima: {$message}");
        }
    }

    public function test_sql_injection_payloads_are_still_detected(): void
    {
        foreach ($this->cases()['messages']['attacks'] as $payload) {
            $this->assertTrue(PublicFormInputGuard::containsSqlInjectionSignature($payload), "Seharusnya ditolak: {$payload}");
        }
    }

    /**
     * @return array{phones: array{valid: array<string, string>, invalid: list<string>}, messages: array{safe: list<string>, attacks: list<string>}}
     */
    private function cases(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/public-form-guard.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
