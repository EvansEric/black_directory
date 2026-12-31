import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { MarkerClusterGroup } from 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import nearMe from './near-me.js';
import businessShare from './business-share.js';
import businessHours from './business-hours.js';
import cookieConsent, { readCookieConsent } from './cookie-consent.js';

class ToastrManager {
    constructor() {
        this.region = document.createElement('div');
        this.region.className = 'toastr-region';
        this.region.setAttribute('aria-live', 'polite');
        this.region.setAttribute('aria-atomic', 'false');
        document.body.append(this.region);
    }

    show(message, type = 'success', duration = 5000) {
        if (!this.region.isConnected) {
            document.body.append(this.region);
        }

        const toast = this.createToast(message, type);
        const closeButton = this.createButton('Dismiss', 'toastr-close', () => this.dismiss(toast));
        closeButton.setAttribute('aria-label', 'Dismiss notification');

        toast.append(closeButton);
        this.region.append(toast);
        requestAnimationFrame(() => toast.classList.add('is-visible'));

        window.setTimeout(() => this.dismiss(toast), duration);
    }

    confirm(message, { type = 'warning', confirmLabel = 'Confirm', title = 'Please confirm' } = {}) {
        return new Promise((resolve) => {
            const confirmationRegion = document.createElement('div');
            confirmationRegion.className = 'toastr-confirmation-region';
            confirmationRegion.setAttribute('aria-live', 'assertive');
            document.body.append(confirmationRegion);

            const toast = this.createToast(message, type, title);
            const previousFocus = document.activeElement;
            toast.setAttribute('role', 'alertdialog');
            toast.setAttribute('aria-modal', 'true');
            const actions = document.createElement('div');
            actions.className = 'toastr-actions';

            const finish = (confirmed) => {
                document.removeEventListener('keydown', handleKeydown);
                this.dismiss(toast, (result) => {
                    confirmationRegion.remove();
                    resolve(result);
                }, confirmed);
                previousFocus instanceof HTMLElement && previousFocus.focus();
            };

            const handleKeydown = (event) => {
                if (event.key === 'Escape') {
                    finish(false);
                }
            };

            const cancelButton = this.createButton('Cancel', 'toastr-button toastr-button--secondary', () => finish(false));
            const confirmButton = this.createButton(confirmLabel, `toastr-button toastr-button--${type}`, () => finish(true));

            actions.append(cancelButton, confirmButton);
            toast.append(actions);
            confirmationRegion.append(toast);
            document.addEventListener('keydown', handleKeydown);
            requestAnimationFrame(() => {
                toast.classList.add('is-visible');
                cancelButton.focus();
            });
        });
    }

    createToast(message, type, title = null) {
        const toast = document.createElement('div');
        toast.className = `toastr toastr--${type}`;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

        const icon = document.createElement('i');
        icon.className = this.iconFor(type);
        icon.setAttribute('aria-hidden', 'true');

        const content = document.createElement('div');
        content.className = 'toastr-content';

        if (title) {
            const heading = document.createElement('p');
            heading.className = 'toastr-title';
            heading.textContent = title;
            content.append(heading);
        }

        const body = document.createElement('p');
        body.className = 'toastr-message';
        body.textContent = message;
        content.append(body);
        toast.append(icon, content);

        return toast;
    }

    createButton(label, className, handler) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.textContent = label;
        button.addEventListener('click', handler);

        return button;
    }

    dismiss(toast, resolve = null, value = undefined) {
        if (!toast.isConnected || toast.dataset.dismissing === 'true') {
            return;
        }

        toast.dataset.dismissing = 'true';
        toast.classList.remove('is-visible');
        window.setTimeout(() => {
            toast.remove();
            resolve?.(value);
        }, 180);
    }

    iconFor(type) {
        return {
            danger: 'fa-solid fa-triangle-exclamation toastr-icon',
            error: 'fa-solid fa-circle-exclamation toastr-icon',
            warning: 'fa-solid fa-circle-question toastr-icon',
            success: 'fa-solid fa-circle-check toastr-icon',
            info: 'fa-solid fa-circle-info toastr-icon',
        }[type] ?? 'fa-solid fa-circle-info toastr-icon';
    }
}

