function parseTime(hour, minute, period) {
    let hours = Number(hour);
    const minutes = Number(minute ?? 0);

    if (minutes > 59 || (period ? hours < 1 || hours > 12 : hours > 23)) {
        return null;
    }

    if (period) {
        hours = hours % 12 + (period.toLowerCase() === 'pm' ? 12 : 0);
    }

    return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
}

function parseRange(value) {
    const match = value.match(/^\s*(\d{1,2})(?::(\d{2}))?\s*(am|pm)?\s*[-–]\s*(\d{1,2})(?::(\d{2}))?\s*(am|pm)?\s*$/i);
    if (!match || Boolean(match[3]) !== Boolean(match[6])) {
        return null;
    }

    const opening = parseTime(match[1], match[2], match[3]);
    const closing = parseTime(match[4], match[5], match[6]);

    return opening && closing ? { opening, closing } : null;
}

function formatTime(value) {
    const [hour, minute] = value.split(':').map(Number);

    return `${hour % 12 || 12}:${String(minute).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`;
}

export default function businessHours() {
    return {
        day: '',
        field: '',
        opening: '',
        closing: '',
        customHours: false,

        open(day, field) {
            this.day = day;
            this.field = field;
            const value = this.$wire.$get(field) || '';
            const range = parseRange(value);
            this.opening = range?.opening ?? '';
            this.closing = range?.closing ?? '';
            this.customHours = Boolean(value.trim()) && !range && value.trim().toLowerCase() !== 'closed';
            this.$refs.hoursDialog.showModal();
        },

        apply() {
            if (!this.opening || !this.closing) {
                return;
            }

            this.$wire.$set(this.field, `${formatTime(this.opening)} - ${formatTime(this.closing)}`, false);
            this.$refs.hoursDialog.close();
        },

        setClosed() {
            this.$wire.$set(this.field, 'Closed', false);
            this.$refs.hoursDialog.close();
        },
    };
}
