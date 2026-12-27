<div x-data @open-cookie-preferences.window="$store.cookieConsent.openSettings()">
    <section
        x-cloak
        x-show="$store.cookieConsent.open"
        role="dialog"
        aria-modal="false"
        aria-labelledby="cookie-consent-title"
        aria-describedby="cookie-consent-description"
        class="fixed bottom-4 right-4 z-[100] max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-sm overflow-y-auto rounded-2xl border border-amber-900/10 bg-white p-5 text-slate-800 shadow-2xl sm:bottom-6 sm:right-6"
    >
        <h2 id="cookie-consent-title" class="font-serif text-xl font-bold text-slate-900">Your cookie choices</h2>
        <p id="cookie-consent-description" class="mt-2 text-sm leading-relaxed text-slate-600">
            Essential cookies keep the site secure and working. Choose whether to allow optional analytics and external media.
        </p>

        <div class="mt-4 space-y-3">
            <div class="rounded-xl bg-slate-50 p-3">
                <p class="text-sm font-bold text-slate-900">Essential <span class="font-normal text-slate-500">(always on)</span></p>
                <p class="mt-1 text-xs text-slate-600">Session, security, and your cookie preferences.</p>
            </div>
            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3">
                <input type="checkbox" x-model="$store.cookieConsent.analyticsChoice" class="mt-1 h-4 w-4 accent-amber-600">
                <span>
                    <span class="block text-sm font-bold text-slate-900">Analytics and marketing</span>
                    <span class="mt-1 block text-xs text-slate-600">Business engagement counts and Google Tag Manager, which may load analytics or marketing tags.</span>
                </span>
            </label>
            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3">
                <input type="checkbox" x-model="$store.cookieConsent.mediaChoice" class="mt-1 h-4 w-4 accent-amber-600">
                <span>
                    <span class="block text-sm font-bold text-slate-900">External media and maps</span>
                    <span class="mt-1 block text-xs text-slate-600">Load YouTube videos and maps from external providers.</span>
                </span>
            </label>
        </div>

        <p x-cloak x-show="$store.cookieConsent.error" x-text="$store.cookieConsent.error" role="alert" class="mt-3 text-sm text-red-700"></p>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <button type="button" @click="$store.cookieConsent.rejectAll()" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">Reject optional</button>
            <button type="button" @click="$store.cookieConsent.acceptAll()" class="rounded-xl bg-amber-500 px-3 py-2 text-sm font-bold text-slate-950 hover:bg-amber-400">Accept all</button>
            <button type="button" @click="$store.cookieConsent.saveChoices()" class="col-span-2 rounded-xl border border-amber-600 px-3 py-2 text-sm font-bold text-amber-800 hover:bg-amber-50">Save choices</button>
        </div>
    </section>

    <button
        x-cloak
        x-show="!$store.cookieConsent.open"
        type="button"
        @click="$store.cookieConsent.openSettings()"
        class="fixed bottom-4 right-4 z-[90] rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 shadow-lg hover:bg-slate-50 sm:bottom-6 sm:right-6"
    >Cookie settings</button>
</div>
