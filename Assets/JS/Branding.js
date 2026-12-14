/*
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 */
(function () {
    'use strict';

    function ratio(first, second) {
        var lighter = Math.max(first, second);
        var darker = Math.min(first, second);
        return (lighter + 0.05) / (darker + 0.05);
    }

    function contrast(hex) {
        var color = hex.replace('#', '');
        if (color.length !== 6) {
            return '#ffffff';
        }

        function channel(offset) {
            var value = parseInt(color.substr(offset, 2), 16) / 255;
            return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
        }

        var luminance = 0.2126 * channel(0) + 0.7152 * channel(2) + 0.0722 * channel(4);
        return ratio(luminance, 1) >= ratio(luminance, 0) ? '#ffffff' : '#111111';
    }

    function rgb(hex) {
        var color = hex.replace('#', '');
        if (color.length !== 6) {
            return '13, 110, 253';
        }

        return [
            parseInt(color.substr(0, 2), 16),
            parseInt(color.substr(2, 2), 16),
            parseInt(color.substr(4, 2), 16)
        ].join(', ');
    }

    function buildPreview() {
        var colorInput = document.querySelector('input[name="mc_color"]');
        if (!colorInput) {
            return;
        }

        var nameInput = document.querySelector('input[name="mc_display_name"]');
        var labelInput = document.querySelector('input[name="mc_label"]');
        var preview = document.createElement('div');
        preview.className = 'mc-branding-preview mt-3';
        preview.innerHTML =
            '<div class="mc-branding-preview-bar">' +
            '<span class="mc-branding-preview-avatar">A</span>' +
            '<span class="mc-branding-preview-name"></span>' +
            '</div>' +
            '<div class="mc-branding-preview-body"></div>';
        colorInput.closest('.row, .form-group, .col, div').appendChild(preview);

        function update() {
            var color = colorInput.value || '#0d6efd';
            var text = contrast(color);
            var bar = preview.querySelector('.mc-branding-preview-bar');
            var avatar = preview.querySelector('.mc-branding-preview-avatar');
            var name = preview.querySelector('.mc-branding-preview-name');
            var body = preview.querySelector('.mc-branding-preview-body');
            var label = (labelInput && labelInput.value) || 'Company';
            var display = (nameInput && nameInput.value) || label;

            bar.style.backgroundColor = color;
            bar.style.color = text;
            avatar.style.backgroundColor = 'rgba(255, 255, 255, .25)';
            avatar.style.color = text;
            avatar.textContent = label.substr(0, 1).toUpperCase();
            name.textContent = display;
            body.textContent = '--bs-primary: ' + color + '; --bs-primary-rgb: ' + rgb(color) +
                '; text: ' + text;
        }

        colorInput.addEventListener('input', update);
        colorInput.addEventListener('change', update);
        if (nameInput) {
            nameInput.addEventListener('input', update);
        }
        if (labelInput) {
            labelInput.addEventListener('input', update);
        }
        update();
    }

    document.addEventListener('DOMContentLoaded', buildPreview);
})();
