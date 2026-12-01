<?php

use Bale\Samvada\SamvadaServiceProvider;
use Bale\Wara\Models\WaraClient;
use Bale\Wara\Models\WaraRoute;
use Bale\Wara\Models\WaraSession;
use Bale\Wara\WaraServiceProvider;
use Illuminate\Support\Facades\Http;

function samvadaSetup(): Closure
{
    return function () {
        $this->app->register(WaraServiceProvider::class);
        $this->app->register(SamvadaServiceProvider::class);

        config()->set('wara.endpoint', 'http://gateway.test');
        config()->set('wara.api_key', 'user:pass');
        config()->set('wara.webhook_secret', 'rahasia-webhook');
        config()->set('wara.index_key', 'kunci-index-test-wara');
        config()->set('samvada.index_key', 'kunci-index-test-samvada');

        Http::preventStrayRequests();
        Http::fake([
            'gateway.test/group/info*' => Http::response([
                'results' => ['data' => ['GroupName' => ['Name' => 'Forum Bale']]],
            ], 200),
            'gateway.test/send/*' => Http::response(['message_id' => 'msg-1'], 200),
        ]);
    };
}

function samvadaClient(string $name = 'Frasasti (Package)'): WaraClient
{
    return WaraClient::query()->create([
        'type' => WaraClient::TYPE_SERVICE,
        'name' => $name,
        'is_active' => true,
    ]);
}

function samvadaRoute(WaraClient $client, string $purpose = 'samvada', string $deviceId = 'dev-1'): WaraRoute
{
    $route = new WaraRoute;
    $route->forceFill([
        'client_id' => $client->getKey(),
        'purpose' => $purpose,
        'device_id' => $deviceId,
        'outbound_enabled' => true,
        'inbound_webhook_enabled' => true,
    ])->save();

    return $route;
}

function samvadaSession(string $deviceId = 'dev-1'): WaraSession
{
    return WaraSession::query()->create([
        'device_id' => $deviceId,
        'jid' => '628123456789@s.whatsapp.net',
        'display_name' => 'Samvada test device',
        'is_present' => true,
        'is_connected' => true,
        'is_logged_in' => true,
        'last_seen_at' => now(),
    ]);
}