const toastr = new ToastrManager();
const confirmedTriggers = new WeakSet();
const customPageChannel = typeof BroadcastChannel === 'undefined'
    ? null
    : new BroadcastChannel('noir-custom-page-updates');

window.toastr = toastr;

const trackBusinessClick = (event) => {
    if (!readCookieConsent()?.analytics || (event.type === 'auxclick' && event.button !== 1) || event.defaultPrevented) {
        return;
    }

    const link = event.target instanceof Element ? event.target.closest('a') : null;
    const business = link?.closest('[data-business-analytics]');
    if (!link || !business) {
        return;
    }

    const website = business.dataset.businessWebsite;
    const metric = link.protocol === 'tel:'
        ? 'call_clicks'
        : website && link.href === new URL(website, document.baseURI).href
            ? 'website_clicks'
            : null;
    if (!metric) {
        return;
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) {
        console.error('Business engagement could not be recorded: CSRF token is unavailable.');
        return;
    }

    fetch(business.dataset.businessAnalytics, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
        },
        body: JSON.stringify({ metric }),
    }).then((response) => {
        if (!response.ok) {
            console.error(`Business engagement could not be recorded (${response.status}).`);
        }
    }).catch((error) => console.error('Business engagement could not be recorded.', error));
};

document.addEventListener('click', trackBusinessClick, true);
document.addEventListener('auxclick', trackBusinessClick, true);

const recaptchaToken = (action) => new Promise((resolve, reject) => {
    const waitForRecaptcha = (attempt = 0) => {
        if (window.grecaptcha?.execute && window.noirRecaptchaSiteKey) {
            window.grecaptcha.ready(() => {
                window.grecaptcha.execute(window.noirRecaptchaSiteKey, { action })
                    .then(resolve)
                    .catch(reject);
            });
            return;
        }

        if (attempt >= 50) {
            reject(new Error('Verification could not be loaded.'));
            return;
        }

        window.setTimeout(() => waitForRecaptcha(attempt + 1), 100);
    };

    waitForRecaptcha();
});

window.noirRecaptcha = { token: recaptchaToken };

document.addEventListener('submit', async (event) => {
    const form = event.target;
    const action = form instanceof HTMLFormElement ? form.dataset.recaptchaAction : null;

    if (! action || form.dataset.recaptchaVerified === 'true' || ! window.noirRecaptchaSiteKey) {
        return;
    }

    event.preventDefault();

    try {
        const token = await recaptchaToken(action);
        const field = form.querySelector('input[name="recaptcha_token"]');
        if (field instanceof HTMLInputElement) {
            field.value = token;
        }
        form.dataset.recaptchaVerified = 'true';
        form.requestSubmit();
    } catch (error) {
        toastr.show(error.message || 'Verification could not be completed.', 'error');
    }
}, true);

document.addEventListener('custom-page-sections-updated', (event) => {
    customPageChannel?.postMessage({ slug: event.detail?.slug });
});

customPageChannel?.addEventListener('message', (event) => {
    const customPage = document.querySelector('[data-custom-business-page]');

    if (customPage && event.data?.slug === customPage.dataset.customPageSlug) {
        window.location.reload();
    }
});

document.addEventListener('click', async (event) => {
    const trigger = event.target instanceof Element
        ? event.target.closest('[data-toastr-confirm]')
        : null;

    if (!trigger || confirmedTriggers.has(trigger)) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    const confirmed = await toastr.confirm(trigger.dataset.toastrConfirm, {
        type: trigger.dataset.toastrType ?? 'warning',
        confirmLabel: trigger.dataset.toastrConfirmLabel ?? 'Confirm',
        title: trigger.dataset.toastrTitle ?? 'Please confirm',
    });

    if (!confirmed || !trigger.isConnected) {
        return;
    }

    confirmedTriggers.add(trigger);
    trigger.click();
    queueMicrotask(() => confirmedTriggers.delete(trigger));
}, true);

