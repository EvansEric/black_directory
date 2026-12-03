<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthentication
{
    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly QrCodeGenerator $qrCodes,
    ) {}

    public function isEnabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    /**
     * @return array{secret: string, qr_code: string}
     */
    public function createEnrollment(User $user): array
    {
        $secret = $this->google2fa->generateSecretKey();
        $uri = $this->google2fa->getQRCodeUrl(
            config('app.name', 'Noir Directory'),
            $user->email,
            $secret,
        );
        $qrCode = $this->qrCodes->svgContent($uri);

        if ($qrCode === null) {
            throw new \RuntimeException('Unable to generate the two-factor QR code.');
        }

        return ['secret' => $secret, 'qr_code' => $qrCode];
    }

    /**
     * @return list<string>
     */
    public function enable(User $user, string $secret, string $code): array
    {
        if (! $this->verifyTotp($secret, $code)) {
            return [];
        }

        $codes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => collect($codes)
                ->map(fn (string $code): string => Hash::make($this->normalizeCode($code)))
                ->all(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function disable(User $user, string $code): bool
    {
        if (! $this->verify($user, $code)) {
            return false;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        session()->forget('two_factor');

        return true;
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user, string $code): array
    {
        if (! $this->verify($user, $code)) {
            return [];
        }

        $codes = $this->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => collect($codes)
                ->map(fn (string $recoveryCode): string => Hash::make($this->normalizeCode($recoveryCode)))
                ->all(),
        ])->save();

        return $codes;
    }

    /**
     * Verify a TOTP or consume a one-time recovery code.
     */
    public function verify(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;

        if (is_string($secret) && $this->verifyTotp($secret, $code)) {
            return true;
        }

        $normalized = $this->normalizeCode($code);
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = null;

        foreach ($codes as $position => $recoveryCode) {
            if (Hash::check($normalized, $recoveryCode)) {
                $index = $position;
                break;
            }
        }

        if ($index === null) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    private function verifyTotp(string $secret, string $code): bool
    {
        return preg_match('/^\d{6}$/', trim($code)) === 1
            && $this->google2fa->verifyKey($secret, trim($code));
    }

    /**
     * @return list<string>
     */
    private function generateRecoveryCodes(): array
    {
        return array_values(collect(range(1, 8))
            ->map(fn (): string => Str::upper(Str::random(10)))
            ->all());
    }

    private function normalizeCode(string $code): string
    {
        return Str::upper(str_replace([' ', '-'], '', trim($code)));
    }
}
