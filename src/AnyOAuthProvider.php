<?php

declare(strict_types=1);

namespace AnyOAuth\Laravel;

use GuzzleHttp\RequestOptions;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User;
use RuntimeException;

/**
 * AnyOAuth driver for Laravel Socialite.
 *
 * AnyOAuth is an OAuth 2.0 broker for Google, GitHub and passwordless email.
 * The driver uses state and PKCE S256, then reads the verified profile from
 * /v1/profile. The application still owns its own session.
 */
class AnyOAuthProvider extends AbstractProvider
{
    /** @var string */
    protected $provider = 'google';

    /** @var string */
    protected $baseUrl = 'https://api.anyoauth.com';

    public function __construct(
        Request $request,
        string $clientId,
        string $clientSecret,
        string $redirectUrl,
        array $guzzle = []
    ) {
        parent::__construct($request, $clientId, $clientSecret, $redirectUrl, $guzzle);
    }

    /**
     * Select the upstream provider: google, github or email.
     */
    public function provider(string $provider): static
    {
        if (! in_array($provider, ['google', 'github', 'email'], true)) {
            throw new InvalidArgumentException('provider must be google, github or email');
        }

        $this->provider = $provider;

        return $this;
    }

    /**
     * Override the AnyOAuth API origin, for local development or tests.
     */
    public function baseUrl(string $baseUrl): static
    {
        $baseUrl = rtrim($baseUrl, '/');
        $parts = parse_url($baseUrl);
        $loopback = is_array($parts) && in_array($parts['host'] ?? null, ['localhost', '127.0.0.1', '[::1]'], true);

        if (! is_array($parts) || (($parts['scheme'] ?? null) !== 'https' && ! (($parts['scheme'] ?? null) === 'http' && $loopback))) {
            throw new InvalidArgumentException('baseUrl must use HTTPS (HTTP is allowed only for loopback)');
        }
        if (($parts['path'] ?? '/') !== '/' || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('baseUrl must be an origin without a path');
        }

        $this->baseUrl = $baseUrl;

        return $this;
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->baseUrl.'/authorize', $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->baseUrl.'/v1/token';
    }

    protected function getCodeFields($state = null): array
    {
        $fields = parent::getCodeFields($state);
        $fields['provider'] = $this->provider;

        return $fields;
    }

    protected function getTokenFields($code): array
    {
        $fields = parent::getTokenFields($code);
        unset($fields['provider']);

        return $fields;
    }

    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->withToken($token)->get($this->baseUrl.'/v1/profile', [
            RequestOptions::HEADERS => ['Accept' => 'application/json'],
        ]);

        $user = json_decode((string) $response->getBody(), true);

        if (! is_array($user) || ! isset($user['subject']) || ! is_string($user['subject'])) {
            throw new RuntimeException('AnyOAuth returned an invalid profile');
        }

        return $user;
    }

    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => $user['subject'] ?? null,
            'nickname' => $user['username'] ?? null,
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
            'avatar' => $user['avatarUrl'] ?? null,
        ]);
    }
}
