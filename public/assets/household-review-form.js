/* Prevent conditional household-link review requirements from being hidden
   until the backend rejects a submission. Backend remains authoritative. */
(function () {
    'use strict';
    document.querySelectorAll('[data-household-review-form]').forEach(function (form) {
        const decision = form.querySelector('[name="decision"]');
        const mode = form.querySelector('[name="link_mode"]');
        const household = form.querySelector('[name="household_id"]');
        const reference = form.querySelector('[name="household_reference"]');
        const location = form.querySelector('[name="household_location"]');
        const identity = form.querySelector('[name="identity_confirmed"]');
        const reason = form.querySelector('[name="reason"]');
        if (!decision || !mode || !household || !reference || !location || !identity || !reason) return;
        reason.minLength = 5;
        location.minLength = 5;
        function refresh() {
            const approve = decision.value === 'approve';
            const reject = decision.value === 'reject';
            const existing = approve && mode.value === 'existing';
            const create = approve && mode.value === 'new';

            mode.required = approve;
            household.required = existing;
            reference.required = create;
            location.required = create;
            identity.required = approve;
            reason.required = reject;
        }
        decision.addEventListener('change', refresh);
        mode.addEventListener('change', refresh);
        refresh();
    });
}());
