<?php

declare(strict_types=1);

namespace AnyOAuth\Laravel;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Socialite\Contracts\Factory;

class AnyOAuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $socialite = $this->app->make(Factory::class);

        $socialite->extend('anyoauth', function ($app) {
            $config = $app['config']->get('services.anyoauth', []);

            foreach (['client_id', 'client_secret', 'redirect'] as $key) {
                if (empty($config[$key])) {
                    throw new InvalidArgumentException("services.anyoauth.{$key} is required");
                }
            }

            return (new AnyOAuthProvider(
                $app['request'],
                $config['client_id'],
                $config['client_secret'],
                $config['redirect'],
                $config['guzzle'] ?? []
            ))
                ->provider($config['provider'] ?? 'google')
                ->baseUrl($config['base_url'] ?? 'https://api.anyoauth.com')
                ->scopes($config['scopes'] ?? [])
                ->enablePKCE();
        });
    }
}
