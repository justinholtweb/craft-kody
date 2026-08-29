/*
 * Kody — the copy button.
 *
 * This is the entire front-end JavaScript surface of the plugin, and it is loaded only on pages
 * that actually render a copy button. Everything else Kody does happened on the server.
 *
 * The button ships hidden and this script reveals it, so a visitor with JavaScript off is never
 * offered a control that cannot work.
 */
(function () {
    'use strict';

    var READY = 'kodyCopyReady';
    var RESET_AFTER = 2000;

    function copyText(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text);
        }

        // Insecure origins — a local site on plain http, typically — have no Clipboard API.
        return new Promise(function (resolve, reject) {
            var area = document.createElement('textarea');

            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.top = '-1000px';
            area.style.opacity = '0';

            document.body.appendChild(area);
            area.select();

            var ok = false;

            try {
                ok = document.execCommand('copy');
            } catch (e) {
                ok = false;
            }

            document.body.removeChild(area);

            ok ? resolve() : reject(new Error('Copying is not available.'));
        });
    }

    function wire(button) {
        if (button[READY]) {
            return;
        }

        button[READY] = true;
        button.removeAttribute('hidden');

        var label = button.querySelector('.kody-copy-label') || button;
        var original = label.textContent;
        var copied = button.getAttribute('data-copied-label') || original;
        var timer = null;

        button.addEventListener('click', function () {
            var figure = button.closest('[data-kody]');
            var code = figure && figure.querySelector('.kody-code');

            if (!code) {
                return;
            }

            // textContent, not innerText: the line numbers are generated content and the newlines
            // are real text, so this is byte-identical to what the author typed.
            copyText(code.textContent).then(function () {
                label.textContent = copied;
                button.setAttribute('data-copied', '');

                window.clearTimeout(timer);

                timer = window.setTimeout(function () {
                    label.textContent = original;
                    button.removeAttribute('data-copied');
                }, RESET_AFTER);
            }).catch(function () {
                /* Nothing useful to say to the visitor; the button simply does not respond. */
            });
        });
    }

    function init() {
        var buttons = document.querySelectorAll('[data-kody-copy]');

        for (var i = 0; i < buttons.length; i++) {
            wire(buttons[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Blocks added after load — a filtered listing, an infinite scroll — get wired on demand.
    window.kodyInitCopyButtons = init;
})();
