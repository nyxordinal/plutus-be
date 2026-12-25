<?php

namespace App\Http\Middleware;

use App\Services\AletheiaSession;
use Closure;

class AletheiaBrowser
{
    public function handle($request, Closure $next)
    {
        if (!AletheiaSession::enabled() || !$request->is('public/*', 'api/auth/*')) {
            return $next($request);
        }
        if ($request->is('public/*') && str_starts_with((string) $request->header('Authorization'), 'Mobile ')) {
            $user = \App\Services\MobileSso::user($request);
            if (!$user) return response()->json(['message' => 'Sign in again'], 401);
            auth('user')->setUser($user);
            $request->attributes->set('aletheia_user', $user);
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');
            return $response;
        }
        $request->headers->remove('Authorization');
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD') && !$request->isMethod('OPTIONS') &&
            $request->header('Origin') !== env('FRONTEND_ORIGIN') &&
            !($request->is('api/auth/unlink') && $request->header('Origin') === env('API_ORIGIN'))) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if ($request->is('public/*') && $request->is('public/v1/auth/*', 'public/v2/auth/*', 'public/v1/password/*')) {
            return response()->json(['message' => 'Use Aletheia sign-in'], 404);
        }
        if ($request->is('public/*')) {
            $cookie = str_starts_with((string) env('API_ORIGIN'), 'https://') ? '__Host-plutus' : 'plutus_session';
            if ($request->cookies->has($cookie)) {
                $user = AletheiaSession::user();
                if ($user) {
                    auth('user')->setUser($user);
                    $request->attributes->set('aletheia_user', $user);
                }
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            }
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
