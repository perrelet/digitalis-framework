export default function boot (options) {

    return new Digitalis_Query(options);

}

export class Digitalis_Query {

    static default_options = {

        selectors: {
            archive:    '#archive',
            items:      '#archive .items',
            controls:   '#archive .archive-controls',
            form:       '#filters',
        },

        base_url:               window.location.origin,
        ajax_url:               '/wp-admin/admin-ajax.php',
        action:                 'digitalis_query',
        nonce:                  false,
        cache_initial_items:    true,
        auto_submit:            true,
        auto_submit_break:      false,
        auto_submit_controls:   true,
        autoscroll:             true,
        scroll_offset:          0,
        dynamic_filters:        false,
        dynamic_controls:       false,
        page_query_param:       'paged',
        page_url_param:         'page',
    };

    elements = {};
    state = {
        requests:  0,
        responses: 0,
    };

    constructor (options) {

        this.options = Object.assign({}, Digitalis_Query.default_options, options || {});
        this.options.selectors = Object.assign({}, Digitalis_Query.default_options.selectors, options.selectors || {});
        this.init();

        // console.log(this.options); 

    }

    init () {

        if (!this.find_elements()) return;
        this.add_event_listeners();
        this.setup_pagination();

        this.state.initial_items = this.options.cache_initial_items ? this.elements.items.innerHTML : false;

        // The landing entry needs its own state, or Back to it after a reload draws whatever loaded last.
        if (this.state.initial_items !== false) {
            this.state.current = {html: this.state.initial_items, form: this.read_form()};
            window.history.replaceState(this.state.current, '');
        }

    }

    find_elements () {

        this.elements.archive  = document.querySelector(this.options.selectors.archive);
        this.elements.items    = document.querySelector(this.options.selectors.items);
        this.elements.controls = document.querySelector(this.options.selectors.controls);
        this.elements.form     = document.querySelector(this.options.selectors.form);

        return this.elements.archive;

    }

    add_event_listeners () {

        this.add_control_event_listeners();

        [...this.elements.form.elements].forEach(field => field.addEventListener('change', this.auto_submit));

        document.querySelectorAll(`${this.options.selectors.form} .datepicker-input`).forEach(field => field.addEventListener('changeDate', this.auto_submit));

        this.elements.form.addEventListener('submit', (e) => {

            e.preventDefault();
            this.submit();

        });

        document.addEventListener('Digitalis/Query/Control/Submit', (e) => {

            this.submit(e.detail);

        });

        window.addEventListener("popstate", (event) => {

            // A fragment link makes an entry without state: it keeps what it was made over.
            if (!event.state) {

                if (this.state.current) window.history.replaceState(this.state.current, '');
                return;

            }

            if (event.state.hasOwnProperty('html')) {

                this.update_items(event.state.html);

            } else if (this.state.initial_items) {

                this.update_items(this.state.initial_items);

            }

            if (event.state.hasOwnProperty('form')) this.restore_form(event.state.form);

            this.state.current = event.state;

        });
        
    }

    add_control_event_listeners () {

        if (this.elements.controls) [...this.elements.controls.elements].forEach(field => field.addEventListener('change', this.auto_submit));

    }

    setup_pagination () {

        this.elements.pages = document.querySelectorAll(`${this.options.selectors.archive} a.page-numbers`);
        this.elements.pages.forEach(page => page.addEventListener('click', this.on_page_change));

    }

    auto_submit = (e) => {

        if (this.state.restoring) return;

        const target     = e.target
        const is_control = this.elements.controls && [...this.elements.controls.elements].includes(target);

        let auto_submit       = is_control ? this.options.auto_submit_controls : this.options.auto_submit;
        let auto_submit_break = this.options.auto_submit_break;

        if (target.hasAttribute(`data-auto-submit`))       auto_submit       = (e.target.getAttribute(`data-auto-submit`) == 'true');
        if (target.hasAttribute(`data-auto-submit-break`)) auto_submit_break = intVal(target.getAttribute(`data-auto-submit-break`));

        if ((auto_submit_break > 0) && (window.innerWidth <= auto_submit_break)) auto_submit = false;

        let args = {
            auto_submit: auto_submit,
            is_control:  is_control,
            query:       this,
            event:       e,
        };

        document.dispatchEvent(new CustomEvent(`Digitalis/Query/Auto_Submit`, {detail: args}));

        if (args.auto_submit) this.submit();

    }

    submit = (options = {}) => {

        this.request_items({
            paged: 1,
        }, false, options || {});

    }

    on_page_change = (event) => {

        event.preventDefault();

        let page = this.get_page_from_url(event.target.href);

        let data = {};
        if (page) data.paged = page;

        this.request_items(data);

    }

    loading () {

        this.elements.archive.classList.add('loading');

    }

    loaded () {

        this.elements.archive.classList.remove('loading');

    }

    request_items (data = {}, new_url = false, options = {}) {

        if (this.options.autoscroll && (options.autoscroll !== false)) {
            setTimeout(() => {
                window.scrollTo({
                    top: this.elements.items.getBoundingClientRect().top + document.documentElement.scrollTop - this.options.scroll_offset,
                    behavior: 'smooth',
                });
            }, 250); 
        }

        let url = new URL(new_url ? new_url : window.location.href);
        url.hash = '';

        const form_data = new FormData(this.elements.form);
        for (const key of form_data.keys()) url.searchParams.delete(key);

        const entries = this.read_form(form_data);

        data = Object.assign({}, entries, data);
        this.state.form = entries;

        if (this.elements.controls) {

            const controls_data = new FormData(this.elements.controls);
            data = Object.assign(Object.fromEntries(controls_data), data);

        }

        if (!data.hasOwnProperty('paged') && url.searchParams.has('paged')) url.searchParams.delete('paged');

        let args = {action: this.options.action, data: data, url: url};
        document.dispatchEvent(new CustomEvent('Digitalis/Query/Request_Items', {detail: args}));

        for (const [key, value] of Object.entries(data)) args.url.searchParams.set(key, value);

        this.request(this.options.action, args.data, args.url.href);

    }

