import assert from 'node:assert/strict';
import test from 'node:test';
import businessHours from '../../resources/js/business-hours.js';

function component(values) {
    const calls = [];
    const dialog = { showModal() { this.open = true; }, close() { this.open = false; } };
    const hours = Object.assign(businessHours(), {
        $wire: {
            $get: (field) => values[field],
            $set: (field, value, live) => { values[field] = value; calls.push({ field, value, live }); },
        },
        $refs: { hoursDialog: dialog },
    });

    return { hours, calls, dialog };
}

test('opens existing hours and applies midnight, noon and overnight times to the selected day', () => {
    const values = { 'page.hours.Monday': '9:00 AM - 5:00 PM' };
    const { hours, calls, dialog } = component(values);
    hours.open('Monday', 'page.hours.Monday');
    assert.equal(dialog.open, true);
    assert.equal(hours.opening, '09:00');
    assert.equal(hours.closing, '17:00');

    hours.opening = '00:00';
    hours.closing = '12:30';
    hours.apply();
    assert.deepEqual(calls, [{ field: 'page.hours.Monday', value: '12:00 AM - 12:30 PM', live: false }]);
    assert.equal(dialog.open, false);

    hours.open('Monday', 'page.hours.Monday');
    assert.equal(hours.opening, '00:00');
    assert.equal(hours.closing, '12:30');
    hours.opening = '22:00';
    hours.closing = '02:15';
    hours.apply();
    assert.equal(values['page.hours.Monday'], '10:00 PM - 2:15 AM');
});

test('preserves custom hours unless applied and sets closed on the selected repeated section', () => {
    const field = 'page.section_content.copy_example.hours.Tuesday';
    const values = { [field]: 'By appointment', 'page.hours.Tuesday': '24 hours' };
    const { hours, calls } = component(values);
    hours.open('Tuesday', field);
    assert.equal(hours.customHours, true);
    assert.equal(hours.opening, '');
    assert.equal(hours.closing, '');
    hours.apply();
    assert.equal(values[field], 'By appointment');
    assert.equal(calls.length, 0);

    hours.setClosed();
    assert.equal(values[field], 'Closed');
    assert.equal(values['page.hours.Tuesday'], '24 hours');
    hours.open('Tuesday', field);
    assert.equal(hours.customHours, false);
    assert.equal(hours.opening, '');
    assert.equal(hours.closing, '');
});

test('rejects invalid saved time ranges rather than pre-filling incorrect values', () => {
    for (const value of ['25:00 - 5:00 PM', '9 - 5 PM']) {
        const { hours } = component({ day: value });
        hours.open('Monday', 'day');
        assert.equal(hours.customHours, true);
        assert.equal(hours.opening, '');
        assert.equal(hours.closing, '');
    }
});
