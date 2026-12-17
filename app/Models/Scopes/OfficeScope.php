<?php

namespace App\Models\Scopes;

use App\Support\CorrespondenceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * The office restriction on every read of a document. Global, so a query that
 * forgets it cannot leak (the old code enforced this with a required argument).
 * No signed-in user sees nothing; a record outside the scope is simply "not found".
 */
final class OfficeScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $offices = CorrespondenceScope::officeIds(Auth::user());
        $col = $model->qualifyColumn('field_office_id');

        if ($offices === null) {
            return;
        }
        $offices === [] ? $builder->whereRaw('1 = 0') : $builder->whereIn($col, $offices);
    }
}
