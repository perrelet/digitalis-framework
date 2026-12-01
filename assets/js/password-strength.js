(() => {

    const labels = () => window.pwsL10n || {};

    const rate = (input) => {

        const field   = input.closest('.field-wrap') || input.parentNode;
        const meter   = field.querySelector('.password-strength');
        const weak    = field.querySelector('.password-weak');
        const value   = input.value;
        const score   = value ? wp.passwordStrength.meter(value, wp.passwordStrength.userInputDisallowedList(), value) : null;
        const names   = {'-1': 'unknown', 0: 'short', 1: 'short', 2: 'bad', 3: 'good', 4: 'strong', 5: 'mismatch'};
        const name    = (score === null) ? '' : names[score];

        meter.className   = 'password-strength' + (name ? ` strength-${name}` : '');
        meter.textContent = name ? (labels()[name] || '') : '';

        input.dataset.weak = (value && score !== null && score < 3) ? '1' : '';
        weak.hidden = !input.dataset.weak;

        if (!input.dataset.weak) weak.querySelector('input').checked = false;

    };

    const hold = (event) => {

        for (const input of event.target.querySelectorAll('input[data-strength]')) {

            const confirm = input.closest('.field-wrap').querySelector('.password-weak-confirm');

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
