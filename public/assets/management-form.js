/* Context-aware required fields for administrative scheduling forms.
   The ManagementController remains authoritative for all server validation. */
(function () {
    'use strict';
    const form = document.querySelector('[data-management-form]');
    if (!form) return;

    function field(name) {
        return form.querySelector('[name="' + name + '"]');
    }

    if (form.dataset.resource === 'schedules') {
        const zone = field('zone_id');
        const method = field('collection_method');
        const point = field('collection_point_id');
        if (zone && method && point) {
            const note = document.createElement('small');
            note.className = 'help';
            note.setAttribute('aria-live', 'polite');
            point.insertAdjacentElement('afterend', note);
            function syncPoint() {
                const usePoint = method.value === 'designated_point';
                point.required = usePoint;
                point.disabled = !usePoint;
                let available = 0;
                Array.from(point.options).forEach(function (option) {
                    if (!option.value) return;
                    const matches = Boolean(zone.value) && option.dataset.zoneId === zone.value;
                    option.disabled = !matches;
                    option.hidden = !matches;
                    if (matches) available++;
                });
                if (!usePoint || (point.selectedOptions[0] && point.selectedOptions[0].disabled)) {
                    point.value = '';
                }
                note.textContent = !usePoint
                    ? 'A designated point is only needed for the designated collection method.'
                    : !zone.value
                    ? 'Choose a zone to see its collection points.'
                    : available
                    ? 'Choose a collection point belonging to the selected zone.'
                    : 'No collection points are configured for this zone. Create an active collection point first.';
            }
            zone.addEventListener('change', syncPoint);
            method.addEventListener('change', syncPoint);
            syncPoint();
        }
    }

    if (form.dataset.resource === 'exceptions') {
        const action = field('action');
        const replacementDate = field('replacement_date');
        const start = field('replacement_start_time');
        const end = field('replacement_end_time');
        if (action && replacementDate && start && end) {
            function syncException() {
                replacementDate.required = action.value === 'replacement';
                start.required = action.value === 'time_change';
                end.required = action.value === 'time_change';
            }
            action.addEventListener('change', syncException);
            syncException();
        }
    }
}());
