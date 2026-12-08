@if (app(\App\Services\Recaptcha::class)->enabled())
    <script src="https://www.google.com/recaptcha/api.js?render={{ config('services.recaptcha.site_key') }}" async defer></script>
    <script>
        window.noirRecaptchaSiteKey = @js(config('services.recaptcha.site_key'));
    </script>
@endif
