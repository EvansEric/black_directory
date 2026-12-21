<?php

use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Http\Request;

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

it('derives trusted host patterns from the configured application URL', function () {
    $host = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));

    expect(config('app.trusted_hosts'))->toContain('^'.preg_quote($host, '/').'$')
        ->and(config('app.trusted_hosts'))->not->toContain('*');
});