document.addEventListener('alpine:init', () => {
    Alpine.store('cookieConsent', cookieConsent());
    Alpine.data('businessShare', businessShare);
    Alpine.data('businessHours', businessHours);

    Alpine.data('recaptchaForm', () => ({
        recaptchaBusy: false,

        async submit(method, action) {
            if (this.recaptchaBusy) {
                return;
            }

            this.recaptchaBusy = true;

            try {
                let token = '';
                if (window.noirRecaptchaSiteKey) {
                    try {
                        token = await recaptchaToken(action);
                    } catch (error) {
                        console.error('reCAPTCHA verification failed.', error);
                        toastr.show('Verification could not be completed. Please try again.', 'error');
                        return;
                    }
                }

                try {
                    await this.$wire.call(method, token);
                } catch (error) {
                    console.error('Form submission failed.', error);
                    toastr.show('The request could not be completed. Please try again.', 'error');
                }
            } finally {
                this.recaptchaBusy = false;
            }
        },
    }));

    Alpine.store('theme', {
        dark: localStorage.getItem('noir_theme') === 'dark',

        toggle() {
            this.dark = !this.dark;
            localStorage.setItem('noir_theme', this.dark ? 'dark' : 'light');
        },
    });

    Alpine.data('directoryMap', () => ({
        init() {
            this.$el._directoryMap = L.map(this.$refs.map, { scrollWheelZoom: false });
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            }).addTo(this.$el._directoryMap);
            this.$el._directoryMapMarkers = new MarkerClusterGroup().addTo(this.$el._directoryMap);
            this.$el._directoryMapObserver = new MutationObserver(() => this.updateMarkers());
            this.$el._directoryMapObserver.observe(this.$el, {
                attributes: true,
                attributeFilter: ['data-map-markers'],
            });
            this.updateMarkers(true);
            this.$el._directoryMap.on('moveend', () => this.scheduleMapSearch());
            this.scheduleMapSearch();
        },

        destroy() {
            clearTimeout(this.$el._directoryMapTimer);
            this.$el._directoryMapObserver?.disconnect();
            this.$el._directoryMap?.remove();
        },

        scheduleMapSearch() {
            clearTimeout(this.$el._directoryMapTimer);
            this.$el._directoryMapTimer = setTimeout(async () => {
                const bounds = this.$el._directoryMap.getBounds();
                const normalize = longitude => ((longitude + 180) % 360 + 360) % 360 - 180;
                const fullWorld = bounds.getEast() - bounds.getWest() >= 360;
                try {
                    await this.$wire.call('setMapBounds',
                        Math.max(-90, bounds.getSouth()),
                        fullWorld ? -180 : normalize(bounds.getWest()),
                        Math.min(90, bounds.getNorth()),
                        fullWorld ? 180 : normalize(bounds.getEast()));
                } catch (error) {
                    console.error('Map search failed.', error);
                    toastr.show('Map results could not be updated. Please try moving the map again.', 'error');
                }
            }, 300);
        },

        updateMarkers(initial = false) {
            const markers = JSON.parse(this.$el.dataset.mapMarkers || '[]');
            const map = this.$el._directoryMap;
            const markerLayer = this.$el._directoryMapMarkers;
            markerLayer.clearLayers();

            markers.forEach((business) => {
                const latitude = Number(business.latitude);
                const longitude = Number(business.longitude);
                if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
                    || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
                    return;
                }

                const hue = [...business.category].reduce((hash, character) => (hash * 31 + character.charCodeAt(0)) % 360, 0);
                L.marker([latitude, longitude], {
                    icon: L.divIcon({
                        className: '',
                        html: `<span style="display:block;width:18px;height:18px;border:2px solid white;border-radius:50%;background:hsl(${hue} 70% 40%);box-shadow:0 1px 5px #0008"></span>`,
                        iconSize: [18, 18],
                        iconAnchor: [9, 9],
                    }),
                })
                    .bindPopup(this.popupFor(business))
                    .addTo(markerLayer);
            });

            if (!initial) {
                return;
            }

            const bounds = markerLayer.getBounds();
            if (!bounds.isValid()) {
                map.setView([39.8, -98.5], 4);
                return;
            }

            if (markerLayer.getLayers().length === 1) {
                map.setView(bounds.getCenter(), 13);
                return;
            }

            map.fitBounds(bounds, { padding: [32, 32], maxZoom: 13 });
        },

        popupFor(business) {
            const content = document.createElement('div');
            const name = document.createElement('p');
            name.className = 'font-semibold text-slate-900';
            name.textContent = business.name;
            content.append(name);

            const details = document.createElement('p');
            details.className = 'mt-1 text-xs text-slate-600';
            details.textContent = [business.category, business.location, business.distance]
                .filter(Boolean)
                .join(' · ');
            content.append(details);

            if (business.profileUrl) {
                const link = document.createElement('a');
                link.className = 'mt-2 inline-block text-xs font-semibold text-amber-700 hover:underline';
                link.href = business.profileUrl;
                link.setAttribute('wire:navigate', '');
                link.textContent = 'View business profile';
                content.append(link);
            }

            return content;
        },
    }));


    Alpine.data('nearMe', nearMe);

    Alpine.data('addressAutocomplete', () => ({
        suggestions: [],
        open: false,
        loading: false,
        error: '',
        activeIndex: -1,
        sessionToken: crypto.randomUUID(),
        timer: null,
        requestId: 0,

        search(value) {
            this.$wire.clearAddressCoordinates();
            clearTimeout(this.timer);
            const input = value.trim();

            if (input.length < 2) {
                this.suggestions = [];
                this.open = false;
                return;
            }

            this.timer = setTimeout(() => this.loadSuggestions(input), 300);
        },

        async loadSuggestions(input) {
            const requestId = ++this.requestId;
            this.loading = true;
            this.error = '';
            this.open = true;
            this.activeIndex = -1;

            try {
                const query = new URLSearchParams({
                    input,
                    session_token: this.sessionToken,
                });
                const response = await fetch(`${this.$root.dataset.autocompleteUrl}?${query}`, {
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json();

                if (!response.ok) {
                    throw new Error(payload.message || 'Address autocomplete is unavailable.');
                }

                if (requestId === this.requestId) {
                    this.suggestions = payload.suggestions ?? [];
                }
            } catch (error) {
                if (requestId === this.requestId) {
                    this.suggestions = [];
                    this.error = error.message;
                }
            } finally {
                if (requestId === this.requestId) {
                    this.loading = false;
                }
            }
        },

        async select(suggestion) {
            this.loading = true;
            this.error = '';
            const sessionToken = this.sessionToken;

            try {
                const url = this.$root.dataset.detailsUrl.replace('__PLACE__', encodeURIComponent(suggestion.place_id));
                const response = await fetch(`${url}?${new URLSearchParams({ session_token: sessionToken })}`, {
                    headers: { Accept: 'application/json' },
                });
                const place = await response.json();

                if (!response.ok) {
                    throw new Error(place.message || 'We could not load that address.');
                }

                this.$wire.setAddressFromAutocomplete(
                    place.address,
                    place.city,
                    place.state,
                    place.zip,
                    place.latitude,
                    place.longitude,
                );
                this.$refs.address.value = place.address;
                this.sessionToken = crypto.randomUUID();
                this.close();
            } catch (error) {
                this.open = true;
                this.error = error.message;
            } finally {
                this.loading = false;
            }
        },

        move(offset) {
            if (!this.open || this.suggestions.length === 0) {
                return;
            }

            this.activeIndex = (this.activeIndex + offset + this.suggestions.length) % this.suggestions.length;
        },

        chooseActive() {
            if (this.activeIndex >= 0) {
                this.select(this.suggestions[this.activeIndex]);
            }
        },

        close() {
            this.open = false;
            this.activeIndex = -1;
        },

        closeAfterDelay() {
            setTimeout(() => this.close(), 100);
        },
    }));
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            // Offline support is optional; directory functionality remains fully available.
        });
    });
}