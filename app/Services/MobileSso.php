<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\User;
use Carbon\Carbon;

class MobileSso
{
    public static function challenge(): string
    {
        $nonce = bin2hex(random_bytes(32));
        DB::table('mobile_sso_challenges')->where('expires_at', '<', Carbon::now())->delete();
        DB::table('mobile_sso_challenges')->insert([
            'nonce_hash' => hash('sha256', $nonce), 'expires_at' => Carbon::now()->addMinutes(10),
        ]);
        return $nonce;
    }

    public static function exchange(string $idToken, string $accessToken): string
    {
        $client = AletheiaSession::client();
        $claims = $client->verifiedMobileClaims($idToken, (string) env('ALETHEIA_MOBILE_CLIENT_ID'));
        $access = $client->verifiedMobileAccess($accessToken, (string) env('ALETHEIA_MOBILE_CLIENT_ID'));
        if ($access->sub !== $claims->sub) throw new \RuntimeException('Invalid identity');
        $client->setAccessToken($accessToken);
        $info = $client->requestUserInfo();
        if (($info->sub ?? '') !== $claims->sub || empty($info->email_verified) ||
            ($info->email ?? '') !== $claims->email) {
            throw new \RuntimeException('Invalid identity');
        }
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($claims, $token) {
            $deleted = DB::table('mobile_sso_challenges')
                ->where('nonce_hash', hash('sha256', $claims->nonce))
                ->where('expires_at', '>', Carbon::now())->delete();
            if ($deleted !== 1) throw new \RuntimeException('Invalid challenge');
            DB::table('mobile_sso_sessions')->where('expires_at', '<', Carbon::now())->delete();
            DB::table('mobile_sso_sessions')->insert([
                'token_hash' => hash('sha256', $token), 'issuer' => env('ALETHEIA_ISSUER'),
                'subject' => $claims->sub, 'email' => $claims->email, 'expires_at' => Carbon::now()->addDay(),
            ]);
        });
        return $token;
    }

    public static function identity($request)
    {
        $authorization = (string) $request->header('Authorization');
        $access = (string) $request->header('X-Aletheia-Access-Token');
        if (!preg_match('/^Mobile ([a-f0-9]{64})$/D', $authorization, $match) || $access === '') return null;
        $session = DB::table('mobile_sso_sessions')->where('token_hash', hash('sha256', $match[1]))
            ->where('issuer', env('ALETHEIA_ISSUER'))->where('expires_at', '>', Carbon::now())->first();
        if (!$session) return null;
        try {
            $client = AletheiaSession::client();
            $claims = $client->verifiedMobileAccess($access, (string) env('ALETHEIA_MOBILE_CLIENT_ID'));
            if ($claims->sub !== $session->subject) return null;
            $client->setAccessToken($access);
            $info = $client->requestUserInfo();
            if (($info->sub ?? '') !== $session->subject || empty($info->email_verified)) return null;
            return $session;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function user($request)
    {
        $identity = self::identity($request);
        if (!$identity) return null;
        $link = DB::table('identity_links')->where('issuer', $identity->issuer)
            ->where('subject', $identity->subject)->first();
        return $link ? User::find($link->user_id) : null;
    }

    public static function revoke($request): void
    {
        if (preg_match('/^Mobile ([a-f0-9]{64})$/D', (string) $request->header('Authorization'), $match)) {
            DB::table('mobile_sso_sessions')->where('token_hash', hash('sha256', $match[1]))->delete();
        }
    }
}
