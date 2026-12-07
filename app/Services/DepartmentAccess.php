<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class DepartmentAccess
{
    public static function isExcluded(?User $user, string ...$departments): bool
    {
        $name = Str::lower((string) $user?->department?->name);

        foreach ($departments as $department) {
            if ($name !== '' && Str::contains($name, Str::lower($department))) {
                return true;
            }
        }

        return false;
    }

    public static function canViewSalesDocuments(User $user): bool
    {
        return $user->canAccessModule('operations') && ! self::isExcluded($user, 'MIS', 'GIS');
    }
}
