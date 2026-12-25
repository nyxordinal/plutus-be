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
        if (($header->alg ?? null) !== 'RS256') {
            return false;
        }
        return parent::verifyJWTSignature($jwt);
    }
}
