<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DashboardCache
{
    public function store(): Repository
    {
        return Cache::store(config('performance.cache_store'));
    }

    public function keyFor(User $user): string
    {
        $version = $this->store()->get("dashboard:version:{$user->family_id}", '0');
        $locale = app()->getLocale();

        return "dashboard:v2:{$user->family_id}:{$user->id}:{$locale}:{$version}";
    }

    public function invalidate(int $familyId): void
    {
        if ($familyId > 0) {
            $this->store()->forever("dashboard:version:{$familyId}", (string) Str::uuid());
        }
    }
}
