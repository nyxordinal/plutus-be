<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AletheiaSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AletheiaController extends Controller
{
    private function ready()
    {
        return AletheiaSession::enabled();
    }

    public function start()
    {
        if (!$this->ready()) return response()->json(['message' => 'SSO disabled'], 404);
        try {
            AletheiaSession::start();
            $client = AletheiaSession::client();
            $client->requirePkce();
            $client->authenticate();
        } catch (\Throwable $e) {
            Log::warning('Plutus SSO start failed', ['error_type' => get_class($e)]);
            return redirect(env('FRONTEND_ORIGIN') . '/login?sso=failed');
        }
    }

    public function callback(Request $request)
    {
        if (!$this->ready()) return response()->json(['message' => 'SSO disabled'], 404);
        AletheiaSession::start();
        $stage = 'callback_parameters';
        try {
            $issuer = (string) env('ALETHEIA_ISSUER');
            if ($request->query('error')) {
                $error = $request->query('error');
                $allowed = ['invalid_scope', 'invalid_request', 'access_denied', 'login_required', 'unsupported_response_type'];
                $stage = 'authorization_error_' . (in_array($error, $allowed, true) ? $error : 'other');
                throw new \RuntimeException('Authorization rejected');
            }
            if ($request->query('iss') !== $issuer || !$request->query('state') || !$request->query('code')) {
                throw new \RuntimeException('Invalid callback');
            }
            $client = AletheiaSession::client();
            $stage = 'browser_session';
            $state = $client->expectedState();
            if (!$state || !hash_equals($state, (string) $request->query('state'))) throw new \RuntimeException('Invalid state');
            $nonce = $client->expectedNonce();
            $stage = 'token_exchange_and_verification';
            if (!$nonce || !$client->authenticate()) throw new \RuntimeException('Invalid session');
            $stage = 'identity_claims';
            $claims = $client->getVerifiedClaims();
            $header = $client->getIdTokenHeader();
            if (($header->alg ?? '') !== 'RS256' || ($claims->iss ?? '') !== $issuer ||
                ($claims->nonce ?? '') !== $nonce || !isset($claims->exp) || $claims->exp < time() ||
                empty($claims->sub) || strlen($claims->sub) > 255 || empty($claims->email_verified) ||
                !filter_var($claims->email ?? '', FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Invalid claims');
            }
            $tokens = $client->getTokenResponse();
            if (empty($tokens->access_token) || empty($tokens->refresh_token)) throw new \RuntimeException('Invalid tokens');
            $stage = 'identity_link_lookup';
            $link = DB::table('identity_links')->where('issuer', $issuer)->where('subject', $claims->sub)->first();
            $stage = 'session_creation';
            AletheiaSession::clear();
            $_SESSION['plutus_identity'] = [
                'subject' => $claims->sub, 'email' => $claims->email,
                'access' => $tokens->access_token, 'refresh' => $tokens->refresh_token,
            ];
            $_SESSION['token_expires'] = time() + (int) ($tokens->expires_in ?? 0);
            $_SESSION['expires'] = time() + ($link ? 86400 : 600);
            $_SESSION['linked'] = (bool) $link;
            return redirect(env('FRONTEND_ORIGIN') . '/login?sso=complete');
        } catch (\Throwable $e) {
            // Never log callback URLs, codes, tokens, credentials or exception messages.
            Log::warning('Plutus SSO callback failed', ['stage' => $stage, 'error_type' => get_class($e)]);
            AletheiaSession::clear();
            return redirect(env('FRONTEND_ORIGIN') . '/login?sso=failed');
        }
    }

    public function status(Request $request)
    {
        if (!$this->ready()) return response()->json(['mode' => 'local']);
        AletheiaSession::start();
        $user = AletheiaSession::user();
        $state = $user ? 'authenticated' :
            ((!empty($_SESSION['plutus_identity']) && empty($_SESSION['linked']) &&
                ($_SESSION['expires'] ?? 0) > time()) ? 'setup' : 'anonymous');
        return response()->json([
            'mode' => 'sso', 'state' => $state,
            'user' => $user ? $user->only(['id', 'name', 'email', 'currency', 'is_admin']) : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function setup(Request $request)
    {
        if (!$this->ready()) return response()->json(['message' => 'SSO disabled'], 404);
        AletheiaSession::start();
        $identity = $_SESSION['plutus_identity'] ?? null;
        if (!$identity || !empty($_SESSION['linked']) || ($_SESSION['expires'] ?? 0) <= time()) {
            return response()->json(['message' => 'Sign in again'], 401);
        }
        // Revalidate the central session and grant before linking.
        try {
            $client = AletheiaSession::client();
            $client->setAccessToken($identity['access']);
            $info = $client->requestUserInfo();
            if (($info->sub ?? '') !== $identity['subject'] || empty($info->email_verified)) throw new \RuntimeException();
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Sign in again'], 401);
        }
        $_SESSION['attempts'] = ($_SESSION['attempts'] ?? 0) + 1;
        if ($_SESSION['attempts'] > 5) {
            AletheiaSession::clear();
            return response()->json(['message' => 'Sign in again'], 429);
        }
        try {
            $id = DB::transaction(function () use ($request, $identity) {
                if ($request->input('action') === 'link') {
                    $user = User::where('email', trim((string) $request->input('email')))->lockForUpdate()->first();
                    if (!$user || !Hash::check((string) $request->input('password'), $user->password)) {
                        throw new \RuntimeException('Invalid account');
                    }
                } elseif ($request->input('action') === 'create') {
                    $name = trim((string) $request->input('name'));
                    if ($name === '' || mb_strlen($name) > 100 || User::where('email', $identity['email'])->exists()) {
                        throw new \RuntimeException('Invalid profile');
                    }
                    $user = new User();
                    $user->name = $name;
                    $user->email = $identity['email'];
                    $user->password = Hash::make(bin2hex(random_bytes(32)));
                    $user->is_admin = false;
                    $user->save();
                } else {
                    throw new \RuntimeException('Invalid action');
                }
                DB::table('identity_links')->insert([
                    'issuer' => env('ALETHEIA_ISSUER'), 'subject' => $identity['subject'], 'user_id' => $user->id,
                ]);
                return $user->id;
            });
            session_regenerate_id(true);
            $_SESSION['linked'] = true;
            $_SESSION['expires'] = time() + 86400;
            unset($_SESSION['attempts']);
            return response()->json(['id' => $id]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Could not connect this account'], 409);
        }
    }

    public function logout()
    {
        if (!$this->ready()) return response()->json(['message' => 'SSO disabled'], 404);
        AletheiaSession::start();
        AletheiaSession::clear();
        return response()->json(null, 204);
    }
}
