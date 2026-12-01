<?php

namespace Tests\Feature\Security;

use App\Models\Family;
use App\Models\User;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CredentialRevocationTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_PASSWORD = 'Old-password-123!';

    private const NEW_PASSWORD = 'New-password-456!';

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database', 'session.secure' => false]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->withCredentials();
        $this->instance(UncompromisedVerifier::class, Mockery::mock(UncompromisedVerifier::class)
            ->shouldReceive('verify')->andReturnTrue()->getMock());
    }

    public function test_legacy_cookie_configuration_uses_server_side_sessions(): void
    {
        $previous = [$_ENV['SESSION_DRIVER'] ?? null, $_SERVER['SESSION_DRIVER'] ?? null, getenv('SESSION_DRIVER')];
        try {
            $_ENV['SESSION_DRIVER'] = $_SERVER['SESSION_DRIVER'] = 'cookie';
            putenv('SESSION_DRIVER=cookie');
            $settings = require config_path('session.php');
            $this->assertSame('database', $settings['driver']);
        } finally {
            if ($previous[0] === null) {
                unset($_ENV['SESSION_DRIVER']);
            } else {
                $_ENV['SESSION_DRIVER'] = $previous[0];
            }
            if ($previous[1] === null) {
                unset($_SERVER['SESSION_DRIVER']);
            } else {
                $_SERVER['SESSION_DRIVER'] = $previous[1];
            }
            putenv($previous[2] === false ? 'SESSION_DRIVER' : 'SESSION_DRIVER='.$previous[2]);
        }
    }

    public function test_copied_session_cookie_is_rejected_after_logout(): void
    {
        $parent = $this->parentUser();
        $cookies = $this->loginCookies($parent);
        $this->resetHttpAuth($cookies);
        $this->getJson('/profile')->assertOk();

        $this->resetHttpAuth($cookies);
        $this->post('/logout')->assertRedirect('/');
        $this->resetHttpAuth($cookies);
        $this->getJson('/profile')->assertUnauthorized();
    }

    public static function passwordUpdatePaths(): array
    {
        return [['PUT', '/password'], ['POST', '/settings/password']];
    }

    #[DataProvider('passwordUpdatePaths')]
    public function test_password_change_revokes_old_sessions_tokens_and_pending_login_links(string $method, string $path): void
    {
        $parent = $this->parentUser();
        $first = $this->loginCookies($parent);
        $second = $this->loginCookies($parent);
        $token = $parent->createToken('previous-device');
        $magicToken = Password::broker()->createToken($parent);
        $rememberToken = $parent->fresh()->remember_token;
        $otherParent = $this->parentUser();
        $otherCookies = $this->loginCookies($otherParent);
        $otherToken = $otherParent->createToken('unrelated-device');

        $this->resetHttpAuth($first);
        $response = $this->call($method, $path, [
            'current_password' => self::OLD_PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $this->prepareCookiesForRequest());
        $response->assertRedirect()->assertSessionHasNoErrors();
        $current = $this->sessionCookies($response);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $parent->fresh()->password));
        $this->assertNotSame($rememberToken, $parent->fresh()->remember_token);
        $this->assertFalse(Password::broker()->tokenExists($parent, $magicToken));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);

        $this->resetHttpAuth($current);
        $this->getJson('/profile')->assertOk();
        foreach ([$first, $second] as $old) {
            $this->resetHttpAuth($old);
            $this->getJson('/profile')->assertUnauthorized();
        }
        $this->resetHttpAuth([]);
        $this->withToken($token->plainTextToken)->getJson('/api/v1/user')->assertUnauthorized();
        $this->resetHttpAuth($otherCookies);
        $this->getJson('/profile')->assertOk();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
    }

    public function test_password_reset_revokes_existing_sessions_and_bearer_tokens(): void
    {
        $parent = $this->parentUser();
        $cookies = $this->loginCookies($parent);
        $token = $parent->createToken('lost-device');
        $resetToken = Password::broker()->createToken($parent);
        $this->resetHttpAuth([]);

        $this->post('/reset-password', [
            'email' => $parent->email,
            'token' => $resetToken,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', ['user_id' => $parent->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->resetHttpAuth($cookies);
        $this->getJson('/profile')->assertUnauthorized();
        $this->resetHttpAuth([]);
        $this->withToken($token->plainTextToken)->getJson('/api/v1/user')->assertUnauthorized();
        $this->resetHttpAuth([]);
        $this->post('/login', ['login' => $parent->email, 'password' => self::NEW_PASSWORD])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_token_expiration_applies_to_previously_issued_tokens(): void
    {
        $parent = $this->parentUser();
        $old = $parent->createToken('old-mobile');
        $old->accessToken->forceFill(['created_at' => now()->subDays(31)])->save();
        $this->assertGreaterThan(0, config('sanctum.expiration'));
        $this->withToken($old->plainTextToken)->getJson('/api/v1/user')->assertUnauthorized();
        $this->resetHttpAuth([]);
        $new = $parent->createToken('new-mobile');
        $this->withToken($new->plainTextToken)->getJson('/api/v1/user')->assertOk()->assertJsonMissingPath('family');
    }

    private function parentUser(): User
    {
        $family = Family::create(['name' => 'Secure session family']);

        return User::factory()->create([
            'family_id' => $family->id, 'role' => 'parent',
            'password' => Hash::make(self::OLD_PASSWORD), 'onboarding_completed_at' => now(),
        ]);
    }

    private function loginCookies(User $user): array
    {
        $this->resetHttpAuth([]);
        $response = $this->post('/login', ['login' => $user->email, 'password' => self::OLD_PASSWORD]);
        $response->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('sessions')->where('user_id', $user->id)->exists());

        return $this->sessionCookies($response);
    }

    private function sessionCookies($response): array
    {
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        return [$cookie->getName() => $cookie->getValue()];
    }

    private function resetHttpAuth(array $cookies): void
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->defaultCookies = [];
        $this->unencryptedCookies = $cookies;
        $this->defaultHeaders = [];
    }
}
