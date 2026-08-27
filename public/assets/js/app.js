/* ==========================================================================
   HostFlow front-end helpers.
   Vanilla ES2015+, no build step, no dependencies. Progressive enhancement:
   every feature here is optional - the app works with JS disabled because all
   actions are real form posts.
   ========================================================================== */
(function () {
    'use strict';

    var HF = window.HostFlow || {};
    window.HostFlow = HF;

    // ---------------------------------------------------------------------
    // Toasts
    // ---------------------------------------------------------------------
    HF.toast = function (message, type, timeout) {
        var host = document.querySelector('.toasts');
        if (!host) {
            host = document.createElement('div');
            host.className = 'toasts';
            document.body.appendChild(host);
        }

        var el = document.createElement('div');
        el.className = 'toast toast--' + (type || 'info');
        el.setAttribute('role', 'status');

        var text = document.createElement('div');
        text.textContent = message;
        el.appendChild(text);

        var close = document.createElement('button');
        close.className = 'toast__close';
        close.type = 'button';
        close.setAttribute('aria-label', 'Dismiss');
        close.innerHTML = '&times;';
        close.addEventListener('click', function () { el.remove(); });
        el.appendChild(close);

        host.appendChild(el);
        window.setTimeout(function () { el.remove(); }, timeout || 6000);
    };

    // ---------------------------------------------------------------------
    // Modals: [data-modal-open="id"] / [data-modal-close]
    // ---------------------------------------------------------------------
    function openModal(id) {
        var modal = document.getElementById(id);
        if (!modal) { return; }
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        var focusable = modal.querySelector('input, select, textarea, button');
        if (focusable) { focusable.focus(); }
    }

    function closeModal(modal) {
        if (!modal) { return; }
        modal.classList.remove('is-open');
        document.body.style.overflow = '';
    }

    HF.openModal = openModal;

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-modal-open]');
        if (opener) {
            event.preventDefault();
            var id = opener.getAttribute('data-modal-open');
            openModal(id);

            // Copy data-set-* attributes into matching fields in the modal,
            // which is how list rows prefill their edit modal.
            var modal = document.getElementById(id);
            if (modal) {
                Array.prototype.forEach.call(opener.attributes, function (attr) {
                    if (attr.name.indexOf('data-set-') !== 0) { return; }
                    var field = modal.querySelector('[name="' + attr.name.slice(9) + '"]');
                    if (!field) { return; }
                    if (field.type === 'checkbox') {
                        field.checked = attr.value === '1' || attr.value === 'true';
                    } else {
                        field.value = attr.value;
                    }
                });
                var title = modal.querySelector('[data-modal-title]');
                if (title && opener.getAttribute('data-modal-heading')) {
                    title.textContent = opener.getAttribute('data-modal-heading');
                }
            }
            return;
        }

        if (event.target.closest('[data-modal-close]') || event.target.classList.contains('modal__mask')) {
            closeModal(event.target.closest('.modal'));
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            var open = document.querySelector('.modal.is-open');
            if (open) { closeModal(open); }
        }
    });

    // ---------------------------------------------------------------------
    // Confirmations for destructive actions
    // ---------------------------------------------------------------------
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var message = form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            return;
        }

        // Loading state, but only for non-file forms so uploads stay usable.
        var submit = form.querySelector('[type="submit"]');
        if (submit && !form.hasAttribute('data-no-spinner')) {
            window.setTimeout(function () { submit.classList.add('is-loading'); }, 40);
            // Failsafe: re-enable if the page has not navigated.
            window.setTimeout(function () { submit.classList.remove('is-loading'); }, 12000);
        }
    });

    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-confirm]');
        if (link && !window.confirm(link.getAttribute('data-confirm'))) {
            event.preventDefault();
        }
    });

    // ---------------------------------------------------------------------
    // Sidebar / nav toggles
    // ---------------------------------------------------------------------
    var burger = document.querySelector('[data-sidebar-toggle]');
    var sidebar = document.querySelector('.sidebar');
    var backdrop = document.querySelector('.backdrop');

    if (burger && sidebar) {
        burger.addEventListener('click', function () {
            sidebar.classList.toggle('is-open');
            if (backdrop) { backdrop.classList.toggle('is-open'); }
        });
    }
    if (backdrop && sidebar) {
        backdrop.addEventListener('click', function () {
            sidebar.classList.remove('is-open');
            backdrop.classList.remove('is-open');
        });
    }

    var siteBurger = document.querySelector('[data-nav-toggle]');
    if (siteBurger) {
        siteBurger.addEventListener('click', function () {
            var nav = document.querySelector('.site-nav');
            if (nav) { nav.classList.toggle('is-open'); }
        });
    }

    // ---------------------------------------------------------------------
    // Copy to clipboard
    // ---------------------------------------------------------------------
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-copy]');
        if (!trigger) { return; }
        event.preventDefault();

        var value = trigger.getAttribute('data-copy');
        if (!value) {
            var target = document.querySelector(trigger.getAttribute('data-copy-target'));
            value = target ? (target.value || target.textContent) : '';
        }
        if (!value) { return; }

        var done = function () { HF.toast('Copied to clipboard.', 'success', 2500); };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(value).then(done, function () { fallbackCopy(value, done); });
        } else {
            fallbackCopy(value, done);
        }
    });

    function fallbackCopy(value, done) {
        var area = document.createElement('textarea');
        area.value = value;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
        area.remove();
    }

    // ---------------------------------------------------------------------
    // Reveal a stored credential via JSON endpoint
    // ---------------------------------------------------------------------
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-reveal-url]');
        if (!trigger) { return; }
        event.preventDefault();

        var target = document.querySelector(trigger.getAttribute('data-reveal-target'));
        if (!target) { return; }

        trigger.classList.add('is-loading');

        fetch(trigger.getAttribute('data-reveal-url'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': HF.csrf || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ _token: HF.csrf || '' })
        })
            .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
            .then(function (result) {
                trigger.classList.remove('is-loading');
                if (result.ok && result.data.password) {
                    target.textContent = result.data.password;
                    target.closest('.secret').classList.remove('hidden');
                    trigger.remove();
                } else {
                    HF.toast(result.data.message || 'The password could not be revealed.', 'error');
                }
            })
            .catch(function () {
                trigger.classList.remove('is-loading');
                HF.toast('Network error. Please try again.', 'error');
            });
    });

    // ---------------------------------------------------------------------
    // Auto-submitting gateway hand-off form
    // ---------------------------------------------------------------------
    var autoForm = document.querySelector('form[data-autosubmit]');
    if (autoForm) {
        window.setTimeout(function () { autoForm.submit(); }, 600);
    }

    // ---------------------------------------------------------------------
    // Tiny canvas charts (line + doughnut). No chart library needed.
    // ---------------------------------------------------------------------
    function drawLine(canvas) {
        var series;
        try { series = JSON.parse(canvas.getAttribute('data-series') || '[]'); } catch (e) { return; }
        if (!series.length) { return; }

        var ratio = window.devicePixelRatio || 1;
        var width = canvas.clientWidth || 600;
        var height = canvas.clientHeight || 200;
        canvas.width = width * ratio;
        canvas.height = height * ratio;

        var ctx = canvas.getContext('2d');
        ctx.scale(ratio, ratio);
        ctx.clearRect(0, 0, width, height);

        var padding = { top: 14, right: 10, bottom: 22, left: 44 };
        var plotW = width - padding.left - padding.right;
        var plotH = height - padding.top - padding.bottom;

        var values = series.map(function (point) { return Number(point.v) || 0; });
        var max = Math.max.apply(null, values);
        if (max <= 0) { max = 1; }
        max = max * 1.15;

        // Grid + y labels
        ctx.strokeStyle = '#e2e8f0';
        ctx.fillStyle = '#94a3b8';
        ctx.font = '10px system-ui, sans-serif';
        ctx.lineWidth = 1;
        for (var g = 0; g <= 3; g++) {
            var y = padding.top + (plotH / 3) * g;
            ctx.beginPath();
            ctx.moveTo(padding.left, y);
            ctx.lineTo(padding.left + plotW, y);
            ctx.stroke();
            var label = Math.round(max - (max / 3) * g);
            ctx.textAlign = 'right';
            ctx.fillText(String(label), padding.left - 6, y + 3);
        }

        var stepX = series.length > 1 ? plotW / (series.length - 1) : 0;
        var pointAt = function (index) {
            return {
                x: padding.left + stepX * index,
                y: padding.top + plotH - (values[index] / max) * plotH
            };
        };

        // Area fill
        var gradient = ctx.createLinearGradient(0, padding.top, 0, padding.top + plotH);
        gradient.addColorStop(0, 'rgba(79,70,229,.22)');
        gradient.addColorStop(1, 'rgba(79,70,229,0)');
        ctx.beginPath();
        ctx.moveTo(padding.left, padding.top + plotH);
        series.forEach(function (_, index) {
            var p = pointAt(index);
            ctx.lineTo(p.x, p.y);
        });
        ctx.lineTo(padding.left + plotW, padding.top + plotH);
        ctx.closePath();
        ctx.fillStyle = gradient;
        ctx.fill();

        // Line
        ctx.beginPath();
        series.forEach(function (_, index) {
            var p = pointAt(index);
            if (index === 0) { ctx.moveTo(p.x, p.y); } else { ctx.lineTo(p.x, p.y); }
        });
        ctx.strokeStyle = '#4f46e5';
        ctx.lineWidth = 2;
        ctx.stroke();

        // First / middle / last x labels only, so it stays readable on mobile.
        ctx.fillStyle = '#94a3b8';
        ctx.textAlign = 'center';
        [0, Math.floor(series.length / 2), series.length - 1].forEach(function (index) {
            if (index < 0 || index >= series.length) { return; }
            var p = pointAt(index);
            ctx.fillText(String(series[index].l || ''), p.x, height - 7);
        });
    }

    function drawDoughnut(canvas) {
        var series;
        try { series = JSON.parse(canvas.getAttribute('data-series') || '[]'); } catch (e) { return; }
        if (!series.length) { return; }

        var ratio = window.devicePixelRatio || 1;
        var size = Math.min(canvas.clientWidth || 200, canvas.clientHeight || 200);
        canvas.width = size * ratio;
        canvas.height = size * ratio;

        var ctx = canvas.getContext('2d');
        ctx.scale(ratio, ratio);
        ctx.clearRect(0, 0, size, size);

        var total = series.reduce(function (sum, item) { return sum + (Number(item.v) || 0); }, 0);
        if (total <= 0) { return; }

        var palette = ['#4f46e5', '#0ea5e9', '#059669', '#d97706', '#db2777', '#7c3aed', '#64748b'];
        var cx = size / 2;
        var cy = size / 2;
        var radius = size / 2 - 6;
        var start = -Math.PI / 2;

        series.forEach(function (item, index) {
            var slice = ((Number(item.v) || 0) / total) * Math.PI * 2;
            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.arc(cx, cy, radius, start, start + slice);
            ctx.closePath();
            ctx.fillStyle = palette[index % palette.length];
            ctx.fill();
            start += slice;
        });

        // Punch the hole.
        ctx.beginPath();
        ctx.arc(cx, cy, radius * 0.58, 0, Math.PI * 2);
        ctx.fillStyle = '#fff';
        ctx.fill();
    }

    function renderCharts() {
        document.querySelectorAll('canvas[data-chart="line"]').forEach(drawLine);
        document.querySelectorAll('canvas[data-chart="doughnut"]').forEach(drawDoughnut);
    }

    renderCharts();

    var resizeTimer;
    window.addEventListener('resize', function () {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(renderCharts, 180);
    });

    // ---------------------------------------------------------------------
    // Domain field tidy-up on the order form
    // ---------------------------------------------------------------------
    document.addEventListener('blur', function (event) {
        var field = event.target;
        if (!field.matches || !field.matches('[data-domain-field]')) { return; }
        var value = (field.value || '').trim().toLowerCase();
        value = value.replace(/^https?:\/\//, '').replace(/^www\./, '').split('/')[0];
        field.value = value;
    }, true);
})();
