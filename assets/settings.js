/* Communiktor for WooCommerce, settings page: a text for a number of the
 * WhatsApp app, a template and its values for a number of the official API. */
(function () {
    var config = window.communiktorSettings;
    if (!config) return;
    var s = config.strings;

    function make(tag, attributes, text) {
        var el = document.createElement(tag);
        Object.keys(attributes || {}).forEach(function (key) { el.setAttribute(key, attributes[key]); });
        if (text !== undefined) el.textContent = text;
        return el;
    }

    /* A first guess from the words before the variable: "Hello {{1}}" is a first name. */
    var GUESSES = [
        [/(bonjour|bonsoir|salut|hello|hi|dear|hola|ol[áa]|cher|ch[èe]re)$/i, '{first_name}'],
        [/(commande|order|pedido|encomenda|n°|no\.?|#)$/i, '{order_number}'],
        [/(total|montant|amount|importe|valor)\s*:?$/i, '{order_total}'],
        [/(chez|at|from|en|em)$/i, '{site_name}'],
    ];
    function guess(body, n, cart) {
        var before = (body || '').split('{{' + n + '}}')[0].split('}}').pop().trim();
        for (var i = 0; i < GUESSES.length; i++) if (GUESSES[i][0].test(before)) return GUESSES[i][1];
        return cart && /https?:|ici|here|:$/i.test(before) ? '{cart_url}' : '';
    }

    function valuesOf(template, cart) {
        var values = [];
        if (template.header && template.header.takes) {
            var file = template.header.takes === 'url';
            values.push({ name: 'header', label: file ? s.file : s.header, guess: file && template.header.type === 'image' ? '{product_image}' : '' });
        }
        for (var n = 1; n <= template.variables; n++) values.push({ name: 'body_' + n, label: s.variable.replace('%s', n), guess: guess(template.body, n, cart) });
        template.buttons.forEach(function (button) {
            if (button.takesValue) values.push({ name: 'button_' + button.index, label: s.button.replace('%s', button.text || button.index), guess: cart ? '{cart_url}' : '{order_url}' });
        });
        return values;
    }

    function draw(box, number) {
        var id = box.dataset.communiktorTemplate;
        var saved = JSON.parse(box.dataset.saved || 'null') || { values: {} };
        var cart = /_cart_template$/.test(id);
        box.textContent = '';
        if (!number.templates.length) {
            box.appendChild(make('p', { class: 'description' }, s.none));
            return;
        }
        var select = make('select', { id: id, name: id + '[choice]' });
        select.appendChild(make('option', { value: '' }, s.choose));
        number.templates.forEach(function (template) {
            select.appendChild(make('option', { value: template.template + '|' + template.language }, template.template + ' (' + template.language + ')'));
        });
        select.value = saved.template ? saved.template + '|' + saved.language : '';
        if (select.selectedIndex < 0) select.value = '';
        var details = make('div', { class: 'communiktor-template__details' });

        function show() {
            details.textContent = '';
            var template = number.templates.filter(function (t) { return t.template + '|' + t.language === select.value; })[0];
            if (!template) {
                details.appendChild(make('p', { class: 'description' }, s.help));
                return;
            }
            details.appendChild(make('p', { class: 'communiktor-template__body' }, template.body || ''));
            var same = saved.template === template.template && saved.language === template.language;
            valuesOf(template, cart).forEach(function (value) {
                var label = make('label', {}, '');
                label.appendChild(make('span', {}, value.label));
                var input = make('input', { type: 'text', name: id + '[values][' + value.name + ']' });
                input.value = same && saved.values[value.name] !== undefined ? saved.values[value.name] : value.guess;
                label.appendChild(input);
                details.appendChild(label);
            });
        }
        select.addEventListener('change', show);
        box.appendChild(select);
        box.appendChild(details);
        show();
    }

    var boxes = document.querySelectorAll('[data-communiktor-template]');
    function apply(number) {
        boxes.forEach(function (box) {
            box.closest('tr').hidden = !number.official;
            if (number.official) draw(box, number); else box.textContent = '';
        });
        document.querySelectorAll('textarea.communiktor-text').forEach(function (text) { text.closest('tr').hidden = number.official; });
    }
    apply(config.number);

    var menu = document.getElementById('communiktor_wc_instance');
    // WooCommerce may turn the menu into a select2, which only tells jQuery about a change.
    var changed = function () {
        boxes.forEach(function (box) { box.textContent = s.loading; });
        var query = new URLSearchParams({ action: 'communiktor_wc_templates', _ajax_nonce: config.nonce, instance: menu.value });
        fetch(config.ajaxUrl + '?' + query, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (json) { apply(json.data || { official: false, templates: [] }); })
            .catch(function () { apply({ official: false, templates: [] }); });
    };
    if (menu && window.jQuery) window.jQuery(menu).on('change', changed);
    else if (menu) menu.addEventListener('change', changed);

    var button = document.getElementById('communiktor-wc-test');
    var result = document.getElementById('communiktor-wc-test-result');
    if (button) button.addEventListener('click', function () {
        result.textContent = s.sending;
        button.disabled = true;
        var body = new FormData();
        body.append('action', 'communiktor_wc_test');
        body.append('_ajax_nonce', config.nonce);
        fetch(config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (json) { result.textContent = (json.data && json.data.message) || s.failed; })
            .catch(function () { result.textContent = s.failed; })
            .finally(function () { button.disabled = false; });
    });
})();
