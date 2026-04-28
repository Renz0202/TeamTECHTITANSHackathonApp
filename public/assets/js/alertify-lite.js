(function () {
    'use strict';

    if (window.alertify) {
        return;
    }

    var STYLE_ID = 'grc-alertify-style';
    var ROOT_ID = 'grc-alertify-root';
    var TOASTS_ID = 'grc-alertify-toasts';
    var CONFIRM_ID = 'grc-alertify-confirm';
    var activeConfirm = null;

    function ensureStyle() {
        if (document.getElementById(STYLE_ID)) {
            return;
        }

        var style = document.createElement('style');
        style.id = STYLE_ID;
        style.textContent = '' +
            '.grc-alertify-root{position:fixed;inset:0;pointer-events:none;z-index:9999;font-family:Arial,\"Helvetica Neue\",Helvetica,sans-serif;}' +
            '.grc-alertify-toasts{position:fixed;right:16px;top:16px;display:grid;gap:10px;max-width:min(92vw,360px);}' +
            '.grc-alertify-toast{pointer-events:auto;padding:10px 12px;border-radius:10px;border:1px solid #d8e2ef;background:#fff;box-shadow:0 12px 26px rgba(0,0,0,.15);color:#1f2a37;font-size:14px;line-height:1.35;opacity:0;transform:translateY(-6px);transition:opacity .2s ease,transform .2s ease;}' +
            '.grc-alertify-toast.show{opacity:1;transform:translateY(0);}' +
            '.grc-alertify-toast.success{border-color:#b8e2c9;background:#ecf9f1;color:#1f5f3e;}' +
            '.grc-alertify-toast.error{border-color:#efc4cd;background:#fff1f3;color:#8f0c25;}' +
            '.grc-alertify-toast.message{border-color:#d8e2ef;background:#f7faff;color:#213247;}' +
            '.grc-alertify-overlay{position:fixed;inset:0;background:rgba(5,12,20,.52);display:none;align-items:center;justify-content:center;padding:16px;pointer-events:auto;}' +
            '.grc-alertify-overlay.open{display:flex;}' +
            '.grc-alertify-dialog{width:min(92vw,420px);background:#fff;border:1px solid #d8e2ef;border-radius:14px;box-shadow:0 18px 40px rgba(8,18,28,.34);overflow:hidden;}' +
            '.grc-alertify-head{padding:11px 13px;color:#fff;background:linear-gradient(130deg,#8f0c25,#b10f2e 58%,#6f091d);font-size:15px;font-weight:700;}' +
            '.grc-alertify-body{padding:14px 13px;color:#213247;font-size:14px;line-height:1.4;}' +
            '.grc-alertify-actions{display:flex;gap:8px;justify-content:flex-end;padding:0 13px 13px;}' +
            '.grc-alertify-btn{min-height:36px;padding:6px 12px;border-radius:8px;border:1px solid #d2dbe8;font-weight:700;cursor:pointer;}' +
            '.grc-alertify-btn.cancel{background:#fff;color:#2b3c53;}' +
            '.grc-alertify-btn.ok{border-color:#8f0c25;background:linear-gradient(130deg,#8f0c25,#b10f2e 58%,#6f091d);color:#fff;}';
        document.head.appendChild(style);
    }

    function ensureRoot() {
        var root = document.getElementById(ROOT_ID);
        if (root) {
            return root;
        }

        root = document.createElement('div');
        root.id = ROOT_ID;
        root.className = 'grc-alertify-root';
        root.innerHTML = '' +
            '<div id="' + TOASTS_ID + '" class="grc-alertify-toasts" aria-live="polite" aria-atomic="true"></div>' +
            '<div id="' + CONFIRM_ID + '" class="grc-alertify-overlay" role="dialog" aria-modal="true" aria-hidden="true">' +
            '  <div class="grc-alertify-dialog">' +
            '    <div class="grc-alertify-head">Please Confirm</div>' +
            '    <div class="grc-alertify-body"></div>' +
            '    <div class="grc-alertify-actions">' +
            '      <button type="button" class="grc-alertify-btn cancel">Cancel</button>' +
            '      <button type="button" class="grc-alertify-btn ok">OK</button>' +
            '    </div>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(root);
        return root;
    }

    function toast(type, message, timeout) {
        ensureStyle();
        ensureRoot();

        var toasts = document.getElementById(TOASTS_ID);
        if (!toasts) {
            return;
        }

        var node = document.createElement('div');
        node.className = 'grc-alertify-toast ' + type;
        node.textContent = String(message || '');
        toasts.appendChild(node);

        requestAnimationFrame(function () {
            node.classList.add('show');
        });

        var life = typeof timeout === 'number' ? timeout : 2600;
        window.setTimeout(function () {
            node.classList.remove('show');
            window.setTimeout(function () {
                if (node.parentNode) {
                    node.parentNode.removeChild(node);
                }
            }, 220);
        }, life);
    }

    function runConfirm(message, onOk, onCancel) {
        ensureStyle();
        ensureRoot();

        var overlay = document.getElementById(CONFIRM_ID);
        if (!overlay) {
            if (window.confirm(String(message || 'Are you sure?'))) {
                if (typeof onOk === 'function') {
                    onOk();
                }
            } else if (typeof onCancel === 'function') {
                onCancel();
            }
            return;
        }

        var body = overlay.querySelector('.grc-alertify-body');
        var okBtn = overlay.querySelector('.grc-alertify-btn.ok');
        var cancelBtn = overlay.querySelector('.grc-alertify-btn.cancel');
        if (!body || !okBtn || !cancelBtn) {
            return;
        }

        if (activeConfirm) {
            activeConfirm();
            activeConfirm = null;
        }

        body.textContent = String(message || 'Are you sure?');
        overlay.classList.add('open');
        overlay.setAttribute('aria-hidden', 'false');

        function close() {
            overlay.classList.remove('open');
            overlay.setAttribute('aria-hidden', 'true');
            okBtn.removeEventListener('click', onOkClick);
            cancelBtn.removeEventListener('click', onCancelClick);
            overlay.removeEventListener('click', onOverlayClick);
            document.removeEventListener('keydown', onKeyDown);
            activeConfirm = null;
        }

        function onOkClick() {
            close();
            if (typeof onOk === 'function') {
                onOk();
            }
        }

        function onCancelClick() {
            close();
            if (typeof onCancel === 'function') {
                onCancel();
            }
        }

        function onOverlayClick(event) {
            if (event.target === overlay) {
                onCancelClick();
            }
        }

        function onKeyDown(event) {
            if (event.key === 'Escape') {
                onCancelClick();
            }
        }

        activeConfirm = close;
        okBtn.addEventListener('click', onOkClick);
        cancelBtn.addEventListener('click', onCancelClick);
        overlay.addEventListener('click', onOverlayClick);
        document.addEventListener('keydown', onKeyDown);
        okBtn.focus();
    }

    window.alertify = {
        success: function (message) { toast('success', message, 2600); },
        error: function (message) { toast('error', message, 3200); },
        message: function (message) { toast('message', message, 2400); },
        alert: function (message, onOk) { runConfirm(message, onOk); },
        confirm: function (message, onOk, onCancel) { runConfirm(message, onOk, onCancel); }
    };
})();
