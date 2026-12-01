<?php

namespace Bale\Samvada\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Semua waktu inbox tampil dalam satu zona (default Asia/Jakarta), apa pun
 * zona penyimpanan aplikasi.
 */
final class Waktu
{
    public static function zone(): string
    {
        return (string) config('samvada.timezone', 'Asia/Jakarta');
    }

    /** Jam pesan, mis. "14:05". */
    public static function time(?DateTimeInterface $value): string
    {
        return self::at($value)?->format('H:i') ?? '';
    }

    /** Kunci pengelompokan tanggal per hari di zona tampilan. */
    public static function key(?DateTimeInterface $value): ?string
    {
        return self::at($value)?->format('Y-m-d');
    }

    /** Pemisah hari: "Hari ini", "Kemarin", atau "Senin, 30 November 2026". */
    public static function day(?DateTimeInterface $value): string
    {
        $at = self::at($value);

        return match (true) {
            $at === null => '',
            $at->isToday() => __('Hari ini'),
            $at->isYesterday() => __('Kemarin'),
            default => $at->locale('id')->translatedFormat('l, j F Y'),
        };
    }

    /** Stempel daftar: "14:05", "Kemarin", "28 Nov", atau "28 Nov 2025". */
    public static function short(?DateTimeInterface $value): string
    {
        $at = self::at($value);

        return match (true) {
            $at === null => '',
            $at->isToday() => $at->format('H:i'),
            $at->isYesterday() => __('Kemarin'),
            $at->isCurrentYear() => $at->locale('id')->translatedFormat('j M'),
            default => $at->locale('id')->translatedFormat('j M Y'),
        };
    }

    /** Stempel lengkap untuk tooltip dan data terkait, mis. "30 Nov 2026, 14:05". */
    public static function stamp(?DateTimeInterface $value): string
    {
        return self::at($value)?->locale('id')->translatedFormat('j M Y, H:i') ?? '';
    }

    private static function at(?DateTimeInterface $value): ?CarbonImmutable
    {
        return $value === null
            ? null
            : CarbonImmutable::instance($value)->setTimezone(self::zone());
    }
}
