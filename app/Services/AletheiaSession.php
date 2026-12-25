<?php

namespace App\Services;

use RuntimeException;

class AletheiaSession
{
    public static function enabled(): bool
    {
        return (bool) (env('ALETHEIA_ISSUER') || env('ALETHEIA_CLIENT_ID') || env('ALETHEIA_CLIENT_SECRET'));
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = str_starts_with((string) env('API_ORIGIN'), 'https://');
        session_name($secure ? '__Host-plutus' : 'plutus_session');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', '86400');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $secure,
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new RuntimeException('Session storage unavailable');
        }
    }

    public static function client(): AletheiaClient
    {
        $issuer = (string) env('ALETHEIA_ISSUER');
        $api = (string) env('API_ORIGIN');
        $front = (string) env('FRONTEND_ORIGIN');
        $id = (string) env('ALETHEIA_CLIENT_ID');
        $secret = (string) env('ALETHEIA_CLIENT_SECRET');
        foreach ([$issuer, $api, $front] as $origin) {
            $parts = parse_url($origin);
            if (!$parts || !isset($parts['scheme'], $parts['host']) ||
                isset($parts['user']) || isset($parts['pass']) || isset($parts['path']) ||
                isset($parts['query']) || isset($parts['fragment']) ||
                ($parts['scheme'] !== 'https' && !($parts['scheme'] === 'http' &&
                    in_array($parts['host'], ['localhost', '127.0.0.1'], true)))) {
                throw new RuntimeException('Invalid SSO origin');
            }
        }
        if (!$id || !$secret) {
            throw new RuntimeException('Incomplete SSO configuration');
        }
        $client = new AletheiaClient($issuer, $id, $secret);
        $client->setTimeout(8);
        $client->setIssuer($issuer);
        $client->setIssuerValidator(fn ($value) => $value === $issuer);
        $client->setRedirectURL($api . '/api/auth/callback');
        // Jumbojett adds "openid" automatically. Aletheia rejects duplicate scopes.
        $client->addScope(['email']);
        $client->setCodeChallengeMethod('S256');
        return $client;
    }

    public static function clear(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function user()
    {
        self::start();
        if (empty($_SESSION['plutus_identity']) || ($_SESSION['expires'] ?? 0) <= time()) {
            return null;
        }
        $identity = $_SESSION['plutus_identity'];
        try {
            $client = self::client();
            if (($_SESSION['token_expires'] ?? 0) <= time() + 15) {
                $tokens = $client->refreshToken($identity['refresh']);
                if (empty($tokens->access_token) || empty($tokens->refresh_token)) {
                    self::clear();
                    return null;
                }
                $_SESSION['plutus_identity']['refresh'] = $tokens->refresh_token;
                $_SESSION['plutus_identity']['access'] = $tokens->access_token;
                $_SESSION['token_expires'] = time() + (int) ($tokens->expires_in ?? 0);
                $identity = $_SESSION['plutus_identity'];
            }
            $client->setAccessToken($identity['access']);
            $info = $client->requestUserInfo();
            if (($info->sub ?? '') !== $identity['subject'] || empty($info->email_verified)) {
                self::clear();
                return null;
            }
            $link = \Illuminate\Support\Facades\DB::table('identity_links')
                ->where('issuer', env('ALETHEIA_ISSUER'))->where('subject', $identity['subject'])->first();
            return $link ? \App\Models\User::find($link->user_id) : null;
        } catch (\Throwable $e) {
            // Fail closed if the provider or database cannot validate the session.
            return null;
        }
    }
}
