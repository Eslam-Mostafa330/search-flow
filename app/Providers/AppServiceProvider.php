<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use OpenSearch\Client;
use OpenSearch\GuzzleClientFactory;
use Psr\Log\LoggerInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The OpenSearch client is the only binding this app declares by hand: its
     * constructor takes a configured HTTP transport, which the container has no
     * way to build on its own. Everything else is autowired.
     */
    public function register(): void
    {
        $this->app->singleton(Client::class, fn () => $this->openSearchClient());
    }

    private function openSearchClient(): Client
    {
        $config = config('opensearch');

        $options = [
            'base_uri' => $config['host'],
            'timeout' => $config['request_timeout'],
            'verify' => $config['ssl_verify'],
        ];

        if (filled($config['username'])) {
            $options['auth'] = [$config['username'], (string) $config['password']];
        }

        return (new GuzzleClientFactory($config['retries'], $this->app->make(LoggerInterface::class)))
            ->create($options);
    }
}
