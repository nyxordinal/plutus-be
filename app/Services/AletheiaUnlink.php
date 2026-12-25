<?php

namespace App\Services;

class AletheiaUnlink
{
    public static function revoke(string $refresh): bool
    {
        $ch = curl_init(rtrim(env('ALETHEIA_ISSUER'), '/') . '/client-unlink');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['token' => $refresh]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_USERPWD => urlencode(env('ALETHEIA_CLIENT_ID')) . ':' . urlencode(env('ALETHEIA_CLIENT_SECRET')),
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $result = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $result !== false && $status === 200;
    }
}
