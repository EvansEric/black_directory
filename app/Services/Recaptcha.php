<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use LogicException;

class Recaptcha
{
    public function enabled(): bool
    {
        if (! (bool) config('services.recaptcha.enabled')) {
            return false;
        }

        $configured = filled(config('services.recaptcha.site_key'))
            && filled(config('services.recaptcha.secret_key'));

        if (! $configured && app()->isProduction()) {
            throw new LogicException('reCAPTCHA is enabled but its site and secret keys are not configured.');
        }

        return $configured;
    }

    public function verifyOrFail(?string $token, string $action, Request $request): void
    {
        if (! $this->enabled()) {
            return;
        }

        if (blank($token)) {
            throw ValidationException::withMessages([
                'recaptcha' => 'We could not verify this request. Please try again.',
            ]);
        }

        try {
            $response = Http::timeout(10)
                ->asForm()
                ->post(config('services.recaptcha.verify_url'), [
                    'secret' => config('services.recaptcha.secret_key'),
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('reCAPTCHA verification unavailable.', ['exception' => $exception]);

            throw ValidationException::withMessages([
                'recaptcha' => 'Verification is temporarily unavailable. Please try again.',
            ]);
        }

        $hostname = strtolower((string) ($response->json('hostname') ?? ''));
        $allowedHosts = array_values(array_unique(array_filter([
            strtolower($request->getHost()),
            strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)),
        ])));
        $allowedHosts = collect($allowedHosts)
            ->flatMap(fn (string $host): array => [
                $host,
                str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host,
            ])
            ->unique()
            ->all();
        $validHostname = $hostname !== '' && in_array($hostname, $allowedHosts, true);
        $valid = $response->successful()
            && $response->json('success') === true
            && $response->json('action') === $action
            && is_numeric($response->json('score'))
            && (float) $response->json('score') >= (float) config('services.recaptcha.minimum_score')
            && $validHostname;

        if (! $valid) {
            Log::info('reCAPTCHA rejected a request.', [
                'action' => $action,
                'reported_action' => $response->json('action'),
                'score' => $response->json('score'),
                'hostname' => $hostname,
                'error_codes' => $response->json('error-codes'),
            ]);

            throw ValidationException::withMessages([
                'recaptcha' => 'We could not verify this request. Please try again.',
            ]);
        }
    }
}
