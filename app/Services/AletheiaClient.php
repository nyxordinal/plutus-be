<?php

namespace App\Services;

use Jumbojett\OpenIDConnectClient;

class AletheiaClient extends OpenIDConnectClient
{
    public function expectedState()
    {
        return $this->getState();
    }

    public function requirePkce()
    {
        if (!in_array('S256', $this->getProviderConfigValue('code_challenge_methods_supported', []), true)) {
            throw new \RuntimeException('S256 is required');
        }
    }

    public function expectedNonce()
    {
        return $this->getNonce();
    }

    public function verifyJWTSignature(string $jwt): bool
    {
        $header = $this->decodeJWT($jwt);
        if (($header->alg ?? null) !== 'RS256' || isset($header->jwk)) {
            return false;
        }
        return parent::verifyJWTSignature($jwt);
    }

    public function verifiedMobileClaims(string $token, string $clientId)
    {
        if ($clientId === '' || !$this->verifyJWTSignature($token)) {
            throw new \RuntimeException('Invalid token');
        }
        $claims = $this->decodeJWT($token, 1);
        $audiences = (array) ($claims->aud ?? []);
        if (($claims->iss ?? '') !== $this->getIssuer() || !in_array($clientId, $audiences, true) ||
            (count($audiences) > 1 && ($claims->azp ?? '') !== $clientId) ||
            !isset($claims->exp, $claims->iat) || $claims->exp <= time() ||
            $claims->iat > time() + 60 || empty($claims->sub) || strlen($claims->sub) > 255 ||
            empty($claims->email_verified) || !filter_var($claims->email ?? '', FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^[a-f0-9]{64}$/D', (string) ($claims->nonce ?? ''))) {
            throw new \RuntimeException('Invalid claims');
        }
        return $claims;
    }

    public function verifiedMobileAccess(string $token, string $clientId)
    {
        $header = $this->decodeJWT($token);
        if ($clientId === '' || ($header->typ ?? '') !== 'at+jwt' || !$this->verifyJWTSignature($token)) {
            throw new \RuntimeException('Invalid access token');
        }
        $claims = $this->decodeJWT($token, 1);
        if (($claims->iss ?? '') !== $this->getIssuer() || ($claims->client_id ?? '') !== $clientId ||
            ($claims->aud ?? '') !== $this->getIssuer() . '/userinfo' ||
            !isset($claims->exp) || $claims->exp <= time() || empty($claims->sub)) {
            throw new \RuntimeException('Invalid access claims');
        }
        return $claims;
    }

    protected function fetchURL(string $url, string $post_body = null, array $headers = [])
    {
        if ($post_body !== null) {
            parse_str($post_body, $params);
            if (($params['grant_type'] ?? null) === 'refresh_token') {
                // Aletheia refreshes the original scope and rejects a scope parameter.
                unset($params['scope']);
                $post_body = http_build_query($params);
            }
        }
        return parent::fetchURL($url, $post_body, $headers);
    }
}
