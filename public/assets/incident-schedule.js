/* Keep incident schedule options aligned with server validation.
   Server-side IncidentSchedule checks remain authoritative. */
(function () {
    'use strict';

    const form = document.querySelector('[data-incident-form]');
    if (!form) return;

    const type = form.querySelector('[name="incident_type"]');
    const category = form.querySelector('[name="category_id"]');
    const date = form.querySelector('[name="incident_date"]');
    const dateLabel = form.querySelector('[data-incident-date-label]');
    const dateHint = form.querySelector('[data-incident-date-hint]');
    const schedule = form.querySelector('[name="schedule_id"]');
    const scheduleRow = form.querySelector('[data-incident-schedule-row]');
    const hint = form.querySelector('[data-incident-schedule-hint]');
    const latitude = form.querySelector('[name="latitude"]');
    const longitude = form.querySelector('[name="longitude"]');
    if (!type || !category || !date || !schedule || !scheduleRow || !hint) return;

    function dayOfWeek(isoDate) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(isoDate || '')) return null;
        const parsed = new Date(isoDate + 'T12:00:00');
        return Number.isNaN(parsed.getTime()) ? null : parsed.getDay();
    }

    function refresh() {
        const missedCollection = type.value === 'missed_collection';
        if (dateLabel) dateLabel.textContent = missedCollection ? 'Scheduled collection date *' : 'Incident date *';
        if (dateHint) dateHint.textContent = missedCollection
            ? 'Choose the date the pickup was supposed to happen, not the day you are submitting the report.'
            : 'Choose the date you observed the illegal dumping or improper disposal.';
        if (latitude && longitude) {
            latitude.required = !missedCollection;
            longitude.required = !missedCollection;
        }
        scheduleRow.hidden = !missedCollection;
        schedule.disabled = !missedCollection;
        if (!missedCollection) {
            schedule.value = '';
            hint.textContent = '';
            return;
        }

        const weekday = dayOfWeek(date.value);
        let available = 0;
        const current = schedule.value;

        Array.from(schedule.options).forEach(function (option) {
            if (!option.value) return;
            const matches = Boolean(category.value) && weekday !== null
                && option.dataset.categoryId === category.value
                && Number(option.dataset.weekday) === weekday
                && (!option.dataset.effectiveFrom || option.dataset.effectiveFrom <= date.value)
                && (!option.dataset.effectiveUntil || option.dataset.effectiveUntil >= date.value);
            option.disabled = !matches;
            option.hidden = !matches;
            if (matches) available++;
        });

        if (current && schedule.selectedOptions[0]?.disabled) {
            schedule.value = '';
        }
        if (!category.value || weekday === null) {
            hint.textContent = 'Choose a waste category and incident date to view matching schedules.';
        } else if (!available) {
            hint.textContent = 'No matching published collection schedule for this category and date. You can select "Not sure / no matching schedule" and describe the concern.';
        } else if (current && !schedule.value) {
            hint.textContent = 'The previously selected schedule did not match the waste category or incident date and was cleared. Choose one of the available schedules, or leave it blank.';
        } else {
            hint.textContent = 'Only published schedules matching your zone, waste category, collection day and effective dates are shown. Leave blank if unsure.';
        }
    }

    [type, category, date].forEach(function (field) {
        field.addEventListener('change', refresh);
    });
    refresh();
}());
