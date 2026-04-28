(function () {
    'use strict';

    function toggleGate(selectNode, contentNode) {
        var hasSelection = !!(selectNode && String(selectNode.value || '').trim() !== '');
        contentNode.hidden = !hasSelection;
        contentNode.disabled = !hasSelection;
    }

    document.addEventListener('DOMContentLoaded', function () {
        var forms = document.querySelectorAll('form[data-eval-gate-select]');
        if (!forms.length) {
            return;
        }

        forms.forEach(function (form) {
            var selectId = form.getAttribute('data-eval-gate-select');
            var selectNode = selectId ? document.getElementById(selectId) : null;
            var contentNode = form.querySelector('[data-eval-gate-content]');
            if (!selectNode || !contentNode) {
                return;
            }

            toggleGate(selectNode, contentNode);
            selectNode.addEventListener('change', function () {
                toggleGate(selectNode, contentNode);
            });
        });
    });
})();