<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class Recaptcha
{
    public function enabled(): bool
    {
        return filled(config('services.recaptcha.site_key')) && filled(config('services.recaptcha.secret_key'));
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
        $allowedHost = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
        $validHostname = $hostname !== '' && ($allowedHost === '' || in_array($hostname, [$allowedHost, 'www.'.$allowedHost], true));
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
