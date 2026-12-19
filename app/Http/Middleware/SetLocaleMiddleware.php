<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stateless bilingual (ar/en) locale resolver with RTL/LTR view sharing.
 * Avoids heavy PHP sessions on public routes: resolves from ?lang= -> cookie -> Accept-Language -> default.
 */
final class SetLocaleMiddleware
{
    public const COOKIE_NAME = 'artlink_lang';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('app.supported_locales', ['ar', 'en']);
        $default = (string) config('app.locale', 'ar');

        $queryLang = strtolower((string) $request->query('lang', ''));
        $cookieLang = strtolower((string) $request->cookie(self::COOKIE_NAME, ''));

        if ($queryLang !== '' && in_array($queryLang, $supported, true)) {
            $locale = $queryLang;
        } elseif ($cookieLang !== '' && in_array($cookieLang, $supported, true)) {
            $locale = $cookieLang;
        } else {
            $preferred = strtolower((string) $request->getPreferredLanguage($supported));
            $locale = in_array($preferred, $supported, true) ? $preferred : $default;
        }

        app()->setLocale($locale);
        $dir = $locale === 'ar' ? 'rtl' : 'ltr';

        View::share('locale', $locale);
        View::share('dir', $dir);
        View::share('altLocale', $locale === 'ar' ? 'en' : 'ar');
        View::share('brand', config('artlink.brand'));

        /** @var Response $response */
        $response = $next($request);

        if ($queryLang !== '' && in_array($queryLang, $supported, true)) {
            $response->headers->setCookie(cookie(
                name: self::COOKIE_NAME,
                value: $queryLang,
                minutes: 60 * 24 * 180,
                path: '/',
                secure: $request->isSecure(),
                httpOnly: false,
                sameSite: 'lax',
            ));
        }

        return $response;
    }
}
