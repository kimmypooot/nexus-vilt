<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * {OFFICE}-{TYPE}-{YYYY}-{MM}{NNN}, e.g. FOES-COR-2026-07001. The sequence is per
 * office + type + year + month and is issued atomically at save; preview() only reads.
 */
final class ControlNumber
{
    public static function next(string $officePrefix, ?int $documentTypeId, \DateTimeInterface $date): string
    {
        [$key, $year, $month, $type] = self::key($officePrefix, $documentTypeId, $date);

        // LAST_INSERT_ID(expr) makes the increment and the read one atomic round-trip.
        DB::statement(
            'INSERT INTO control_sequence (prefix, year, last_seq) VALUES (?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(last_seq + 1)',
            [$key, $year]
        );
        $seq = (int) DB::scalar('SELECT LAST_INSERT_ID()');

        return self::format($officePrefix, $type, $year, $month, $seq);
    }

    public static function preview(string $officePrefix, ?int $documentTypeId): string
    {
        [$key, $year, $month, $type] = self::key($officePrefix, $documentTypeId, now());
        $last = (int) DB::table('control_sequence')->where('prefix', $key)->where('year', $year)->value('last_seq');

        return self::format($officePrefix, $type, $year, $month, $last + 1);
    }

    public static function officePrefix(?int $officeId): string
    {
        $code = $officeId ? DB::table('field_office')->where('id', $officeId)->value('code') : null;

        return $code ? strtoupper(trim($code)) : 'FO';
    }

    private static function key(string $prefix, ?int $typeId, \DateTimeInterface $date): array
    {
        $code = $typeId ? DB::table('document_type')->where('id', $typeId)->value('code') : null;
        $type = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code) ?: 'COR');
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        return [sprintf('%s-%s-%04d-%02d', $prefix, $type, $year, $month), $year, $month, $type];
    }

    private static function format(string $prefix, string $type, int $year, int $month, int $seq): string
    {
        return sprintf('%s-%s-%04d-%02d%03d', $prefix, $type, $year, $month, $seq);
    }
}
