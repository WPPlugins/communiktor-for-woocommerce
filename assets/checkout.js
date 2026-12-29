/* Communiktor for WooCommerce: abandoned cart capture and WhatsApp number check
 * on the checkout page, classic or block. */
(function () {
    var config = window.communiktorCheckout;
    if (!config) return;
    var s = config.strings;
    var verified = config.verified || '';

    function post(action, data) {
        var body = new FormData();
        body.append('action', action);
        body.append('_ajax_nonce', config.nonce);
        Object.keys(data).forEach(function (key) { body.append(key, data[key]); });
        return fetch(config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }

    function field(selectors) {
        for (var i = 0; i < selectors.length; i++) {
            var el = document.querySelector(selectors[i]);
            if (el) return el;
        }
        return null;
    }
    var phoneInput = function () { return field(['#billing_phone', '#billing-phone', '#shipping-phone']); };
    var value = function (selectors) { var el = field(selectors); return el ? el.value : ''; };
    var country = function () { return value(['#billing_country', '#billing-country', '#shipping-country']) || config.country; };
    var firstName = function () { return value(['#billing_first_name', '#billing-first_name', '#shipping-first_name']); };
    var digits = function (v) { return String(v || '').replace(/\D/g, ''); };

    /* Abandoned carts: the number is kept as soon as it is typed. */
    var lastCaptured = '';
    function capture() {
        if (!config.carts) return;
        var input = phoneInput();
        if (!input || digits(input.value).length < 8 || input.value === lastCaptured) return;
        lastCaptured = input.value;
        post('communiktor_wc_capture', { phone: input.value, country: country(), first_name: firstName() }).catch(function () {});
    }

    /* Number check: a small box under the phone field. */
    function widget(input) {
        if (!config.otp || document.getElementById('communiktor-otp')) return;
        var box = document.createElement('div');
        box.id = 'communiktor-otp';
        box.className = 'communiktor-otp';
        box.innerHTML =
            '<p class="communiktor-otp__title"></p>' +
            '<div class="communiktor-otp__row"><button type="button" class="button communiktor-otp__send"></button></div>' +
            '<div class="communiktor-otp__row communiktor-otp__code" hidden>' +
            '<input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" />' +
            '<button type="button" class="button communiktor-otp__verify"></button></div>' +
            '<p class="communiktor-otp__status" aria-live="polite"></p>';
        var wrapper = input.closest('.form-row, .wc-block-components-text-input, .wc-block-components-address-form__phone') || input.parentNode;
        // Under the reminder notice when there is one, else under the phone field.
        var after = document.getElementById('communiktor-cart-notice') || wrapper;
        after.parentNode.insertBefore(box, after.nextSibling);

        var title = box.querySelector('.communiktor-otp__title');
        var send = box.querySelector('.communiktor-otp__send');
        var codeRow = box.querySelector('.communiktor-otp__code');
        var codeInput = codeRow.querySelector('input');
        var verify = box.querySelector('.communiktor-otp__verify');
        var status = box.querySelector('.communiktor-otp__status');
        title.textContent = s.title;
        send.textContent = s.send;
        verify.textContent = s.verify;
        codeInput.setAttribute('aria-label', s.code);
        codeInput.placeholder = s.code;

        function refresh() {
            var ok = verified && digits(phoneInput() && phoneInput().value).slice(-8) === verified.slice(-8);
            box.classList.toggle('is-verified', !!ok);
            if (ok) {
                status.textContent = s.verified;
                codeRow.hidden = true;
                send.hidden = true;
            } else {
                send.hidden = false;
                if (status.textContent === s.verified) status.textContent = '';
            }
        }

        send.addEventListener('click', function () {
            var input = phoneInput();
            if (!input || digits(input.value).length < 8) { status.textContent = s.phone; return; }
            send.disabled = true;
            status.textContent = s.sending;
            post('communiktor_wc_send_code', { phone: input.value, country: country() })
                .then(function (json) {
                    status.textContent = json.success ? s.sent : (json.data && json.data.message) || s.error;
                    if (json.success) { codeRow.hidden = false; send.textContent = s.resend; codeInput.focus(); }
                })
                .catch(function () { status.textContent = s.error; })
                .finally(function () { send.disabled = false; });
        });

        verify.addEventListener('click', function () {
            if (!digits(codeInput.value)) return;
            verify.disabled = true;
            post('communiktor_wc_verify_code', { code: codeInput.value })
                .then(function (json) {
                    if (json.success) { verified = json.data.phone; refresh(); }
                    else status.textContent = (json.data && json.data.message) || s.error;
                })
                .catch(function () { status.textContent = s.error; })
                .finally(function () { verify.disabled = false; });
        });
        codeInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); verify.click(); } });
        input.addEventListener('input', refresh);
        refresh();
    }

    /* Under the phone field of the checkout block (the classic one gets it from PHP). */
    function notice(input) {
        if (!config.carts || input.id === 'billing_phone' || document.getElementById('communiktor-cart-notice')) return;
        var p = document.createElement('p');
        p.id = 'communiktor-cart-notice';
        p.className = 'communiktor-cart-notice';
        p.textContent = s.notice;
        var wrapper = input.closest('.wc-block-components-text-input') || input.parentNode;
        wrapper.parentNode.insertBefore(p, wrapper.nextSibling);
    }

    /* The checkout block renders its fields later: watch for the phone field. */
    function attach() {
        var input = phoneInput();
        if (!input) return;
        notice(input);
        if (!input.dataset.communiktor) {
            input.dataset.communiktor = '1';
            input.addEventListener('blur', capture);
            input.addEventListener('change', capture);
        }
        widget(input);
    }
    attach();
    new MutationObserver(attach).observe(document.body, { childList: true, subtree: true });
})();
