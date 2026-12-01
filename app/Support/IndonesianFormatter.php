<?php

namespace App\Support;

use Carbon\CarbonInterface;

class IndonesianFormatter
{
    private const UNITS = [
        '', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima',
        'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas',
    ];

    private const DAYS = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    private const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const ROMAN_MONTHS = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
        5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
        9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    public static function terbilang(int|float $number): string
    {
        $n = (int) round(abs($number));

        if ($n === 0) {
            return 'Nol';
        }

        return trim(self::convertInteger($n));
    }

    public static function terbilangRupiah(int|float $amount): string
    {
        return self::terbilang($amount) . ' Rupiah';
    }

    public static function hari(CarbonInterface $date): string
    {
        return self::DAYS[$date->dayOfWeek] ?? '';
    }

    public static function bulan(CarbonInterface $date): string
    {
        return self::MONTHS[$date->month] ?? '';
    }

    public static function romanMonth(int $month): string
    {
        return self::ROMAN_MONTHS[$month] ?? (string) $month;
    }

    public static function tanggalPanjang(CarbonInterface $date): string
    {
        return $date->day . ' ' . self::bulan($date) . ' ' . $date->year;
    }

    public static function tanggalPerjanjian(CarbonInterface $date): string
    {
        $hari = self::hari($date);
        $tgl = $date->day;
        $tglTerbilang = self::terbilang($tgl);
        $bulan = self::bulan($date);
        $tahun = $date->year;
        $tahunTerbilang = self::terbilang($tahun);

        return "{$hari} tanggal {$tgl} ({$tglTerbilang}) bulan {$bulan} tahun {$tahun} ({$tahunTerbilang})";
    }

    private static function convertInteger(int $n): string
    {
        if ($n < 12) {
            return self::UNITS[$n];
        }
        if ($n < 20) {
            return self::UNITS[$n - 10] . ' Belas';
        }
        if ($n < 100) {
            return trim(self::UNITS[intdiv($n, 10)] . ' Puluh ' . self::convertInteger($n % 10));
        }
        if ($n < 200) {
            return trim('Seratus ' . self::convertInteger($n - 100));
        }
        if ($n < 1000) {
            return trim(self::UNITS[intdiv($n, 100)] . ' Ratus ' . self::convertInteger($n % 100));
        }
        if ($n < 2000) {
            return trim('Seribu ' . self::convertInteger($n - 1000));
        }
        if ($n < 1_000_000) {
            return trim(self::convertInteger(intdiv($n, 1000)) . ' Ribu ' . self::convertInteger($n % 1000));
        }
        if ($n < 1_000_000_000) {
            return trim(self::convertInteger(intdiv($n, 1_000_000)) . ' Juta ' . self::convertInteger($n % 1_000_000));
        }
        if ($n < 1_000_000_000_000) {
            return trim(self::convertInteger(intdiv($n, 1_000_000_000)) . ' Miliar ' . self::convertInteger($n % 1_000_000_000));
        }

        return trim(self::convertInteger(intdiv($n, 1_000_000_000_000)) . ' Triliun ' . self::convertInteger($n % 1_000_000_000_000));
    }
}
