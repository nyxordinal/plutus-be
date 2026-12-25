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
