/* Accessible inline feedback for Laravel validation responses.
   Avoid attaching a field-level error to the wrong form on pages with repeated names. */
(function () {
    'use strict';
    const errors = window.LINIS_VALIDATION_ERRORS;
    if (!errors || typeof errors !== 'object' || !Object.keys(errors).length) return;

    const fields = Array.from(document.querySelectorAll('input[name],select[name],textarea[name]'));
    let first = null;
    let index = 0;

    Object.entries(errors).forEach(function (entry) {
        const key = entry[0];
        const messages = entry[1];
        if (!Array.isArray(messages) || !messages.length) return;

        const choices = fields.filter(function (field) {
            return field.name === key && !field.disabled && field.type !== 'hidden';
        });

        // Repeated payment/review forms may share "amount", "reason", etc.
        // The summary banner is retained if we cannot safely identify a single input.
        if (choices.length !== 1) return;

        const field = choices[0];
        field.setAttribute('aria-invalid', 'true');
        if (!first) first = field;

        const context = field.closest('[data-incident-schedule-row]') || field.parentElement;
        if (context && context.querySelector('.form-error')) return;

        const message = document.createElement('small');
        message.className = 'form-error';
        message.textContent = messages.join(' ');
        message.id = 'linis-validation-' + (++index);
        message.setAttribute('role', 'alert');

        const previous = field.getAttribute('aria-describedby');
        field.setAttribute('aria-describedby', [previous, message.id].filter(Boolean).join(' '));
        field.insertAdjacentElement('afterend', message);
    });

    if (first) {
        // Do not steal focus from an actively edited field; just place the error in view.
        window.requestAnimationFrame(function () {
            first.scrollIntoView({ block: 'center', behavior: 'instant' });
        });
    }
}());
