<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Which field offices' documents a user may see (ports App\Services\CorrespondenceScope
 * + FieldOfficeScope). null = every office, [] = none, [id] = their own office.
 */
final class CorrespondenceScope
{
    public const ALL_OFFICES = 'correspondence.all_offices';

    public static function officeIds(?User $user): ?array
    {
        if (! $user) {
            return [];
        }
        if ($user->hasPermission(self::ALL_OFFICES)) {
            return null;
        }
        $own = (int) $user->field_office_id;

        return $own > 0 ? [$own] : [];
    }

    /** @return array<int,string> offices the user may choose between in the filter */
    public static function selectableOffices(?User $user): array
    {
        $offices = self::officeIds($user);
        if ($offices === []) {
            return [];
        }
        $q = DB::table('field_office')->orderBy('id');
        if ($offices !== null) {
            $q->whereIn('id', $offices);
        }

        return $q->pluck('name', 'id')->all();
    }

    /** A chosen office from the request, kept only for all-offices holders and only if real. */
    public static function chosenOffice(?User $user, mixed $raw): ?int
    {
        $id = (int) $raw;
        if (self::officeIds($user) !== null || $id <= 0) {
            return null;
        }

        return isset(self::selectableOffices($user)[$id]) ? $id : null;
    }

    /** A new document is filed under its author's own office (also the number's prefix). */
    public static function officeForNewDocument(?User $user): ?int
    {
        $id = (int) ($user?->field_office_id ?? 0);

        return $id > 0 ? $id : null;
    }
}
