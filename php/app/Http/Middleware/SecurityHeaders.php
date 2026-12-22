<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Заголовки безопасности для всех ответов. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($request->is('f/*')) {
            // Публичная форма заявки встраивается на сайт компании через iframe (embed.js)
            $response->headers->set('Content-Security-Policy', 'frame-ancestors *');
        } else {
            // Резюме кандидата и предпросмотр КП/договора показываются во фрейме карточки CRM (свой домен)
            $response->headers->set('X-Frame-Options', $request->is('vacancies/*/resume', 'documents/*') ? 'SAMEORIGIN' : 'DENY');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if (! $response->headers->has('Cache-Control') || str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
