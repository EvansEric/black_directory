<div x-show="!$store.cookieConsent.media" class="flex min-h-40 flex-col items-center justify-center gap-3 rounded-xl bg-slate-100 p-5 text-center text-sm text-slate-600">
    <p>Allow external media and maps in your cookie settings to see this content.</p>
    <button type="button" @click="$dispatch('open-cookie-preferences')" class="font-bold text-amber-800 underline">Cookie settings</button>
</div>
