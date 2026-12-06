<?php

namespace App\Http\Middleware;

use App\Support\EmbedPolicy;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class VerifyCsrfToken extends Middleware
{
    /**
     * @var array<int, string>
     */
    protected $except = [];

    /**
     * @param  Request  $request
     * @param  array<string, mixed>  $config
     */
    protected function newCookie($request, $config): Cookie
    {
        if (app(EmbedPolicy::class)->usesThirdPartyCookies($request)) {
            $config = [...$config, 'secure' => true, 'same_site' => 'none', 'partitioned' => true];
        }

        return parent::newCookie($request, $config);
    }
}
