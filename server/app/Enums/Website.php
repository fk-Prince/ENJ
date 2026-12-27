<?php

namespace App\Enums;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The websites that use this API. Without PORTAL_URL there is only the eLMS. */
enum Website: string
{
    case Elms = 'elms';
    case Portal = 'portal';

    /** The website a request comes from. Any address we don't know counts as the eLMS, so nobody is ever sent to a strange website. */
    public static function ofPage(Request $request): self
    {
        $page = (string) ($request->headers->get('Origin') ?? $request->headers->get('Referer'));

        return match (Str::match('#^https?://[^/?\#]+#', $page)) {
            config('elms.frontend_url') => self::Elms,
            config('elms.portal_url') => self::Portal,
            default => self::Elms,
        };
    }

    /** For an address of the API itself that is opened in the browser: each website has the API on its own domain. */
    public static function ofHost(Request $request): self
    {
        return $request->getHost() === parse_url((string) config('elms.portal_url'), PHP_URL_HOST) ? self::Portal : self::Elms;
    }

    public function url(): string
    {
        return config($this === self::Portal ? 'elms.portal_url' : 'elms.frontend_url');
    }
}
