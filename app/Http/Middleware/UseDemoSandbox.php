<?php

namespace App\Http\Middleware;

use App\Demo\DemoSandbox;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Connects the visitor to their own copy of the demo database.
 *
 * Reading uses the shared, read-only template: robots and passing visitors
 * create nothing. The copy is made on the first action (login, sign-up…).
 */
class UseDemoSandbox
{
    public function __construct(private readonly DemoSandbox $demo) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Stripe has no cookie: the webhook finds the copy from the payment itself
        if (! $this->demo->enabled() || $request->routeIs('webhook.stripe')) {
            return $next($request);
        }

        // Nobody should be able to publish files on the demo's domain
        abort_if($request->routeIs('livewire.upload-file'), 403, 'L\'envoi de fichiers est désactivé dans la démo.');

        $cookie = $request->cookie(DemoSandbox::COOKIE);
        $id = is_string($cookie) && $this->demo->open($cookie) ? $cookie : null;
        $session = $request->session();

        // A session is only valid with the copy it was opened on: identifiers
        // such as "user 14" designate someone else in another copy.
        $previous = $session->get(DemoSandbox::SESSION_KEY);

        if ($previous !== null && $previous !== $id) {
            $session->invalidate();
            $session->regenerateToken();

            if (! $request->isMethodSafe()) {
                abort_if($request->expectsJson() || $request->hasHeader('X-Livewire'), 419);

                return redirect()->route('spaces.index')
                    ->with('info', 'Votre démo a expiré après une période d\'inactivité. Vous pouvez en commencer une nouvelle.');
            }

            $session->now('info', 'Votre démo a expiré après une période d\'inactivité. Vous pouvez en commencer une nouvelle.');
        }

        if ($id === null) {
            if ($request->isMethodSafe()) {
                $this->demo->useTemplate();
            } else {
                $id = $this->createSandbox($request);
            }
        }

        if ($id !== null) {
            $session->put(DemoSandbox::SESSION_KEY, $id);
        }

        $response = $next($request);

        if ($id !== null) {
            $response->headers->setCookie($this->demo->exists($id)
                ? Cookie::make(DemoSandbox::COOKIE, $id, (int) config('demo.lifetime'))
                : Cookie::forget(DemoSandbox::COOKIE));
        }

        return $response;
    }

    private function createSandbox(Request $request): string
    {
        $key = 'demo-sandbox:'.$request->ip();

        abort_if(
            RateLimiter::tooManyAttempts($key, (int) config('demo.max_per_hour')),
            429,
            'Trop de démos ont été créées depuis votre connexion. Réessayez dans une heure.',
        );

        RateLimiter::hit($key, 3600);

        return $this->demo->create();
    }
}