    request (action, data, new_url = false, success_callback = 'success', error_callback = 'error') {

        this.state.requests++;
        this.loading();

        let url = new URL(this.options.ajax_url, this.options.base_url);
        url.searchParams.set('action', action);
        if (this.options.nonce) url.searchParams.set('nonce', this.options.nonce);

        const http = new XMLHttpRequest();

        let args = {action: action, data: data, url: url, http: http};
        document.dispatchEvent(new CustomEvent('Digitalis/Query/Request', {detail: args}));

        args.http.open('POST', args.url.href, true);
        args.http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        args.http.send(new URLSearchParams(args.data).toString());

        http.onreadystatechange = function() {

            if (http.readyState == XMLHttpRequest.DONE) {

                this.state.responses++;
                if (this.state.responses >= this.state.requests) this.loaded();

                let response;

                try {

                    response = JSON.parse(http.responseText);

                } catch (e) {

                    response = {
                        success: true,
                        data: {
                            html: http.responseText,
                        }
                    } // follows wp_send_json_success

                }

                document.dispatchEvent(new CustomEvent('Digitalis/Query/Response', {detail: {action: action, data: data, url: url, http: http, response: response, status: http.status}}));

                switch (http.status) {

                    case 200:

                        if (response.hasOwnProperty('success') && response.success) {

                            this[success_callback](response.data, http);

                            let state = response.data;
                            state.form = this.state.form;

                            if (new_url) {
                                window.history.pushState(state, '', new_url);
                                this.state.current = state;
                            }

                        } else {

                            this[error_callback](response, http);

                        }

                        break;

                    default:

                        this[error_callback](response, http);

                }

                document.dispatchEvent(new CustomEvent(`Digitalis/Query/Response/${http.status}`, {detail: {action: action, data: data, url: url, http: http, response: response}}));

            }

        }.bind(this);

    }

    success (data, http = null) {

        if (data.hasOwnProperty('html')) this.update_items(data.html);

    }

    error (response, http = null) {

        if (http) {
            console.error(`${http.status}:`, response);
        } else {
            console.error(response);
        }

    }

    update_items (html) {

        this.run_inner_html(this.elements.items, html);

        document.dispatchEvent(new CustomEvent('Digitalis/Query/Update_Items', {detail: {items: this.elements.items}}));
        if (typeof htmx !== 'undefined') htmx.process(this.elements.items);

        this.find_elements();
        this.setup_pagination();

        if (this.elements.items.querySelector(this.options.selectors.controls)) this.add_control_event_listeners();

    }

    restore_form (form) {

        for (const name in form) {

            const fields = [...this.elements.form.elements].filter(field => (field.name.replace(`[]`, ``) == name) && (field.type != 'hidden'));
            let value    = form[name];

            fields.forEach(field => {

                switch (field.type) {

                    case 'radio':
                        field.checked = (field.value == value);
                        break;

                    case 'checkbox':
                        const values = Array.isArray(value) ? value : [value];
                        field.checked = values.includes(field.value);
                        break;

                    default:
                        field.value = value;

                }

                if (field.classList.contains('field-nice-select')) nice_selects[field.getAttribute('data-js-var')].update();

            });

            // Conditions and the filters' own scripts follow `change`; a restore must not submit.
            this.state.restoring = true;
            fields.forEach(field => field.dispatchEvent(new Event('change', {bubbles: true})));
            this.state.restoring = false;

        }

    }

    // utils

    read_form (form_data = new FormData(this.elements.form)) {

        const keys = [...new Set(form_data.keys())].filter(key => !this.get_fields_named(key)[0]?.closest(`[data-field-inactive]`));

        return Object.fromEntries(keys.map(key => {
            let val = form_data.getAll(key);
            if (val.length > 1) val = val.filter(v => v !== '0'); // remove dummy checkbox values
            return [key.replace(`[]`, ``), val.length > 1 ? val : val.pop()];
        }));

    }

    // `form.elements` holds fields placed outside the form that join it with a `form` attribute; a selector inside it misses them.
    get_fields_named (name) {

        return [...this.elements.form.elements].filter(field => field.name == name);

    }

    get_page_from_url (url) {

        url = new URL(url);

        let page = url.searchParams.get(this.options.page_query_param);
        if (page) return page;

        let url_parts = url.pathname.split('/');

        for (let i = 0; i < (url_parts.length - 1); i++) if (url_parts[i] == this.options.page_url_param) return url_parts[i + 1];

        return false;

    }

    run_inner_html (element, html) {

        element.innerHTML = html;

        Array.from(element.querySelectorAll("script")).forEach(html_script => {

            const script = document.createElement("script");
            
            Array.from(html_script.attributes).forEach(attr => {
                script.setAttribute(attr.name, attr.value) 
            });
            
            const scriptText = document.createTextNode(html_script.innerHTML);
            script.appendChild(scriptText);
            
            html_script.parentNode.replaceChild(script, html_script);

        });

    }

}