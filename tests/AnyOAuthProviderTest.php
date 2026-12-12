<?php

declare(strict_types=1);

namespace AnyOAuth\Laravel\Tests;

use AnyOAuth\Laravel\AnyOAuthProvider;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class AnyOAuthProviderTest extends TestCase
{
    private const VERIFIER = 'vvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvv';

    private function provider(string $provider = 'github'): AnyOAuthProvider
    {
        $request = Request::create('/auth/callback');
        $session = new Store('test', new ArraySessionHandler(10));
        $session->put('code_verifier', self::VERIFIER);
        $request->setLaravelSession($session);

        return (new AnyOAuthProvider(
            $request,
            'prj_test',
            'test-only-secret',
            'https://app.example/auth/callback'
        ))->provider($provider)->enablePKCE();
    }

    private function call(object $object, string $method, array $arguments = []): mixed
    {
        return (new ReflectionMethod($object, $method))->invokeArgs($object, $arguments);
    }

    public function test_authorization_url_includes_provider_state_and_pkce(): void
    {
        $url = $this->call($this->provider('github'), 'getAuthUrl', ['state-value']);
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://api.anyoauth.com/authorize?', $url);
        self::assertSame('prj_test', $query['client_id']);
        self::assertSame('https://app.example/auth/callback', $query['redirect_uri']);
        self::assertSame('github', $query['provider']);
        self::assertSame('state-value', $query['state']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $query['code_challenge']);
        self::assertSame('code', $query['response_type']);
    }

    public function test_token_fields_include_the_verifier_and_not_the_provider(): void
    {
        $fields = $this->call($this->provider('google'), 'getTokenFields', ['code-value']);

        self::assertSame('authorization_code', $fields['grant_type']);
        self::assertSame('code-value', $fields['code']);
        self::assertSame(self::VERIFIER, $fields['code_verifier']);
        self::assertArrayNotHasKey('provider', $fields);
    }

    public function test_profile_is_mapped_to_a_socialite_user(): void
    {
        $user = $this->call($this->provider(), 'mapUserToObject', [[
            'subject' => 'sub_123',
            'provider' => 'github',
            'providerSubject' => 'gh_123',
            'name' => 'Jane',
            'username' => 'jane',
            'email' => 'jane@example.com',
            'emailVerified' => true,
            'avatarUrl' => 'https://avatars.example/jane.png',
        ]]);

        self::assertSame('sub_123', $user->getId());
        self::assertSame('jane', $user->getNickname());
        self::assertSame('Jane', $user->getName());
        self::assertSame('jane@example.com', $user->getEmail());
        self::assertSame('https://avatars.example/jane.png', $user->getAvatar());
    }

    public function test_rejects_an_unknown_provider(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->provider('saml');
    }

    public function test_rejects_a_non_https_base_url(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->provider()->baseUrl('http://api.example.com');
    }

    public function test_accepts_a_loopback_base_url(): void
    {
        $provider = $this->provider()->baseUrl('http://localhost:8787');

        self::assertSame('http://localhost:8787/v1/token', $this->call($provider, 'getTokenUrl'));
    }
}
