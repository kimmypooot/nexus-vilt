<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Lookups
{
    /** @return list<array{value:int,label:string}> */
    public static function options(string $table, string $label = 'name', string $order = 'name'): array
    {
        return DB::table($table)->where('is_active', 1)->orderBy($order)->get(['id', $label])
            ->map(fn ($r) => ['value' => (int) $r->id, 'label' => $r->{$label}])->all();
    }

    /** Active action officers grouped by office, in the kit Select's group shape. */
    public static function officerGroups(): array
    {
        return DB::table('action_officer as ao')->join('field_office as fo', 'fo.id', '=', 'ao.field_office_id')
            ->where('ao.is_active', 1)->orderBy('fo.code')->orderBy('ao.name')
            ->get(['fo.name as office', 'ao.name', 'ao.position_title'])
            ->groupBy('office')
            ->map(fn ($rows, $office) => [
                'label' => $office,
                'options' => $rows->map(fn ($r) => [
                    'value' => $r->name,
                    'label' => $r->position_title ? "{$r->name} — {$r->position_title}" : $r->name,
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * §16.7/§16.3: an officer field accepts an active officer, or the value the record
     * already holds (so retiring an officer never makes their old documents unsaveable).
     */
    public static function officerAccepted(?string $submitted, ?string $stored = null): bool
    {
        $value = trim((string) $submitted);
        if ($value === '' || ($value === trim((string) $stored))) {
            return true;
        }

        return DB::table('action_officer')->where('is_active', 1)->where('name', $value)->exists();
    }
}
