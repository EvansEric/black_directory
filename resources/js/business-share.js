export default function businessShare(browser = navigator) {
    return {
        open: false,
        copied: false,
        error: '',

        get canShare() {
            return typeof browser.share === 'function';
        },

        async share() {
            this.error = '';
            this.copied = false;

            try {
                await browser.share({
                    title: this.$root.dataset.shareTitle,
                    url: this.$root.dataset.shareUrl,
                });
            } catch (error) {
                if (error?.name !== 'AbortError') {
                    this.error = 'Could not open the share sheet. Copy the link instead.';
                }
            }
        },

        async copy() {
            this.error = '';
            this.copied = false;

            try {
                if (!browser.clipboard?.writeText) {
                    throw new Error('Clipboard unavailable');
                }

                await browser.clipboard.writeText(this.$root.dataset.shareUrl);
                this.copied = true;
            } catch {
                this.error = 'Could not copy the link. Select it below to copy manually.';
            }
        },
    };
}
