(function () {
    'use strict';

    function setupAiInsightsModal() {
        var modal = document.getElementById('aiInsightModal');
        var content = document.getElementById('aiInsightModalContent');
        var closeButton = document.getElementById('closeAiInsightModal');
        var openPageLink = document.getElementById('openAiInsightPage');
        var titleNode = document.getElementById('aiInsightModalTitle');
        var subtitleNode = document.getElementById('aiInsightModalSubtitle');
        var triggerLinks = Array.prototype.slice.call(document.querySelectorAll('.js-ai-insight-view'));

        if (!modal || !content || !closeButton || !openPageLink || !titleNode || !subtitleNode || triggerLinks.length === 0) {
            return;
        }

        var lastFocusedNode = null;

        function setLoadingState() {
            content.innerHTML = '<p class="muted">Loading insight...</p>';
        }

        function setHeading(link) {
            var title = String(link.getAttribute('data-title') || 'Insight Details').trim();
            titleNode.textContent = title === '' ? 'Insight Details' : title;
            subtitleNode.textContent = 'Generated AI insight preview';
            openPageLink.href = link.href;
        }

        function openModal() {
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            modal.classList.add('show');
            document.body.classList.add('ai-insight-modal-open');
            closeButton.focus();
        }

        function closeModal() {
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden', 'true');
            modal.hidden = true;
            document.body.classList.remove('ai-insight-modal-open');
            content.innerHTML = '';
            if (lastFocusedNode && typeof lastFocusedNode.focus === 'function') {
                lastFocusedNode.focus();
            }
        }

        function fallbackNavigate(link) {
            window.location.href = link.href;
        }

        triggerLinks.forEach(function (link) {
            link.addEventListener('click', function (event) {
                var fragmentUrl = String(link.getAttribute('data-fragment-url') || '').trim();
                if (fragmentUrl === '') {
                    return;
                }

                event.preventDefault();
                lastFocusedNode = link;
                setHeading(link);
                setLoadingState();
                openModal();

                window.fetch(fragmentUrl, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).then(function (response) {
                    if (!response.ok) {
                        throw new Error('Request failed');
                    }
                    return response.text();
                }).then(function (html) {
                    content.innerHTML = html;
                }).catch(function () {
                    closeModal();
                    fallbackNavigate(link);
                });
            });
        });

        closeButton.addEventListener('click', closeModal);

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('show')) {
                event.preventDefault();
                closeModal();
            }
        });
    }

    if (document.body && document.body.getAttribute('data-page') === 'ai-insights') {
        setupAiInsightsModal();
    }
})();
