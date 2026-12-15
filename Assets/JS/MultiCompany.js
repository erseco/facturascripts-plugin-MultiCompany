/*
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 */
(function () {
    'use strict';

    const context = document.currentScript.dataset.context;
    if (context) {
        const nativeFetch = window.fetch;
        window.fetch = function (resource, options) {
            const request = new Request(resource, options);
            if (request.method === 'POST' && new URL(request.url).origin === location.origin) {
                request.headers.set('X-MultiCompany-Context', context);
            }
            return nativeFetch.call(this, request);
        };
        const open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url, ...args) {
            open.call(this, method, url, ...args);
            if (method.toUpperCase() === 'POST' && new URL(url, document.baseURI).origin === location.origin) {
                this.setRequestHeader('X-MultiCompany-Context', context);
            }
        };
        document.addEventListener('formdata', function (event) {
            const form = event.target;
            if (form.method === 'post' && new URL(form.getAttribute('action') || location.href, document.baseURI).origin === location.origin &&
                !event.formData.has('multicompany_context')) {
                event.formData.append('multicompany_context', context);
            }
        }, true);
    }

    var dirty = false;

    function markDirty() {
        dirty = true;
    }

    document.addEventListener('input', markDirty, true);
    document.addEventListener('change', markDirty, true);

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.classList.contains('mc-switch-form')) {
            return;
        }

        if (dirty) {
            var message = (window.mcTranslations && window.mcTranslations.confirmSwitch) ||
                'You have unsaved changes. Switch company anyway?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        }
    }, true);
})();
