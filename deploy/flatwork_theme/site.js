'use strict';

/* Flatwork theme (hgd1-cypht): a click anywhere on a message row opens the
 * message, as a click on its subject does (Cypht's own navigation). Links,
 * checkboxes and selected text keep working; Ctrl/Cmd or the middle button
 * opens it in a new tab. Bundled into site.js by Cypht's build. */
(function () {
    function rowLink(e) {
        var target = e.target;
        if (!target.closest) {
            return null;
        }
        var row = target.closest('.message_table tbody tr');
        if (!row || target.closest('a, button, input, label, select, .checkbox_cell, .dropdown-menu')) {
            return null;
        }
        if (window.getSelection && String(window.getSelection())) {
            return null;
        }
        return row.querySelector('.subject a[href]');
    }
    document.addEventListener('click', function (e) {
        var link = rowLink(e);
        if (!link) {
            return;
        }
        if (e.ctrlKey || e.metaKey || e.shiftKey) {
            window.open(link.href, '_blank', 'noopener');
            return;
        }
        link.click();
    });
    document.addEventListener('auxclick', function (e) {
        var link = e.button === 1 ? rowLink(e) : null;
        if (link) {
            window.open(link.href, '_blank', 'noopener');
        }
    });
})();
