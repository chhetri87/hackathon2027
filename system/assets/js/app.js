(function () {
    'use strict';

    // Sticky glass navbar background on scroll
    var landingHeader = document.querySelector('.site-header.landing-header');
    if (landingHeader) {
        var syncHeader = function () {
            landingHeader.classList.toggle('scrolled', window.scrollY > 18);
        };
        window.addEventListener('scroll', syncHeader, { passive: true });
        syncHeader();
    }

    // Mobile navigation toggle
    var toggle = document.querySelector('[data-nav-toggle]');
    var nav = document.querySelector('[data-nav]');
    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Dashboard sidebar toggle (collapse on desktop, drawer on mobile)
    var sideToggle = document.querySelector('[data-side-toggle]');
    var sidebar = document.querySelector('[data-sidebar]');
    var appShell = document.querySelector('.app-shell');
    if (sideToggle && sidebar) {
        if (appShell && window.innerWidth > 900 && localStorage.getItem('gg_side_collapsed') === '1') {
            appShell.classList.add('sidebar-collapsed');
        }
        sideToggle.addEventListener('click', function () {
            if (window.innerWidth <= 900) {
                var open = sidebar.classList.toggle('open');
                sideToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            } else if (appShell) {
                var collapsed = appShell.classList.toggle('sidebar-collapsed');
                sideToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                try { localStorage.setItem('gg_side_collapsed', collapsed ? '1' : '0'); } catch (e) {}
            }
        });
        document.addEventListener('click', function (ev) {
            if (window.innerWidth <= 900 && sidebar.classList.contains('open') && !sidebar.contains(ev.target) && !sideToggle.contains(ev.target)) {
                sidebar.classList.remove('open');
                sideToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // Seat selection + dynamic Boarding/Dropping fare calculation. Server re-validates everything.
    var seatForm = document.querySelector('[data-seat-form]');
    if (seatForm) {
        var fullFare = parseFloat(seatForm.getAttribute('data-full-fare') || seatForm.getAttribute('data-fare')) || 0;
        var fare = parseFloat(seatForm.getAttribute('data-fare')) || fullFare;
        var totalMins = Math.max(1, parseFloat(seatForm.getAttribute('data-total-mins')) || 60);
        var stopMins = {};
        var points = [];
        try { stopMins = JSON.parse(seatForm.getAttribute('data-stop-mins') || '{}'); } catch (e) {}
        try { points = JSON.parse(seatForm.getAttribute('data-points') || '[]'); } catch (e) {}

        var max = parseInt(seatForm.getAttribute('data-max'), 10) || 6;
        var promos = [];
        var usedPromos = [];
        try { promos = JSON.parse(seatForm.getAttribute('data-promos') || '[]'); } catch (e) {}
        try { usedPromos = JSON.parse(seatForm.getAttribute('data-used-promos') || '[]'); } catch (e) {}

        var boxes = seatForm.querySelectorAll('input[name="seat_ids[]"]');
        var outSeats = seatForm.querySelector('[data-selected-seats]');
        var outSubtotalRow = seatForm.querySelector('[data-subtotal-row]');
        var outSubtotal = seatForm.querySelector('[data-subtotal]');
        var outDiscountRow = seatForm.querySelector('[data-discount-row]');
        var outDiscount = seatForm.querySelector('[data-discount]');
        var outDiscountTag = seatForm.querySelector('[data-discount-tag]');
        var outTotal = seatForm.querySelector('[data-total]');
        var outPerSeat = seatForm.querySelector('[data-per-seat]');
        var outHeaderFare = document.querySelector('[data-seat-fare]');
        var outHint = seatForm.querySelector('[data-segment-hint]');
        var defaultHint = outHint ? outHint.textContent : '';
        var selBoard = document.getElementById('boarding_point');
        var selDrop = document.getElementById('dropping_point');
        var timelineList = document.querySelector('[data-route-timeline]');
        var submit = seatForm.querySelector('[data-submit]');

        function syncTimeline() {
            if (!timelineList || !selBoard || !selDrop) return;
            var bVal = selBoard.value;
            var dVal = selDrop.value;
            var iB = points.indexOf(bVal);
            var iD = points.indexOf(dVal);
            timelineList.querySelectorAll('li[data-stop-name]').forEach(function (li) {
                var nm = li.getAttribute('data-stop-name') || '';
                var idx = points.indexOf(nm);
                li.classList.remove('tl-board', 'tl-drop', 'tl-active', 'tl-outside');
                var slot = li.querySelector('.tl-badge-slot');
                if (slot) slot.innerHTML = '';

                if (idx === iB && iB >= 0) {
                    li.classList.add('tl-board');
                    if (slot) slot.innerHTML = '<span class="tl-pill tl-pill-board">Boarding</span>';
                } else if (idx === iD && iD >= 0) {
                    li.classList.add('tl-drop');
                    if (slot) slot.innerHTML = '<span class="tl-pill tl-pill-drop">Drop-off</span>';
                } else if (iB >= 0 && iD > iB && idx > iB && idx < iD) {
                    li.classList.add('tl-active');
                } else if (iB >= 0 && iD > iB) {
                    li.classList.add('tl-outside');
                }
            });
        }

        var promoInput = document.getElementById('promo_code_input');
        var promoHidden = document.getElementById('promo_code_hidden');
        var promoApplyBtn = document.getElementById('promo_apply_btn');
        var promoRemoveBtn = document.getElementById('promo_remove_btn');
        var promoMsg = document.getElementById('promo_msg');
        var promoChips = seatForm.querySelectorAll('[data-promo-chip]');
        var appliedCode = '';

        function computeSegmentFare() {
            if (!selBoard || !selDrop || points.length < 2) { return { fare: fullFare, valid: true }; }
            var iB = points.indexOf(selBoard.value);
            var iD = points.indexOf(selDrop.value);
            if (iB < 0 || iD <= iB) { return { fare: fullFare, valid: false }; }
            if (iB === 0 && iD === points.length - 1) { return { fare: fullFare, valid: true }; }
            var tA = stopMins[selBoard.value] || 0;
            var tB = stopMins[selDrop.value] || totalMins;
            var ratio = Math.max(0.25, Math.min(1, (tB - tA) / totalMins));
            var calc = Math.round((fullFare * ratio) / 10) * 10;
            return { fare: Math.min(fullFare, Math.max(50, calc)), valid: true };
        }

        function evalPromo(code, subtotal) {
            var c = (code || '').trim().toUpperCase();
            if (!c) return { ok: true, code: '', title: '', discount: 0, finalTotal: subtotal, msg: '' };
            var found = null;
            for (var i = 0; i < promos.length; i++) {
                if ((promos[i].code || '').toUpperCase() === c) { found = promos[i]; break; }
            }
            if (!found) {
                return { ok: false, code: '', title: '', discount: 0, finalTotal: subtotal, msg: 'Invalid or expired promo code "' + c + '".' };
            }
            if (usedPromos.indexOf(found.code.toUpperCase()) !== -1) {
                return { ok: false, code: '', title: found.title, discount: 0, finalTotal: subtotal, msg: 'You have already used promo code "' + found.code + '". Each promo code can only be used once per passenger.' };
            }
            if (subtotal <= 0) {
                return { ok: false, code: '', title: found.title, discount: 0, finalTotal: 0, msg: 'Select at least 1 seat first to apply ' + found.code + '.' };
            }
            var minFare = parseFloat(found.min_fare) || 0;
            if (subtotal < minFare) {
                var need = Math.ceil(minFare - subtotal);
                return { ok: false, code: '', title: found.title, discount: 0, finalTotal: subtotal, msg: found.code + ' requires min Rs. ' + minFare.toLocaleString('en-IN') + ' (add Rs. ' + need.toLocaleString('en-IN') + ' more).' };
            }
            var disc = 0;
            if (found.discount_type === 'percent') {
                disc = Math.round(subtotal * (parseFloat(found.discount_value) / 100));
                var maxD = parseFloat(found.max_discount) || 0;
                if (maxD > 0) disc = Math.min(disc, maxD);
            } else {
                disc = Math.round(parseFloat(found.discount_value) || 0);
            }
            disc = Math.min(disc, Math.max(0, subtotal - 10));
            var finalT = Math.max(10, subtotal - disc);
            return {
                ok: true,
                code: found.code,
                title: found.title,
                discount: disc,
                finalTotal: finalT,
                msg: found.code + ' applied (' + found.title + ') — You save Rs. ' + disc.toLocaleString('en-IN') + '!'
            };
        }

        var update = function (changed) {
            var chosen = [];
            boxes.forEach(function (b) { if (b.checked) { chosen.push(b.getAttribute('data-label')); } });
            if (chosen.length > max && changed) {
                changed.checked = false;
                chosen.pop();
                alert('You can request at most ' + max + ' seats in one booking.');
            }
            var seg = computeSegmentFare();
            fare = seg.fare;
            var subtotal = chosen.length * fare;
            var formattedSeat = 'Rs. ' + fare.toLocaleString('en-IN');
            if (outPerSeat) { outPerSeat.textContent = formattedSeat; }
            if (outHeaderFare) { outHeaderFare.textContent = formattedSeat; }
            outSeats.textContent = chosen.length ? chosen.join(', ') : 'None selected';

            var pr = evalPromo(appliedCode, subtotal);
            if (appliedCode) {
                if (promoMsg) {
                    promoMsg.textContent = pr.msg;
                    promoMsg.style.color = pr.ok ? '#15803d' : '#b91c1c';
                    promoMsg.style.display = 'block';
                }
                if (promoHidden) { promoHidden.value = pr.ok ? pr.code : ''; }
                if (promoRemoveBtn) { promoRemoveBtn.style.display = 'inline-flex'; }
            } else {
                if (promoMsg) { promoMsg.textContent = ''; promoMsg.style.display = 'none'; }
                if (promoHidden) { promoHidden.value = ''; }
                if (promoRemoveBtn) { promoRemoveBtn.style.display = 'none'; }
            }

            if (outSubtotalRow && outSubtotal) {
                outSubtotalRow.style.display = (pr.ok && pr.discount > 0) ? '' : 'none';
                outSubtotal.textContent = 'Rs. ' + subtotal.toLocaleString('en-IN');
            }
            if (outDiscountRow && outDiscount) {
                outDiscountRow.style.display = (pr.ok && pr.discount > 0) ? '' : 'none';
                outDiscount.textContent = '- Rs. ' + pr.discount.toLocaleString('en-IN');
                if (outDiscountTag) { outDiscountTag.textContent = pr.code; }
            }
            outTotal.textContent = 'Rs. ' + (pr.ok ? pr.finalTotal : subtotal).toLocaleString('en-IN');

            promoChips.forEach(function (ch) {
                var c = (ch.getAttribute('data-promo-chip') || '').toUpperCase();
                ch.classList.toggle('is-active', !!appliedCode && appliedCode === c && pr.ok);
            });

            if (outHint) {
                if (!seg.valid) {
                    outHint.textContent = 'Dropping point must be after the boarding point.';
                    outHint.style.color = 'var(--bad)';
                } else {
                    outHint.textContent = defaultHint;
                    outHint.style.color = '';
                }
            }
            if (submit) { submit.disabled = chosen.length === 0 || !seg.valid; }
            syncTimeline();
        };

        if (promoApplyBtn && promoInput) {
            promoApplyBtn.addEventListener('click', function () {
                appliedCode = promoInput.value.trim().toUpperCase();
                promoInput.value = appliedCode;
                update(null);
            });
            promoInput.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    appliedCode = promoInput.value.trim().toUpperCase();
                    promoInput.value = appliedCode;
                    update(null);
                }
            });
        }
        if (promoRemoveBtn) {
            promoRemoveBtn.addEventListener('click', function () {
                appliedCode = '';
                if (promoInput) promoInput.value = '';
                update(null);
            });
        }
        promoChips.forEach(function (ch) {
            ch.addEventListener('click', function () {
                var c = (ch.getAttribute('data-promo-chip') || '').toUpperCase();
                appliedCode = c;
                if (promoInput) promoInput.value = c;
                update(null);
            });
        });

        boxes.forEach(function (b) { b.addEventListener('change', function () { update(b); }); });
        if (selBoard) { selBoard.addEventListener('change', function () { update(null); }); }
        if (selDrop) { selDrop.addEventListener('change', function () { update(null); }); }
        update(null);
    }

    // Global Gantabya Custom Confirmation Modal (replaces native browser "localhost says" popups)
    var ggConfirmModalEl = null;
    var ggConfirmCallback = null;

    function ensureConfirmModal() {
        if (ggConfirmModalEl) { return ggConfirmModalEl; }
        var style = document.createElement('style');
        style.textContent =
            '.gg-cfm-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.52);backdrop-filter:blur(4px);display:none;align-items:center;justify-content:center;padding:18px;z-index:9999;animation:ggCfmFade .16s ease}' +
            '.gg-cfm-backdrop.open{display:flex}' +
            '@keyframes ggCfmFade{from{opacity:0}to{opacity:1}}' +
            '.gg-cfm-box{background:#fff;width:100%;max-width:400px;border-radius:20px;padding:26px 24px 22px;text-align:center;box-shadow:0 24px 60px rgba(15,23,42,.24);border:1px solid #e2ece6;position:relative;animation:ggCfmPop .18s ease}' +
            '@keyframes ggCfmPop{from{opacity:0;transform:scale(.95) translateY(6px)}to{opacity:1;transform:scale(1) translateY(0)}}' +
            '.gg-cfm-ic{width:54px;height:54px;border-radius:50%;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;font-size:1.35rem;background:#fef2f2;color:#dc2626;border:1px solid #fecaca}' +
            '.gg-cfm-ic.info{background:#eef8f3;color:#0f5c42;border-color:#bbf7d0}' +
            '.gg-cfm-title{margin:0 0 8px;font-size:1.12rem;font-weight:800;color:#0f172a}' +
            '.gg-cfm-msg{margin:0 0 22px;font-size:.92rem;color:#475569;line-height:1.5}' +
            '.gg-cfm-actions{display:flex;gap:10px;justify-content:center}' +
            '.gg-cfm-btn{flex:1;padding:10px 16px;border-radius:12px;font-weight:700;font-size:.9rem;cursor:pointer;border:1px solid #cbd5e1;background:#fff;color:#334155;transition:all .15s ease}' +
            '.gg-cfm-btn:hover{background:#f8fafc;border-color:#94a3b8}' +
            '.gg-cfm-btn-ok{background:#dc2626;border-color:#dc2626;color:#fff;box-shadow:0 6px 16px rgba(220,38,38,.22)}' +
            '.gg-cfm-btn-ok:hover{background:#b91c1c;border-color:#b91c1c}' +
            '.gg-cfm-btn-ok.info{background:#0f5c42;border-color:#0f5c42;box-shadow:0 6px 16px rgba(15,92,66,.22)}' +
            '.gg-cfm-btn-ok.info:hover{background:#0b4632;border-color:#0b4632}';
        document.head.appendChild(style);

        var bd = document.createElement('div');
        bd.className = 'gg-cfm-backdrop';
        bd.setAttribute('role', 'dialog');
        bd.setAttribute('aria-modal', 'true');
        bd.innerHTML =
            '<div class="gg-cfm-box">' +
                '<div class="gg-cfm-ic"><i class="fa-solid fa-triangle-exclamation"></i></div>' +
                '<h3 class="gg-cfm-title">Confirm Action</h3>' +
                '<p class="gg-cfm-msg"></p>' +
                '<div class="gg-cfm-actions">' +
                    '<button type="button" class="gg-cfm-btn" data-cfm-cancel>Cancel</button>' +
                    '<button type="button" class="gg-cfm-btn gg-cfm-btn-ok" data-cfm-ok>Yes, Continue</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(bd);

        function closeCfm() {
            bd.classList.remove('open');
            ggConfirmCallback = null;
        }
        bd.querySelector('[data-cfm-cancel]').addEventListener('click', closeCfm);
        bd.addEventListener('click', function (ev) {
            if (ev.target === bd) { closeCfm(); }
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && bd.classList.contains('open')) { closeCfm(); }
        });
        bd.querySelector('[data-cfm-ok]').addEventListener('click', function () {
            var cb = ggConfirmCallback;
            closeCfm();
            if (typeof cb === 'function') { cb(); }
        });

        ggConfirmModalEl = bd;
        return bd;
    }

    function openConfirmModal(message, onConfirm, opts) {
        var bd = ensureConfirmModal();
        opts = opts || {};
        var lower = (message || '').toLowerCase();
        var isDanger = opts.danger !== undefined
            ? !!opts.danger
            : /(delete|remove|cancel|clear|suspend|revoke|block|reject|permanently)/.test(lower);
        var ic = bd.querySelector('.gg-cfm-ic');
        var titleEl = bd.querySelector('.gg-cfm-title');
        var msgEl = bd.querySelector('.gg-cfm-msg');
        var okBtn = bd.querySelector('[data-cfm-ok]');

        ic.className = 'gg-cfm-ic' + (isDanger ? '' : ' info');
        ic.innerHTML = isDanger
            ? '<i class="fa-solid fa-triangle-exclamation"></i>'
            : '<i class="fa-solid fa-circle-question"></i>';
        titleEl.textContent = opts.title || (isDanger ? 'Please Confirm' : 'Confirm Action');
        msgEl.textContent = message || 'Are you sure you want to continue?';
        okBtn.className = 'gg-cfm-btn gg-cfm-btn-ok' + (isDanger ? '' : ' info');
        okBtn.textContent = opts.okText || (isDanger ? 'Yes, Proceed' : 'Confirm');
        ggConfirmCallback = onConfirm;
        bd.classList.add('open');
        setTimeout(function () { okBtn.focus(); }, 20);
    }
    window.ggConfirm = openConfirmModal;

    // Confirmation prompts for destructive actions using custom Gantabya modal
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (form.dataset.ggConfirmed === '1') {
                form.dataset.ggConfirmed = '';
                return;
            }
            ev.preventDefault();
            var submitter = ev.submitter || null;
            openConfirmModal(form.getAttribute('data-confirm'), function () {
                form.dataset.ggConfirmed = '1';
                if (submitter && submitter.name) {
                    var hid = document.createElement('input');
                    hid.type = 'hidden';
                    hid.name = submitter.name;
                    hid.value = submitter.value;
                    form.appendChild(hid);
                }
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            });
        });
    });

    // Notification chime sound (Web Audio API — zero external dependencies)
    var ggAudioCtx = null;
    function getAudioCtx() {
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) { return null; }
        if (!ggAudioCtx) {
            try { ggAudioCtx = new AC(); } catch (e) { return null; }
        }
        if (ggAudioCtx.state === 'suspended') {
            ggAudioCtx.resume().catch(function () {});
        }
        return ggAudioCtx;
    }

    function playNotificationSound(tone) {
        var ctx = getAudioCtx();
        if (!ctx) { return; }
        try {
            var now = ctx.currentTime;
            var notes = (tone === 'err' || tone === 'warn')
                ? [{ f: 523.25, t: 0, d: 0.14 }, { f: 392.00, t: 0.11, d: 0.22 }]
                : [{ f: 880.00, t: 0, d: 0.13 }, { f: 1174.66, t: 0.10, d: 0.26 }];
            notes.forEach(function (n) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(n.f, now + n.t);
                gain.gain.setValueAtTime(0.0001, now + n.t);
                gain.gain.exponentialRampToValueAtTime(0.14, now + n.t + 0.018);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + n.t + n.d);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + n.t);
                osc.stop(now + n.t + n.d + 0.02);
            });
        } catch (e) {}
    }
    window.ggPlayNotificationSound = playNotificationSound;

    // Unlock AudioContext on first user interaction for browsers with autoplay policies
    var pendingSoundTone = null;
    function unlockAudio() {
        var ctx = getAudioCtx();
        if (ctx && pendingSoundTone) {
            var t = pendingSoundTone;
            pendingSoundTone = null;
            playNotificationSound(t);
        }
    }
    ['click', 'keydown', 'touchstart'].forEach(function (evName) {
        document.addEventListener(evName, unlockAudio, { once: true, passive: true });
    });

    // Play chime when unread notification bell count increases
    var bellCountEl = document.querySelector('.bell-count');
    var currentUnread = bellCountEl ? (parseInt(bellCountEl.textContent, 10) || 0) : 0;
    try {
        var prevUnread = parseInt(sessionStorage.getItem('gg_last_unread') || '0', 10) || 0;
        if (currentUnread > prevUnread) {
            var ctxNow = getAudioCtx();
            if (ctxNow && ctxNow.state === 'running') {
                playNotificationSound('info');
            } else {
                pendingSoundTone = 'info';
            }
        }
        sessionStorage.setItem('gg_last_unread', String(currentUnread));
    } catch (e) {}

    // Print buttons
    document.querySelectorAll('[data-print]').forEach(function (b) {
        b.addEventListener('click', function () { window.print(); });
    });

    // Show / hide password eye toggle
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
            if (!input) { return; }
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
        });
    });

    // Swap From <-> To location inputs
    document.querySelectorAll('[data-swap-from]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var fromEl = document.getElementById(btn.getAttribute('data-swap-from'));
            var toEl = document.getElementById(btn.getAttribute('data-swap-to'));
            if (!fromEl || !toEl) { return; }
            var tmp = fromEl.value;
            fromEl.value = toEl.value;
            toEl.value = tmp;
            btn.classList.toggle('swapped');
        });
    });

    // Toast popup notification helper (stacks in bottom-right)
    function showToast(type, title, message) {
        var stack = document.querySelector('.gg-toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'gg-toast-stack';
            document.body.appendChild(stack);
        }
        var tone = type === 'error' ? 'err' : (type === 'warn' ? 'warn' : (type === 'info' ? 'info' : 'ok'));
        var icon = tone === 'err' ? '!' : (tone === 'warn' ? '!' : (tone === 'info' ? 'i' : '✓'));
        var el = document.createElement('div');
        el.className = 'gg-toast gg-toast-' + tone;
        el.setAttribute('role', 'status');
        el.innerHTML =
            '<div class="gg-toast-ic">' + icon + '</div>' +
            '<div class="gg-toast-body"><strong></strong><span></span></div>' +
            '<button type="button" class="gg-toast-close" aria-label="Close">&times;</button>';
        el.querySelector('strong').textContent = title;
        el.querySelector('span').textContent = message;
        stack.appendChild(el);
        requestAnimationFrame(function () { el.classList.add('show'); });
        var ctxCheck = getAudioCtx();
        if (ctxCheck && ctxCheck.state === 'running') {
            playNotificationSound(tone);
        } else {
            pendingSoundTone = tone;
        }
        var timer = setTimeout(function () { dismiss(); }, 5000);
        function dismiss() {
            clearTimeout(timer);
            el.classList.remove('show');
            setTimeout(function () { if (el.parentNode) { el.remove(); } }, 260);
        }
        el.querySelector('.gg-toast-close').addEventListener('click', dismiss);
    }

    // Show server-side flash messages (login, logout, bookings, etc.) as bottom-right popups
    document.querySelectorAll('[data-flash-msg]').forEach(function (node) {
        var t = node.getAttribute('data-flash-type') || 'info';
        var msg = node.getAttribute('data-flash-msg') || '';
        var titles = { success: 'Success', error: 'Error', warn: 'Notice', info: 'Info' };
        if (msg) { showToast(t, titles[t] || 'Notice', msg); }
    });

    // Contact form AJAX submit with popup notification
    document.querySelectorAll('[data-contact-form]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.fetch) { return; }
            ev.preventDefault();
            var btn = form.querySelector('button[type="submit"]');
            var orig = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.textContent = 'Sending...'; }

            fetch(form.getAttribute('action') || window.location.href, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (res) {
                return res.json().then(function (data) { return { ok: res.ok && data.ok, data: data }; });
            }).then(function (r) {
                if (r.ok) {
                    form.reset();
                    showToast('ok', 'Message Sent!', r.data.message || 'Your message has been delivered to SuperAdmin.');
                } else {
                    showToast('error', 'Could not send', (r.data && r.data.error) || 'Please check the form fields.');
                }
            }).catch(function () {
                showToast('error', 'Network error', 'Please try again.');
            }).finally(function () {
                if (btn) { btn.disabled = false; btn.innerHTML = orig; }
            });
        });
    });

    // Interactive category filter pills (Rental Service & Offers)
    document.querySelectorAll('[data-filter-group]').forEach(function (group) {
        var targetName = group.getAttribute('data-filter-group');
        var list = document.querySelector('[data-filter-list="' + targetName + '"]');
        if (!list) { return; }
        var buttons = group.querySelectorAll('[data-filter]');
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var cat = btn.getAttribute('data-filter');
                buttons.forEach(function (b) { b.classList.toggle('active', b === btn); });
                list.querySelectorAll('[data-cat]').forEach(function (card) {
                    var match = cat === 'all' || card.getAttribute('data-cat') === cat;
                    card.style.display = match ? '' : 'none';
                });
            });
        });
    });

    // Interactive Rental Service Modal + Live Cost Estimator + Promo Code + AJAX Submit
    var rentalModal = document.getElementById('rentalModal');
    if (rentalModal) {
        var rVehicle = document.getElementById('r_vehicle');
        var rDays = document.getElementById('r_days');
        var rHours = document.getElementById('r_hours');
        var rEst = document.getElementById('r_estimate');
        var rDiscLine = document.getElementById('r_discount_line');
        var rPromoInp = document.getElementById('r_promo_input');
        var rPromoHid = document.getElementById('r_promo_hidden');
        var rPromoApply = document.getElementById('r_promo_apply');
        var rPromoRemove = document.getElementById('r_promo_remove');
        var rPromoMsg = document.getElementById('r_promo_msg');
        var rFormEl = rentalModal.querySelector('[data-rental-form]');
        var rentalPromos = [];
        var rentalUsedPromos = [];
        try { rentalPromos = JSON.parse((rFormEl && rFormEl.getAttribute('data-rental-promos')) || '[]'); } catch (e) {}
        try { rentalUsedPromos = JSON.parse((rFormEl && rFormEl.getAttribute('data-used-promos')) || '[]'); } catch (e) {}

        var activeRate = 0;
        var activeRateHr = 0;
        var activeSelfRate = 0;
        var activeSelfRateHr = 0;
        var activeOpId = 0;
        var appliedRentalPromo = '';
        var radDriverEl = document.getElementById('r_opt_driver');
        var radSelfEl = document.getElementById('r_opt_self');
        var driverPriceTag = document.getElementById('r_driver_price_tag');
        var selfPriceTag = document.getElementById('r_self_price_tag');

        function evalRentalPromo(code, subtotal) {
            var c = (code || '').trim().toUpperCase();
            if (!c) return { ok: true, code: '', discount: 0, finalTotal: subtotal, msg: '' };
            var found = null;
            for (var i = 0; i < rentalPromos.length; i++) {
                if ((rentalPromos[i].code || '').toUpperCase() === c) { found = rentalPromos[i]; break; }
            }
            if (!found) {
                return { ok: false, code: '', discount: 0, finalTotal: subtotal, msg: 'Invalid or expired promo code "' + c + '".' };
            }
            if (found.operator_id && activeOpId && parseInt(found.operator_id, 10) !== activeOpId) {
                return { ok: false, code: '', discount: 0, finalTotal: subtotal, msg: found.code + ' is not valid for this Yatayat operator.' };
            }
            if (rentalUsedPromos.indexOf(found.code.toUpperCase()) !== -1) {
                return { ok: false, code: '', discount: 0, finalTotal: subtotal, msg: 'You have already used promo code "' + found.code + '". Each promo code can only be used once per passenger.' };
            }
            var minFare = parseFloat(found.min_fare) || 0;
            if (subtotal < minFare) {
                return { ok: false, code: '', discount: 0, finalTotal: subtotal, msg: found.code + ' requires min NPR ' + minFare.toLocaleString('en-IN') + '.' };
            }
            var disc = 0;
            if (found.discount_type === 'percent') {
                disc = Math.round(subtotal * (parseFloat(found.discount_value) / 100));
                var maxD = parseFloat(found.max_discount) || 0;
                if (maxD > 0) disc = Math.min(disc, maxD);
            } else {
                disc = Math.round(parseFloat(found.discount_value) || 0);
            }
            disc = Math.min(disc, Math.max(0, subtotal - 10));
            return {
                ok: true,
                code: found.code,
                discount: disc,
                finalTotal: Math.max(10, subtotal - disc),
                msg: found.code + ' applied — You save NPR ' + disc.toLocaleString('en-IN') + '!'
            };
        }

        function updateRentalEstimate() {
            var d = Math.max(0, parseInt(rDays ? rDays.value : '0', 10) || 0);
            var h = Math.max(0, parseInt(rHours ? rHours.value : '0', 10) || 0);
            var isSelf = !!(radSelfEl && radSelfEl.checked);
            var dayRate = isSelf ? (activeSelfRate || Math.round(activeRate * 0.8)) : activeRate;
            var hrRate = isSelf ? (activeSelfRateHr || Math.round(dayRate / 8)) : (activeRateHr || Math.round(activeRate / 8));
            var subtotal = d * dayRate + h * hrRate;
            var pr = evalRentalPromo(appliedRentalPromo, subtotal);

            if (appliedRentalPromo) {
                if (rPromoMsg) {
                    rPromoMsg.textContent = pr.msg;
                    rPromoMsg.style.color = pr.ok ? '#15803d' : '#b91c1c';
                    rPromoMsg.style.display = 'block';
                }
                if (rPromoHid) rPromoHid.value = pr.ok ? pr.code : '';
                if (rPromoRemove) rPromoRemove.style.display = 'inline-flex';
            } else {
                if (rPromoMsg) { rPromoMsg.textContent = ''; rPromoMsg.style.display = 'none'; }
                if (rPromoHid) rPromoHid.value = '';
                if (rPromoRemove) rPromoRemove.style.display = 'none';
            }

            if (rDiscLine) {
                if (pr.ok && pr.discount > 0) {
                    rDiscLine.textContent = 'Subtotal NPR ' + subtotal.toLocaleString('en-IN') + ' · Promo ' + pr.code + ' (-NPR ' + pr.discount.toLocaleString('en-IN') + ')';
                    rDiscLine.style.display = 'block';
                } else {
                    rDiscLine.style.display = 'none';
                }
            }
            if (rEst) {
                rEst.textContent = 'NPR ' + (pr.ok ? pr.finalTotal : subtotal).toLocaleString('en-IN');
            }
        }
        function closeRentalModal() {
            rentalModal.hidden = true;
            document.body.style.overflow = '';
        }

        if (rPromoApply && rPromoInp) {
            rPromoApply.addEventListener('click', function () {
                appliedRentalPromo = rPromoInp.value.trim().toUpperCase();
                rPromoInp.value = appliedRentalPromo;
                updateRentalEstimate();
            });
            rPromoInp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    appliedRentalPromo = rPromoInp.value.trim().toUpperCase();
                    rPromoInp.value = appliedRentalPromo;
                    updateRentalEstimate();
                }
            });
        }
        if (rPromoRemove) {
            rPromoRemove.addEventListener('click', function () {
                appliedRentalPromo = '';
                if (rPromoInp) rPromoInp.value = '';
                updateRentalEstimate();
            });
        }

        document.querySelectorAll('[data-open-rental]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                rVehicle.value = btn.getAttribute('data-vehicle') || '';
                activeOpId = parseInt(btn.getAttribute('data-operator-id') || '0', 10) || 0;
                appliedRentalPromo = '';
                if (rPromoInp) rPromoInp.value = '';
                if (rPromoHid) rPromoHid.value = '';
                var rIdEl = document.getElementById('r_rental_id');
                if (rIdEl) { rIdEl.value = btn.getAttribute('data-rental-id') || '0'; }
                var opNote = document.getElementById('r_op_note');
                var opName = btn.getAttribute('data-operator-name') || '';
                if (opNote) {
                    if (opName) {
                        opNote.innerHTML = '<i class="fa-solid fa-bus"></i> Request will be sent directly to <strong>' + opName.replace(/</g, '&lt;') + '</strong>.';
                        opNote.style.display = 'block';
                    } else {
                        opNote.style.display = 'none';
                    }
                }
                var dOpt = btn.getAttribute('data-drive-opt') || 'with_driver';
                var radDriver = document.getElementById('r_opt_driver');
                var radSelf   = document.getElementById('r_opt_self');
                var lblDriver = document.getElementById('r_opt_driver_lbl');
                var lblSelf   = document.getElementById('r_opt_self_lbl');
                if (radDriver && radSelf) {
                    radDriver.disabled = false;
                    radSelf.disabled = false;
                    if (lblDriver) lblDriver.style.opacity = '1';
                    if (lblSelf) lblSelf.style.opacity = '1';
                    if (dOpt === 'self_drive') {
                        radSelf.checked = true;
                    } else {
                        radDriver.checked = true;
                    }
                }
                activeRate = parseInt(btn.getAttribute('data-rate'), 10) || 0;
                activeRateHr = parseInt(btn.getAttribute('data-rate-hr'), 10) || Math.round(activeRate / 8);
                activeSelfRate = parseInt(btn.getAttribute('data-self-rate'), 10) || Math.max(500, Math.round((activeRate * 0.8) / 50) * 50);
                activeSelfRateHr = parseInt(btn.getAttribute('data-self-rate-hr'), 10) || Math.round(activeSelfRate / 8);
                if (driverPriceTag) {
                    driverPriceTag.textContent = 'NPR ' + activeRate.toLocaleString('en-IN') + '/day · ' + activeRateHr.toLocaleString('en-IN') + '/hr';
                }
                if (selfPriceTag) {
                    selfPriceTag.textContent = 'NPR ' + activeSelfRate.toLocaleString('en-IN') + '/day · ' + activeSelfRateHr.toLocaleString('en-IN') + '/hr';
                }
                if (rDays) rDays.value = 1;
                if (rHours) rHours.value = 0;
                updateRentalEstimate();
                rentalModal.hidden = false;
                document.body.style.overflow = 'hidden';
            });
        });
        if (rDays) { rDays.addEventListener('input', updateRentalEstimate); }
        if (rHours) { rHours.addEventListener('input', updateRentalEstimate); }
        if (radDriverEl) { radDriverEl.addEventListener('change', updateRentalEstimate); }
        if (radSelfEl) { radSelfEl.addEventListener('change', updateRentalEstimate); }
        rentalModal.querySelectorAll('[data-close-modal]').forEach(function (el) {
            el.addEventListener('click', closeRentalModal);
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !rentalModal.hidden) { closeRentalModal(); }
        });

        var rForm = rentalModal.querySelector('[data-rental-form]');
        if (rForm) {
            rForm.addEventListener('submit', function (ev) {
                if (!window.fetch) { return; }
                ev.preventDefault();
                var btn = rForm.querySelector('button[type="submit"]');
                var orig = btn ? btn.innerHTML : '';
                if (btn) { btn.disabled = true; btn.textContent = 'Submitting...'; }
                fetch(rForm.getAttribute('action'), {
                    method: 'POST',
                    body: new FormData(rForm),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (res) {
                    return res.json().then(function (data) { return { ok: res.ok && data.ok, data: data }; });
                }).then(function (r) {
                    if (r.ok) {
                        if (r.data && r.data.redirect_url) {
                            window.location.href = r.data.redirect_url;
                            return;
                        }
                        rForm.reset();
                        closeRentalModal();
                        showToast('ok', 'Rental Request Sent!', r.data.message || 'Our team will contact you soon.');
                    } else {
                        showToast('error', 'Check Details', (r.data && r.data.error) || 'Please verify all fields.');
                    }
                }).catch(function () {
                    showToast('error', 'Network error', 'Please try again.');
                }).finally(function () {
                    if (btn) { btn.disabled = false; btn.innerHTML = orig; }
                });
            });
        }
    }

    // Interactive Offers: Copy Code + Live Savings Calculator
    document.querySelectorAll('[data-copy-code]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var code = btn.getAttribute('data-copy-code');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).catch(function () {});
            }
            var orig = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
            showToast('ok', 'Code Copied!', 'Promo code ' + code + ' copied to clipboard.');
            setTimeout(function () { btn.innerHTML = orig; }, 1800);
        });
    });

    var calcBox = document.querySelector('[data-offer-calc]');
    if (calcBox) {
        var cFare = document.getElementById('calc_fare');
        var cSeats = document.getElementById('calc_seats');
        var cPromo = document.getElementById('calc_promo');
        var cFinal = document.getElementById('calc_final');
        var cSaved = document.getElementById('calc_saved');

        function recalc() {
            var fare = Math.max(0, parseFloat(cFare.value) || 0);
            var seats = Math.max(1, parseInt(cSeats.value, 10) || 1);
            var sub = fare * seats;
            var opt = cPromo.options[cPromo.selectedIndex];
            var type = opt ? opt.getAttribute('data-type') : 'percent';
            var val = opt ? parseFloat(opt.getAttribute('data-val')) || 0 : 0;
            var disc = type === 'percent' ? Math.round(sub * (val / 100)) : Math.min(sub, val);
            var total = Math.max(0, sub - disc);
            cFinal.textContent = 'NPR ' + total.toLocaleString('en-IN');
            cSaved.textContent = 'You save NPR ' + disc.toLocaleString('en-IN') + ' (from NPR ' + sub.toLocaleString('en-IN') + ')';
        }
        [cFare, cSeats, cPromo].forEach(function (el) {
            if (el) { el.addEventListener('input', recalc); el.addEventListener('change', recalc); }
        });
        document.querySelectorAll('[data-apply-promo]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                cPromo.value = btn.getAttribute('data-apply-promo');
                recalc();
                calcBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                showToast('info', 'Offer Applied', 'Testing ' + cPromo.value + ' in the calculator.');
            });
        });
        recalc();
    }

    // Pretty single-file picker filename display
    document.querySelectorAll('[data-pretty-file]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var lbl = document.querySelector('[data-file-name="' + inp.id + '"]');
            var box = lbl ? lbl.closest('.file-picker-box') : null;
            if (inp.files && inp.files.length > 0) {
                if (lbl) { lbl.textContent = inp.files[0].name; }
                if (box) { box.classList.add('has-file'); }
            }
        });
    });

    // Multi-photo bus uploader: pick 1 photo -> preview + "Add More Photo" (up to max)
    document.querySelectorAll('[data-bus-uploader]').forEach(function (wrap) {
        var max = parseInt(wrap.getAttribute('data-max'), 10) || 5;
        var mainInput = wrap.querySelector('#bus_photos');
        var picker = wrap.querySelector('[data-bus-picker]');
        var addBtn = wrap.querySelector('[data-add-photo]');
        var addLbl = wrap.querySelector('[data-add-label]');
        var previewBox = wrap.querySelector('[data-photo-previews]');
        var files = [];

        function sync() {
            if (window.DataTransfer && mainInput) {
                var dt = new DataTransfer();
                files.forEach(function (f) { dt.items.add(f); });
                mainInput.files = dt.files;
            }
            previewBox.innerHTML = '';
            files.forEach(function (f, idx) {
                var tile = document.createElement('div');
                tile.className = 'photo-thumb';
                var img = document.createElement('img');
                img.src = URL.createObjectURL(f);
                img.alt = f.name;
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.innerHTML = '&times;';
                rm.title = 'Remove photo';
                rm.addEventListener('click', function () {
                    files.splice(idx, 1);
                    sync();
                });
                tile.appendChild(img);
                tile.appendChild(rm);
                previewBox.appendChild(tile);
            });
            if (files.length >= max) {
                addBtn.style.display = 'none';
            } else {
                addBtn.style.display = '';
                addLbl.textContent = files.length > 0
                    ? '+ Add More Photo (' + files.length + '/' + max + ')'
                    : 'Upload Bus Photo';
            }
        }

        addBtn.addEventListener('click', function () {
            if (files.length < max) { picker.click(); }
        });
        picker.addEventListener('change', function () {
            if (!picker.files) { return; }
            Array.prototype.forEach.call(picker.files, function (f) {
                if (files.length < max) { files.push(f); }
            });
            picker.value = '';
            sync();
        });
    });
})();
