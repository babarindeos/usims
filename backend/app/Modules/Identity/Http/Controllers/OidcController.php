<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Institutional single sign-on through OpenID Connect (Keycloak or any compliant provider; PRD 12.5).
 * Authorization code flow with PKCE, state and nonce, as a confidential client. The ID token comes
 * straight from the token endpoint over TLS with client authentication, so its claims are checked
 * (issuer, audience, expiry, nonce) without a signature library (OIDC Core 3.1.3.7). Accounts are
 * matched by verified email and never created here; MFA is enforced by the identity provider.
 */
class OidcController extends Controller
{
    public function status(): JsonResponse
    {
        return response()->json(['data' => ['enabled' => $this->configured(), 'label' => config('services.oidc.label')]]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless($this->configured(), 404);
        try {
            $config = $this->discovery();
        } catch (RuntimeException) {
            return $this->fail('provider_unreachable');
        }
        $verifier = Str::random(64);
        $request->session()->put('oidc', ['state' => $state = Str::random(40), 'nonce' => $nonce = Str::random(40), 'verifier' => $verifier]);

        return redirect()->away($config['authorization_endpoint'].'?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('services.oidc.client_id'), 'redirect_uri' => $this->callbackUrl(),
            'scope' => 'openid email profile', 'state' => $state, 'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->configured(), 404);
        $saved = $request->session()->pull('oidc');
        if (! $saved || ! hash_equals($saved['state'], (string) $request->query('state')) || ! $request->query('code')) {
            return $this->fail($request->query('error') ? 'provider_refused' : 'invalid_state');
        }
        try {
            $config = $this->discovery();
            $tokens = Http::asForm()->acceptJson()->timeout(15)->post($config['token_endpoint'], [
                'grant_type' => 'authorization_code', 'code' => $request->query('code'), 'redirect_uri' => $this->callbackUrl(),
                'client_id' => config('services.oidc.client_id'), 'client_secret' => config('services.oidc.client_secret'), 'code_verifier' => $saved['verifier'],
            ]);
            if (! $tokens->successful() || ! $tokens->json('id_token')) {
                throw new RuntimeException('token exchange failed');
            }
            $claims = $this->claims((string) $tokens->json('id_token'), $config['issuer'] ?? config('services.oidc.issuer'), $saved['nonce']);
            if (empty($claims['email']) && ! empty($config['userinfo_endpoint'])) {
                $claims += Http::withToken((string) $tokens->json('access_token'))->acceptJson()->timeout(15)->get($config['userinfo_endpoint'])->json() ?? [];
            }
        } catch (RuntimeException) {
            return $this->fail('sign_in_failed');
        }

        $email = mb_strtolower((string) ($claims['email'] ?? ''));
        $user = $email && ($claims['email_verified'] ?? false) ? User::whereRaw('lower(email) = ?', [$email])->first() : null;
        $failure = match (true) {
            ! $email || ! ($claims['email_verified'] ?? false) => 'email_not_verified',
            ! $user => 'no_account',
            ! $user->isActive() => 'account_'.$user->status,
            default => null,
        };
        DB::table('login_histories')->insert([
            'user_id' => $user?->id, 'email' => mb_substr($email, 0, 255), 'successful' => $failure === null, 'failure_reason' => $failure ? "sso:{$failure}" : 'sso',
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'created_at' => now(),
        ]);
        if ($failure) {
            return $this->fail($failure);
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->away(rtrim(config('app.frontend_url'), '/').'/');
    }

    private function claims(string $idToken, string $issuer, string $nonce): array
    {
        $parts = explode('.', $idToken);
        $claims = count($parts) === 3 ? json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
        $aud = (array) ($claims['aud'] ?? []);
        if (! is_array($claims) || rtrim($claims['iss'] ?? '', '/') !== rtrim($issuer, '/') || ! in_array(config('services.oidc.client_id'), $aud, true)
            || ($claims['exp'] ?? 0) < time() - 60 || ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('id token rejected');
        }

        return $claims;
    }

    private function discovery(): array
    {
        return Cache::remember('oidc:discovery:'.md5((string) config('services.oidc.issuer')), 3600, function () {
            $response = Http::acceptJson()->timeout(10)->get(rtrim(config('services.oidc.issuer'), '/').'/.well-known/openid-configuration');
            if (! $response->successful() || ! $response->json('authorization_endpoint')) {
                throw new RuntimeException('discovery failed');
            }

            return $response->json();
        });
    }

    private function configured(): bool
    {
        return filled(config('services.oidc.issuer')) && filled(config('services.oidc.client_id')) && filled(config('services.oidc.client_secret'));
    }

    private function callbackUrl(): string
    {
        return url('/auth/oidc/callback');
    }

    private function fail(string $reason): RedirectResponse
    {
        return redirect()->away(rtrim(config('app.frontend_url'), '/').'/login?sso_error='.$reason);
    }
}
