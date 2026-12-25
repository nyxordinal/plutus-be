<?php

use App\Http\Middleware\AletheiaBrowser;
use App\Services\AletheiaClient;
use Illuminate\Http\Request;

class AletheiaTest extends TestCase
{
    public function testMobileChallengeIsStoredAsADigest()
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        $this->app['db']->purge('sqlite');
        \Illuminate\Support\Facades\Schema::create('mobile_sso_challenges', function ($table) {
            $table->string('nonce_hash', 64)->primary();
            $table->timestamp('expires_at');
        });
        $nonce = \App\Services\MobileSso::challenge();
        $this->assertSame(64, strlen($nonce));
        $this->assertNotNull(\Illuminate\Support\Facades\DB::table('mobile_sso_challenges')
            ->where('nonce_hash', hash('sha256', $nonce))->first());
    }

    public function testMobileAccessTokenMustBelongToAndroidClient()
    {
        $key = \phpseclib3\Crypt\RSA::createKey(2048);
        $jwks = json_decode($key->getPublicKey()->toString('JWK'), true);
        $client = new class('https://auth.example.org', 'web', 'secret') extends AletheiaClient {
            public $jwks;
            protected function fetchURL(string $url, string $post_body = null, array $headers = [])
            {
                return json_encode($this->jwks);
            }
        };
        $client->providerConfigParam(['jwks_uri' => 'https://auth.example.org/jwks']);
        $client->jwks = $jwks;
        $encode = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $data = $encode(json_encode(['alg' => 'RS256', 'typ' => 'at+jwt'])).'.'.$encode(json_encode([
            'iss' => 'https://auth.example.org', 'aud' => 'https://auth.example.org/userinfo',
            'client_id' => 'plutus-android', 'sub' => 'test', 'exp' => time() + 300,
        ]));
        $signature = $key->withHash('sha256')->withPadding(\phpseclib3\Crypt\RSA::SIGNATURE_PKCS1)->sign($data);
        $token = $data.'.'.$encode($signature);
        $this->assertSame('test', $client->verifiedMobileAccess($token, 'plutus-android')->sub);
        $this->expectException(\RuntimeException::class);
        $client->verifiedMobileAccess($token, 'other-client');
    }

    public function testVerifiesTrustedRsaKey()
    {
        $key = \phpseclib3\Crypt\RSA::createKey(2048);
        $jwks = json_decode($key->getPublicKey()->toString('JWK'), true);
        $jwk = $jwks['keys'][0];
        $jwk['kid'] = 'test';
        $client = new class('https://auth.example.org', 'client', 'secret') extends AletheiaClient {
            public $jwk;
            protected function fetchURL(string $url, string $post_body = null, array $headers = [])
            {
                return json_encode(['keys' => [$this->jwk]]);
            }
        };
        $client->providerConfigParam(['jwks_uri' => 'https://auth.example.org/jwks']);
        $client->jwk = $jwk;
        $encode = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $data = $encode(json_encode(['alg' => 'RS256', 'kid' => 'test'])).'.'.$encode('{}');
        $signature = $key->withHash('sha256')->withPadding(\phpseclib3\Crypt\RSA::SIGNATURE_PKCS1)->sign($data);
        $this->assertTrue($client->verifyJWTSignature($data.'.'.$encode($signature)));
    }

    public function testRejectsNonRsaTokens()
    {
        $client = new AletheiaClient('https://auth.example.org', 'client', 'secret');
        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256'])), '+/', '-_'), '=');
        $this->assertFalse($client->verifyJWTSignature($header . '.e30.signature'));
    }

    public function testRejectsForeignOriginBeforeProcessingMutation()
    {
        $previous = [];
        foreach (['ALETHEIA_ISSUER' => 'https://auth.example.org', 'FRONTEND_ORIGIN' => 'https://plutus.example.org'] as $key => $value) {
            $previous[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            putenv("$key=$value");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        try {
            $request = Request::create('/public/v1/expense', 'POST');
            $request->headers->set('Origin', 'https://other.example.org');
            $response = (new AletheiaBrowser())->handle($request, function () {
                $this->fail('Foreign request reached the controller');
            });
            $this->assertSame(403, $response->getStatusCode());
        } finally {
            foreach ($previous as $key => [$value, $env, $server]) {
                $value === false ? putenv($key) : putenv("$key=$value");
                if ($env === null) unset($_ENV[$key]); else $_ENV[$key] = $env;
                if ($server === null) unset($_SERVER[$key]); else $_SERVER[$key] = $server;
            }
        }
    }
}
