const cookieName = 'noir_cookie_consent';

export function readCookieConsent() {
    const cookie = document.cookie.split('; ').find((value) => value.startsWith(`${cookieName}=`));
    const match = cookie?.slice(cookieName.length + 1).match(/^v1\.([01])\.([01])$/);

    return match ? { analytics: match[1] === '1', media: match[2] === '1' } : null;
}

export default function cookieConsent() {
    let tagManagerLoaded = false;
    const channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('noir-cookie-consent');

    return {
        open: false,
        analytics: false,
        media: false,
        analyticsChoice: false,
        mediaChoice: false,
        error: '',

        init() {
            this.sync();
            channel?.addEventListener('message', () => this.sync(true));
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) {
                    this.sync();
                }
            });
            document.addEventListener('livewire:navigated', () => this.sync());
        },

        sync(closeOnChange = false) {
            const consent = readCookieConsent();
            if (tagManagerLoaded && !consent?.analytics) {
                window.location.reload();
                return;
            }

            this.analytics = consent?.analytics ?? false;
            this.media = consent?.media ?? false;
            if (!consent) {
                this.open = true;
            } else if (closeOnChange) {
                this.open = false;
            }
            if (this.analytics) {
                this.loadTagManager();
            }
        },

        loadTagManager() {
            if (tagManagerLoaded || document.documentElement.dataset.consentTracking !== 'enabled') {
                return;
            }

            tagManagerLoaded = true;
            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
            const script = document.createElement('script');
            script.async = true;
            script.src = 'https://www.googletagmanager.com/gtm.js?id=GTM-NGTSDXPP';
            script.onerror = () => console.error('Google Tag Manager could not be loaded.');
            document.head.append(script);
        },

        openSettings() {
            this.analyticsChoice = this.analytics;
            this.mediaChoice = this.media;
            this.error = '';
            this.open = true;
        },

        acceptAll() {
            this.save(true, true);
        },

        rejectAll() {
            this.save(false, false);
        },

        saveChoices() {
            this.save(this.analyticsChoice, this.mediaChoice);
        },

        save(analytics, media) {
            const value = `v1.${Number(analytics)}.${Number(media)}`;
            try {
                document.cookie = `${cookieName}=${value}; Path=/; Max-Age=15552000; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
                const saved = readCookieConsent();
                if (!saved || saved.analytics !== analytics || saved.media !== media) {
                    throw new Error('Cookie preferences were not saved.');
                }
            } catch (error) {
                console.error('Cookie preferences could not be saved.', error);
                this.error = 'Your preferences could not be saved. Please enable cookies and try again.';
                return;
            }

            channel?.postMessage('changed');
            this.open = false;
            this.error = '';
            this.sync();
        },
    };
}
