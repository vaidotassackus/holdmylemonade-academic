<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * Very important for Sanctum CSRF to work!
     */
    protected $except = [
        'XSRF-TOKEN', // ← pridėk ŠITĄ, jei dar nėra
        'hml_meta_consent',
        '_fbp',
        '_fbc',
    ];
}
