/*
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 */
(function () {
    'use strict';

    var dirty = false;

    function tagForm(form) {
        if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') {
            return;
        }
        if (typeof window.mcContextCompany !== 'number' || form.querySelector('input[name="multicompany_context"]')) {
            return;
        }

        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'multicompany_context';
        input.value = String(window.mcContextCompany);
        form.appendChild(input);
    }

    function tagForms() {
        Array.prototype.forEach.call(document.forms, tagForm);
    }

    document.addEventListener('DOMContentLoaded', tagForms);

    document.addEventListener('submit', function (event) {
        tagForm(event.target);
    }, true);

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
