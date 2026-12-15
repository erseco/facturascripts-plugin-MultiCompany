/*
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 */
(function () {
    'use strict';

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
