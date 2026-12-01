<?php

namespace App\Notifications\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\URL;

trait HasUnsubscribeLink
{
    protected function unsubscribeUrl(User $user): string
    {
        return URL::signedRoute('unsubscribe', ['user' => $user->id]);
    }
}
