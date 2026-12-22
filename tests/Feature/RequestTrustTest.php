<?php

use App\Http\Middleware\TrustConfiguredProxies;
use App\Models\User;
use Illuminate\Http\Request;

function withCloudProxyEnvironment(bool $cloud, Closure $callback): void
{
    $originalServer = $_SERVER['LARAVEL_CLOUD'] ?? null;
    $originalEnv = $_ENV['LARAVEL_CLOUD'] ?? null;
    $_SERVER['LARAVEL_CLOUD'] = $_ENV['LARAVEL_CLOUD'] = $cloud ? '1' : '0';

    try {
        $callback();
    } finally {
        if ($originalServer === null) {
            unset($_SERVER['LARAVEL_CLOUD']);
        } else {
            $_SERVER['LARAVEL_CLOUD'] = $originalServer;
        }

        if ($originalEnv === null) {
            unset($_ENV['LARAVEL_CLOUD']);
        } else {
            $_ENV['LARAVEL_CLOUD'] = $originalEnv;
        }

        Request::setTrustedProxies([], Request::getTrustedHeaderSet());
    }
}

it('ignores forwarded client IPs from untrusted proxies', function () {
    config(['app.trusted_proxies' => ['127.0.0.1']]);
    $request = Request::create('/', 'GET', server: [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.42',
    ]);

    $response = (new TrustConfiguredProxies)->handle(
        $request,
        fn (Request $request) => response($request->ip()),
    );

    expect($response->getContent())->toBe('203.0.113.10');

    Request::setTrustedProxies([], Request::getTrustedHeaderSet());
});

it('generates a secure Livewire update URL on Laravel Cloud without configured proxies', function () {
    withCloudProxyEnvironment(true, function () {
        config(['app.trusted_proxies' => []]);
        $admin = User::factory()->create(['is_admin' => true]);
        $updatePath = app('livewire')->getUpdateUri();

        $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '203.0.113.10',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ])
            ->get('http://localhost/admin/dashboard?section=analytics')
            ->assertOk()
            ->assertSee('data-update-uri="https://localhost'.$updatePath.'"', false);
    });
});

it('honors explicitly configured proxies on Laravel Cloud', function () {
    withCloudProxyEnvironment(true, function () {
        config(['app.trusted_proxies' => ['127.0.0.1']]);
        $request = Request::create('/', 'GET', server: [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.42',
        ]);

        $response = (new TrustConfiguredProxies)->handle(
            $request,
            fn (Request $request) => response($request->getScheme().' '.$request->ip()),
        );

        expect($response->getContent())->toBe('http 203.0.113.10');
    });
});

it('defaults to loopback proxies outside Laravel Cloud', function (string $proxy, string $expectedScheme) {
    withCloudProxyEnvironment(false, function () use ($proxy, $expectedScheme) {
        config(['app.trusted_proxies' => []]);
        $request = Request::create('/', 'GET', server: [
            'REMOTE_ADDR' => $proxy,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $response = (new TrustConfiguredProxies)->handle(
            $request,
            fn (Request $request) => response($request->getScheme()),
        );

        expect($response->getContent())->toBe($expectedScheme);
    });
})->with([
    ['127.0.0.1', 'https'],
    ['::1', 'https'],
    ['203.0.113.10', 'http'],
]);

it('derives trusted host patterns from the configured application URL', function () {
    $host = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));

    expect(config('app.trusted_hosts'))->toContain('^'.preg_quote($host, '/').'$')
        ->and(config('app.trusted_hosts'))->not->toContain('*');
});
