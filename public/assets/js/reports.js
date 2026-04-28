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
        if (!document.body || document.body.getAttribute('data-page') !== 'reports') {
            return;
        }

        var links = Array.prototype.slice.call(document.querySelectorAll('.js-export-link'));
        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                var href = String(link.getAttribute('href') || '');
                var isPdf = href.indexOf('format=pdf') !== -1;
                var isAiInsight = href.indexOf('type=ai_insights') !== -1;
                var prompt;
                if (isPdf) {
                    prompt = isAiInsight
                        ? 'Open print-friendly AI Insights PDF report view?'
                        : 'Open print-friendly PDF report view?';
                } else {
                    prompt = isAiInsight
                        ? 'Download AI Insights CSV export now?'
                        : 'Download this CSV export now?';
                }

                event.preventDefault();
                confirmAction(prompt, function () {
                    if (isPdf) {
                        window.open(href, '_blank');
                        return;
                    }
                    window.location.href = href;
                });
            });
        });
    });
})();
