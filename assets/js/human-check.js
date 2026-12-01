// The adapter contract and the states: docs/FORMS.md, "Proving a person".

const checks = new WeakMap();

class HumanCheck {

    #root;
    #config;
    #labels;
    #els     = {};
    #state   = '';
    #token   = '';
    #pending = null;
    #adapter = null;

    constructor (root) {

        this.#root   = root;
        this.#config = this.#readConfig(root);
        this.#labels = JSON.parse(root.dataset.labels);

        for (const el of root.querySelectorAll('[data-el]')) this.#els[el.dataset.el] = el;

        for (const name of ['widget', 'status']) if (!this.#els[name]) throw new Error(`Lattice human check: data-el='${name}' is missing in the root.`);

        const form = root.closest('form');
        if (form) this.#holdSubmit(form);

        this.#setState('checking');
        this.#start();

    }

    #readConfig (root) {

        for (const name of ['script', 'adapter', 'params', 'labels']) if (!root.dataset[name]) throw new Error(`Lattice human check: data-${name} is missing on the root.`);

        return { script: root.dataset.script, adapter: root.dataset.adapter, params: JSON.parse(root.dataset.params) };

    }

    // The form is outside the root: submit and htmx:confirm fire on it and never reach the root.
    #holdSubmit (form) {

        form.addEventListener('submit', event => {

            if (form.hasAttribute('hx-post') || !this.#isHolding()) return;

            event.preventDefault();
            this.#pending = () => form.requestSubmit(event.submitter ?? undefined);

        });

        form.addEventListener('htmx:confirm', event => {

            if (!this.#isHolding()) return;

            event.preventDefault();
            this.#pending = () => event.detail.issueRequest(true);

        });

        form.addEventListener('htmx:afterRequest', () => this.#resetToken());

        if (form.hasAttribute('hx-post') && !form.hasAttribute('hx-sync')) form.setAttribute('hx-sync', 'this:drop');

    }

    // Tasks

    async #start () {

        try {

            this.#adapter = (await import(this.#config.adapter)).default;

            await this.#adapter.render(this.#els.widget, { script: this.#config.script, params: this.#config.params }, {
                token:       token => this.#pass(token),
                expired:     () => this.#expire(),
                interactive: () => this.#setState('asking'),
                error:       () => this.#fail('error'),
                unsupported: () => this.#fail('unsupported'),
            });

        } catch {

            this.#fail('unloaded');

        }

    }

    #pass (token) {

        this.#token = token;
        this.#setState('passed');
        this.#release();

    }

    #expire () {

        this.#token = '';
        this.#setState('checking');

    }

    #fail (reason) {

        this.#setState('failed', this.#labels[reason]);
        this.#release();

    }

    #resetToken () {

        if (this.#state === 'failed') return;

        this.#token = '';
        this.#setState('checking');
        this.#adapter?.reset(this.#els.widget);

    }

    remove () {

        this.#adapter?.remove(this.#els.widget);

    }

    #release () {

        const send    = this.#pending;
        this.#pending = null;

        if (send) send();

    }

    #isHolding () {

        return !this.#token && this.#state !== 'failed';

    }

    // Painting

    #setState (state, text = '') {

        this.#state = state;

        for (const name of ['checking', 'asking', 'passed', 'failed']) this.#root.classList.toggle(`is-${name}`, name === state);

        this.#root.setAttribute('aria-busy', String(state === 'checking'));

        this.#els.status.textContent = (state === 'asking') ? this.#labels.interactive : text;

    }

}

const boot = scope => {

    if (!scope?.querySelectorAll) return;

    const roots = [...(scope.matches?.("[data-lattice='human-check']") ? [scope] : []), ...scope.querySelectorAll("[data-lattice='human-check']")];

    for (const root of roots) if (!checks.has(root)) checks.set(root, new HumanCheck(root));

};

document.addEventListener('htmx:load', event => boot(event.detail.elt));
document.addEventListener('htmx:beforeCleanupElement', event => checks.get(event.detail.elt)?.remove());

boot(document);
