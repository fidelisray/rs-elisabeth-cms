<?php

declare(strict_types=1);

namespace App\Enums;

enum HospitalComplaintUnit: string
{
    case Igd = 'igd';
    case RawatJalan = 'rawat_jalan';
    case RawatInap = 'rawat_inap';
    case Farmasi = 'farmasi';
    case Laboratorium = 'laboratorium';
    case Radiologi = 'radiologi';
    case PendaftaranRm = 'pendaftaran_rm';
    case KasirKlaim = 'kasir_klaim';
    case Keperawatan = 'keperawatan';
    case PelayananMedis = 'pelayanan_medis';
    case Gizi = 'gizi';
    case IpsrsKebersihan = 'ipsrs_kebersihan';
    case KeamananParkir = 'keamanan_parkir';
    case HumasMarketing = 'humas_marketing';
    case Manajemen = 'manajemen';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Igd => __('IGD'),
            self::RawatJalan => __('Rawat Jalan'),
            self::RawatInap => __('Rawat Inap'),
            self::Farmasi => __('Farmasi'),
            self::Laboratorium => __('Laboratorium'),
            self::Radiologi => __('Radiologi'),
            self::PendaftaranRm => __('Pendaftaran & Rekam Medis'),
            self::KasirKlaim => __('Kasir & Klaim Asuransi/BPJS'),
            self::Keperawatan => __('Keperawatan'),
            self::PelayananMedis => __('Pelayanan Medis'),
            self::Gizi => __('Instalasi Gizi'),
            self::IpsrsKebersihan => __('IPSRS & Kebersihan'),
            self::KeamananParkir => __('Keamanan & Parkir'),
            self::HumasMarketing => __('Humas & Pemasaran'),
            self::Manajemen => __('Manajemen & Mutu'),
            self::Lainnya => __('Lainnya'),
        };
    }

    /**
     * Label baku Bahasa Indonesia untuk stabilitas Pivot Table ekspor akreditasi RS.
     */
    public function bakuLabel(): string
    {
        return match ($this) {
            self::Igd => 'IGD',
            self::RawatJalan => 'Rawat Jalan',
            self::RawatInap => 'Rawat Inap',
            self::Farmasi => 'Farmasi',
            self::Laboratorium => 'Laboratorium',
            self::Radiologi => 'Radiologi',
            self::PendaftaranRm => 'Pendaftaran & Rekam Medis',
            self::KasirKlaim => 'Kasir & Klaim Asuransi/BPJS',
            self::Keperawatan => 'Keperawatan',
            self::PelayananMedis => 'Pelayanan Medis',
            self::Gizi => 'Instalasi Gizi',
            self::IpsrsKebersihan => 'IPSRS & Kebersihan',
            self::KeamananParkir => 'Keamanan & Parkir',
            self::HumasMarketing => 'Humas & Pemasaran',
            self::Manajemen => 'Manajemen & Mutu',
            self::Lainnya => 'Lainnya',
        };
    }

    public static function formatDisplay(?string $unit, ?string $other = null, bool $baku = false): ?string
    {
        if (! filled($unit)) {
            return null;
        }

        $case = self::tryFrom($unit);
        $base = $case ? ($baku ? $case->bakuLabel() : $case->label()) : trim($unit);
        $cleanOther = trim((string) ($other ?? ''));

        if ($unit === self::Lainnya->value && $cleanOther !== '') {
            return "{$base}: {$cleanOther}";
        }

        return $base;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
