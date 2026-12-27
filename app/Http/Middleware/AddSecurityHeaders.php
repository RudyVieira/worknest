<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->add([
            'Content-Security-Policy' => $this->contentSecurityPolicy($request, $nonce),
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
            'Permissions-Policy' => 'camera=(), geolocation=(), microphone=()',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
        ]);

        if (config('demo.enabled')) {
            $response->headers->set('X-Robots-Tag', 'noindex'); // a fictitious business
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request, string $nonce): string
    {
        // Filament and Livewire rely on inline scripts, unlike the public pages.
        $inline = $request->is('admin', 'admin/*') ? "'unsafe-inline'" : "'nonce-{$nonce}'";

        // Vite development server (public/hot exists only while it runs)
        [$vite, $viteSocket] = Vite::isRunningHot()
            ? ['http://localhost:5173', 'ws://localhost:5173']
            : ['', ''];

        $directives = [
            'default-src' => "'self'",
            // Alpine.js evaluates its expressions, hence 'unsafe-eval'
            'script-src' => "'self' {$inline} 'unsafe-eval' https://js.stripe.com https://*.js.stripe.com {$vite}",
            'style-src' => "'self' 'unsafe-inline' https://fonts.bunny.net {$vite}",
            'font-src' => "'self' data: https://fonts.bunny.net",
            'img-src' => "'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://ui-avatars.com {$vite}",
            'connect-src' => "'self' https://api.stripe.com {$vite} {$viteSocket}",
            'frame-src' => 'https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com',
            'worker-src' => "'self' blob:",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'none'",
        ];

        return collect($directives)
            ->map(fn (string $sources, string $directive) => $directive.' '.trim(preg_replace('/\s+/', ' ', $sources)))
            ->implode('; ');
    }
}
