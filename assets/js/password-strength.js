(() => {

    const labels = () => window.pwsL10n || {};

    const field_of = (input) => input.closest('.field-wrap') || input.parentNode;

    const can_score = () => typeof window.zxcvbn === 'function';

    const rate = (input) => {

        const field   = field_of(input);
        const meter   = field.querySelector('.password-strength');
        const weak    = field.querySelector('.password-weak');
        const value   = input.value;
        const score   = !value ? null : (can_score() ? wp.passwordStrength.meter(value, wp.passwordStrength.userInputDisallowedList(), value) : -1);
        const names   = {'-1': 'unknown', 0: 'short', 1: 'short', 2: 'bad', 3: 'good', 4: 'strong', 5: 'mismatch'};
        const name    = (score === null) ? '' : names[score];

        meter.className   = 'password-strength' + (name ? ` strength-${name}` : '');
        meter.textContent = name ? (labels()[name] || '') : '';

        input.dataset.weak = (value && score !== null && score >= 0 && score < 3) ? '1' : '';
        weak.hidden = !input.dataset.weak;

        if (!input.dataset.weak) weak.querySelector('input').checked = false;

        // zxcvbn-async injects zxcvbn after the page loads: rate again once it can, for a few seconds.
        if (score === -1 && !can_score() && (input.dataset.strengthTries = (+input.dataset.strengthTries || 0) + 1) <= 20) setTimeout(() => rate(input), 300);

    };

    const hold = (event) => {

        for (const input of event.target.querySelectorAll('input[data-strength]')) {

            const confirm = field_of(input).querySelector('.password-weak-confirm');

            if (!input.dataset.weak || confirm.checked) continue;

            event.preventDefault();
            event.stopImmediatePropagation();
            confirm.focus();
            return;

        }

    };

    const bind = (root) => {

        for (const input of root.querySelectorAll('input[data-strength]:not([data-strength-bound])')) {

            input.dataset.strengthBound = '1';
            input.addEventListener('input', () => rate(input));
            if (input.form) input.form.addEventListener('submit', hold, true);
            if (input.value) rate(input);

        }

    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => bind(document));
    else bind(document);

})();
