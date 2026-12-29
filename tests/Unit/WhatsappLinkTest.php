<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\WhatsappLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WhatsappLinkTest extends TestCase
{
    #[DataProvider('phoneNumbers')]
    public function test_link_is_only_created_for_numbers_that_can_use_whatsapp(?string $phoneNumber, ?string $expected): void
    {
        $this->assertSame($expected, WhatsappLink::to($phoneNumber, 'Halo & salam'));
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function phoneNumbers(): array
    {
        return [
            'seluler Indonesia' => ['081234567890', 'https://wa.me/6281234567890?text=Halo%20%26%20salam'],
            'data lama berawalan +62' => ['+62 812-3456-7890', 'https://wa.me/6281234567890?text=Halo%20%26%20salam'],
            'luar negeri' => ['+6561234567', 'https://wa.me/6561234567?text=Halo%20%26%20salam'],
            'telepon rumah' => ['0248310076', null],
            'telepon rumah data lama berawalan +62' => ['+62 24 8310076', null],
            'terlalu pendek' => ['8310076', null],
            'kosong' => [null, null],
        ];
    }
}
