(function () {
    'use strict';
    // Leave Tab and Shift+Tab for keyboard navigation, including in JSON fields.
    document.querySelectorAll('[data-indent]').forEach(function (field) {
        field.addEventListener('keydown', function (event) {
            if (event.key !== ']' || !(event.ctrlKey || event.metaKey)) return;
            event.preventDefault();
            field.setRangeText('    ', field.selectionStart, field.selectionStart, 'end');
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    const source = document.getElementById('na-script-source');
    if (!source || !window.ace) return;
    const surface = document.getElementById('editor_install');
    const toggle = document.getElementById('na-editor-toggle');
    const editor = window.ace.edit(surface);
    editor.setTheme('ace/theme/chrome');
    editor.getSession().setMode('ace/mode/sh');
    editor.getSession().setUseWrapMode(true);
    editor.setShowPrintMargin(false);
    editor.textInput.getElement().setAttribute('aria-label', 'Install script editor');
    editor.setValue(source.value, -1);
    editor.on('change', function () { source.value = editor.getValue(); });
    function activate(enabled) {
        surface.hidden = !enabled;
        source.hidden = enabled;
        toggle.textContent = enabled ? 'Use plain text' : 'Use code editor';
        if (enabled) {
            editor.setValue(source.value, -1);
            editor.resize();
        }
    }
    toggle.hidden = false;
    toggle.addEventListener('click', function () {
        activate(!source.hidden);
        if (source.hidden) editor.focus();
        else source.focus();
    });
    editor.commands.addCommand({
        name: 'leaveEditor',
        bindKey: { win: 'Esc', mac: 'Esc' },
        exec: function () { toggle.focus(); }
    });
    activate(true);
})();
