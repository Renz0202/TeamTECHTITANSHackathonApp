(function () {
    'use strict';

    function confirmAction(message, onYes) {
        if (window.alertify && typeof window.alertify.confirm === 'function') {
            window.alertify.confirm(message, onYes);
            return;
        }

        if (window.confirm(message) && typeof onYes === 'function') {
            onYes();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.body || document.body.getAttribute('data-page') !== 'system-settings') {
            return;
        }

        var links = Array.prototype.slice.call(document.querySelectorAll('.js-settings-action'));
        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                var action = String(link.getAttribute('data-action') || '');
                var prompt = action === 'process'
                    ? 'Process all pending reminders now?'
                    : 'Queue reminders based on current evaluation status?';

                event.preventDefault();
                confirmAction(prompt, function () {
                    window.location.href = link.href;
                });
            });
        });
    });
})();
