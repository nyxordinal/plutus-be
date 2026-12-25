<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AletheiaSession;
use App\Services\MobileSso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MobileSsoController extends Controller
{
    private function enabled()
    {
        return AletheiaSession::enabled() && (bool) env('ALETHEIA_MOBILE_CLIENT_ID');
    }

    public function challenge()
    {
        if (!$this->enabled()) return response()->json(['message' => 'Unavailable'], 404);
        return response()->json(['nonce' => MobileSso::challenge()])->header('Cache-Control', 'no-store');
    }

    public function exchange(Request $request)
    {
        if (!$this->enabled()) return response()->json(['message' => 'Unavailable'], 404);
        try {
            $id = (string) $request->input('id_token');
            $access = (string) $request->input('access_token');
            if (strlen($id) > 16384 || strlen($access) > 16384) throw new \RuntimeException();
            $token = MobileSso::exchange($id, $access);
            return response()->json(['token' => $token])->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Sign in again'], 401);
        }
    }

    public function session(Request $request)
    {
        if (!$this->enabled()) return response()->json(['message' => 'Unavailable'], 404);
        $identity = MobileSso::identity($request);
        if (!$identity) return response()->json(['message' => 'Sign in again'], 401);
        $user = MobileSso::user($request);
        return response()->json(['state' => $user ? 'authenticated' : 'setup',
            'user' => $user ? $user->only(['id', 'name', 'email', 'currency', 'is_admin']) : null
        ])->header('Cache-Control', 'no-store');
    }

    public function setup(Request $request)
    {
        if (!$this->enabled()) return response()->json(['message' => 'Unavailable'], 404);
        $identity = MobileSso::identity($request);
        if (!$identity) return response()->json(['message' => 'Sign in again'], 401);
        $attempt = DB::table('mobile_sso_sessions')->where('token_hash', $identity->token_hash)->increment('attempts');
        $count = DB::table('mobile_sso_sessions')->where('token_hash', $identity->token_hash)->value('attempts');
        if (!$attempt || $count > 5) return response()->json(['message' => 'Sign in again'], 429);
        try {
            DB::transaction(function () use ($request, $identity) {
                if ($request->input('action') === 'link') {
                    $user = User::where('email', trim((string) $request->input('email')))->lockForUpdate()->first();
                    if (!$user || !Hash::check((string) $request->input('password'), $user->password)) throw new \RuntimeException();
                } elseif ($request->input('action') === 'create') {
                    $name = trim((string) $request->input('name'));
                    if (!$name || mb_strlen($name) > 100 || User::where('email', $identity->email)->exists()) throw new \RuntimeException();
                    $user = new User();
                    $user->name = $name;
                    $user->email = $identity->email;
                    $user->password = Hash::make(bin2hex(random_bytes(32)));
                    $user->is_admin = false;
                    $user->save();
                } else throw new \RuntimeException();
                DB::table('identity_links')->insert([
                    'issuer' => $identity->issuer, 'subject' => $identity->subject, 'user_id' => $user->id,
                ]);
            });
            return response()->json(['state' => 'authenticated']);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Could not link account'], 409);
        }
    }

    public function logout(Request $request)
    {
        if ($this->enabled()) MobileSso::revoke($request);
        return response()->json(null, 204);
    }
}
