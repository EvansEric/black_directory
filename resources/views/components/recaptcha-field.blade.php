@props(['action'])

@if (app(\App\Services\Recaptcha::class)->enabled())
    <input type="hidden" name="recaptcha_token" value="" data-recaptcha-action="{{ $action }}">
@endif

@error('recaptcha')
    <p class="text-xs text-red-500" role="alert">{{ $message }}</p>
@enderror
