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
        var boxes = seatForm.querySelectorAll('input[name="seat_ids[]"]');
        var outSeats = seatForm.querySelector('[data-selected-seats]');
        var outTotal = seatForm.querySelector('[data-total]');
        var outPerSeat = seatForm.querySelector('[data-per-seat]');
        var outHeaderFare = document.querySelector('[data-seat-fare]');
        var outHint = seatForm.querySelector('[data-segment-hint]');
        var defaultHint = outHint ? outHint.textContent : '';
        var selBoard = document.getElementById('boarding_point');
        var selDrop = document.getElementById('dropping_point');
        var submit = seatForm.querySelector('[data-submit]');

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
            var formattedSeat = 'Rs. ' + fare.toLocaleString('en-IN');
            if (outPerSeat) { outPerSeat.textContent = formattedSeat; }
            if (outHeaderFare) { outHeaderFare.textContent = formattedSeat; }
            outSeats.textContent = chosen.length ? chosen.join(', ') : 'None selected';
            outTotal.textContent = 'Rs. ' + (chosen.length * fare).toLocaleString('en-IN');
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
        };
        boxes.forEach(function (b) { b.addEventListener('change', function () { update(b); }); });
        if (selBoard) { selBoard.addEventListener('change', function () { update(null); }); }
        if (selDrop) { selDrop.addEventListener('change', function () { update(null); }); }
        update(null);
    }

    // Confirmation prompts for destructive actions
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('submit', function (ev) {
            if (!window.confirm(el.getAttribute('data-confirm'))) { ev.preventDefault(); }
        });
    });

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

    // Interactive Rental Service Modal + Live Cost Estimator + AJAX Submit
    var rentalModal = document.getElementById('rentalModal');
    if (rentalModal) {
        var rVehicle = document.getElementById('r_vehicle');
        var rDays = document.getElementById('r_days');
        var rEst = document.getElementById('r_estimate');
        var activeRate = 0;

        function updateRentalEstimate() {
            var d = Math.max(1, parseInt(rDays.value, 10) || 1);
            rEst.textContent = 'NPR ' + (d * activeRate).toLocaleString('en-IN');
        }
        function closeRentalModal() {
            rentalModal.hidden = true;
            document.body.style.overflow = '';
        }

        document.querySelectorAll('[data-open-rental]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                rVehicle.value = btn.getAttribute('data-vehicle') || '';
                activeRate = parseInt(btn.getAttribute('data-rate'), 10) || 0;
                rDays.value = 1;
                updateRentalEstimate();
                rentalModal.hidden = false;
                document.body.style.overflow = 'hidden';
            });
        });
        if (rDays) { rDays.addEventListener('input', updateRentalEstimate); }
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
