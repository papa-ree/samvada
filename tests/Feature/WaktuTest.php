<?php

use Bale\Samvada\Support\Waktu;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config()->set('samvada.timezone', 'Asia/Jakarta');
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('memformat waktu UTC ke Asia/Jakarta', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

    $utc = CarbonImmutable::parse('2026-11-30 17:30:00', 'UTC');

    expect(Waktu::key($utc))->toBe('2026-12-01')
        ->and(Waktu::time($utc))->toBe('00:30')
        ->and(Waktu::stamp($utc))->toBe('1 Des 2026, 00:30');
});

it('memformat label hari relatif di zona Jakarta', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));

    $today = CarbonImmutable::parse('2026-12-01 02:00:00', 'Asia/Jakarta');
    $yesterday = CarbonImmutable::parse('2026-11-30 23:59:00', 'Asia/Jakarta');
    $older = CarbonImmutable::parse('2026-11-28 09:00:00', 'Asia/Jakarta');

    expect(Waktu::day($today))->toBe(__('Hari ini'))
        ->and(Waktu::day($yesterday))->toBe(__('Kemarin'))
        ->and(Waktu::day($older))->toBe('Sabtu, 28 November 2026');
});

it('memformat stempel pendek untuk daftar percakapan', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));

    $today = CarbonImmutable::parse('2026-12-01 07:05:00', 'Asia/Jakarta');
    $yesterday = CarbonImmutable::parse('2026-11-30 15:00:00', 'Asia/Jakarta');
    $sameYear = CarbonImmutable::parse('2026-11-28 09:00:00', 'Asia/Jakarta');
    $otherYear = CarbonImmutable::parse('2025-11-28 09:00:00', 'Asia/Jakarta');

    expect(Waktu::short($today))->toBe('07:05')
        ->and(Waktu::short($yesterday))->toBe(__('Kemarin'))
        ->and(Waktu::short($sameYear))->toBe('28 Nov')
        ->and(Waktu::short($otherYear))->toBe('28 Nov 2025')
        ->and(Waktu::short(null))->toBe('');
});
