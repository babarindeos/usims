<?php

namespace Tests\Feature\Identity;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The identity provider is faked at the HTTP boundary; the controller's checks run for real. */
class OidcTest extends TestCase
{
    private const ISSUER = 'https://sso.example.test/realms/uni';

    private array $idClaims = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.oidc.issuer' => self::ISSUER, 'services.oidc.client_id' => 'usims', 'services.oidc.client_secret' => 'test-secret',
            'services.oidc.label' => 'University account', 'app.frontend_url' => 'https://sis.example.test']);
        Http::fake([
            'sso.example.test/realms/uni/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/protocol/openid-connect/auth',
                'token_endpoint' => self::ISSUER.'/protocol/openid-connect/token', 'userinfo_endpoint' => self::ISSUER.'/protocol/openid-connect/userinfo',
            ]),
            'sso.example.test/realms/uni/protocol/openid-connect/token' => fn () => Http::response(['access_token' => 'at', 'id_token' => $this->jwt($this->idClaims)]),
        ]);
    }

    private function jwt(array $claims): string
    {
        $enc = fn ($v) => rtrim(strtr(base64_encode(json_encode($v)), '+/', '-_'), '=');

        return $enc(['alg' => 'RS256']).'.'.$enc($claims).'.signature';
    }

    /** Starts sign-in and returns the state and nonce kept in the session. */
    private function start(): array
    {
        $location = $this->get('/auth/oidc/redirect')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith(self::ISSUER.'/protocol/openid-connect/auth', $location);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('usims', $q['client_id']);

        return $q;
    }

    private function claims(array $q, array $overrides = []): void
    {
        $this->idClaims = $overrides + ['iss' => self::ISSUER, 'aud' => 'usims', 'exp' => time() + 300, 'nonce' => $q['nonce'], 'email' => 'Ada@Example.test', 'email_verified' => true];
    }

    public function test_status_reports_whether_sso_is_configured(): void
    {
        $this->getJson('/api/v1/auth/oidc')->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.label', 'University account');
        config(['services.oidc.client_secret' => null]);
        $this->getJson('/api/v1/auth/oidc')->assertOk()->assertJsonPath('data.enabled', false);
        $this->get('/auth/oidc/redirect')->assertNotFound();
    }

    public function test_verified_email_signs_in_existing_account_with_pkce(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.test']);
        $q = $this->start();
        $this->claims($q);

        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/');
        $this->assertAuthenticatedAs($user, 'web');
        Http::assertSent(function (Request $r) use ($q) {
            if (! str_ends_with($r->url(), '/token')) {
                return false;
            }
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=');

            return $r['code'] === 'abc' && $r['client_secret'] === 'test-secret' && $challenge === $q['code_challenge'];
        });
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'successful' => true, 'failure_reason' => 'sso']);
    }

    public function test_wrong_state_nonce_or_audience_is_rejected(): void
    {
        User::factory()->create(['email' => 'ada@example.test']);
        $q = $this->start();
        $this->claims($q);
        $this->get('/auth/oidc/callback?code=abc&state=forged')->assertRedirect('https://sis.example.test/login?sso_error=invalid_state');

        $q = $this->start();
        $this->claims($q, ['nonce' => 'replayed']);
        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/login?sso_error=sign_in_failed');

        $q = $this->start();
        $this->claims($q, ['aud' => 'another-client']);
        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/login?sso_error=sign_in_failed');

        $q = $this->start();
        $this->claims($q, ['exp' => time() - 3600]);
        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/login?sso_error=sign_in_failed');
        $this->assertGuest('web');
    }

    public function test_unknown_unverified_or_suspended_accounts_are_refused_and_logged(): void
    {
        $q = $this->start();
        $this->claims($q, ['email' => 'nobody@example.test']);
        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/login?sso_error=no_account');
        $this->assertSame(0, User::where('email', 'nobody@example.test')->count(), 'accounts are never created by sign-on');

        User::factory()->create(['email' => 'ada@example.test']);
        $q = $this->start();
        $this->claims($q, ['email_verified' => false]);
        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/login?sso_error=email_not_verified');

        User::factory()->create(['email' => 'sus@example.test', 'status' => 'suspended']);
        $q = $this->start();
        $this->claims($q, ['email' => 'sus@example.test']);
        $this->get('/auth/oidc/callback?code=abc&state='.$q['state'])->assertRedirect('https://sis.example.test/login?sso_error=account_suspended');

        $this->assertGuest('web');
        $this->assertDatabaseHas('login_histories', ['email' => 'nobody@example.test', 'successful' => false, 'failure_reason' => 'sso:no_account']);
    }
}
