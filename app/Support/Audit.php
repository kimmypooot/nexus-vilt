<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Writes the existing `audit_log` table, recording only the fields that changed (ports App\Core\Audit). */
final class Audit
{
    public static function log(string $action, ?string $module = null, ?string $table = null, $recordId = null, ?array $old = null, ?array $new = null): void
    {
        $o = $n = [];
        if ($old !== null || $new !== null) {
            foreach ($new ?? [] as $k => $v) {
                $prev = $old[$k] ?? null;
                if (self::text($prev) !== self::text($v)) {
                    $o[$k] = $prev;
                    $n[$k] = $v;
                }
            }
        }
        $user = Auth::user();
        DB::table('audit_log')->insert([
            'user_id' => $user?->id,
            'user_name' => $user?->full_name,
            'action' => $action,
            'module' => $module,
            'table_name' => $table,
            'record_id' => $recordId === null ? null : (string) $recordId,
            'old_value' => $o ? json_encode($o, JSON_UNESCAPED_UNICODE) : null,
            'new_value' => $n ? json_encode($n, JSON_UNESCAPED_UNICODE) : null,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }

    /** A document opened from another office (or an unassigned one) is on the record (ports ScopeAudit). */
    public static function crossOfficeView(string $module, string $table, $recordId, ?int $recordOffice): void
    {
        $own = (int) (Auth::user()?->field_office_id ?? 0) ?: null;
        $rec = $recordOffice > 0 ? $recordOffice : null;
        if ($own !== null && $rec !== null && $own === $rec) {
            return;
        }
        $names = DB::table('field_office')->pluck('name', 'id');
        self::log('CROSS_OFFICE_VIEW', $module, $table, $recordId, null, [
            'record_office' => $rec !== null ? ($names[$rec] ?? "#$rec") : 'Unassigned',
            'own_office' => $own !== null ? ($names[$own] ?? "#$own") : 'None',
        ]);
    }

    private static function text(mixed $v): string
    {
        return is_array($v) ? ($v === [] ? '' : json_encode($v, JSON_UNESCAPED_UNICODE)) : (string) $v;
    }
}
