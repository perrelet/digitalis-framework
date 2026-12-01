// The Turnstile adapter; the contract is docs/FORMS.md, "Proving a person".

const LOAD_WAIT_MS = 15000;

const widgets = new WeakMap();

let loading = null;

// Reuses Turnstile if another plugin loaded it; its implicit scan finds only `.cf-turnstile`.
const loadTurnstile = url => {

    if (window.turnstile) return Promise.resolve(window.turnstile);

    loading ??= new Promise((resolve, reject) => {

        const found  = document.querySelector("script[src*='challenges.cloudflare.com/turnstile/']");
        const script = found ?? Object.assign(document.createElement('script'), { src: url, async: true });
        const timer  = setTimeout(() => reject(new Error('Turnstile did not load.')), LOAD_WAIT_MS);

        script.addEventListener('load', () => { clearTimeout(timer); window.turnstile ? resolve(window.turnstile) : reject(new Error('Turnstile is missing.')); });
        script.addEventListener('error', () => { clearTimeout(timer); reject(new Error('Turnstile did not load.')); });

        if (!found) document.head.append(script);

    });

    return loading;

};

export default {

    async render (el, config, on) {

        const turnstile = await loadTurnstile(config.script);

        widgets.set(el, turnstile.render(el, {
            ...config.params,
            'callback':                    on.token,
            'expired-callback':            on.expired,
            'error-callback':              on.error,
            'unsupported-callback':        on.unsupported,
            'before-interactive-callback': on.interactive,
        }));

    },

    reset (el) {

        if (widgets.has(el)) window.turnstile?.reset(widgets.get(el));

    },

    remove (el) {

        if (widgets.has(el)) window.turnstile?.remove(widgets.get(el));
        widgets.delete(el);

    },

};
