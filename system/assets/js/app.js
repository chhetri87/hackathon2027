(function () {
    'use strict';

    // Mobile navigation toggle
    var toggle = document.querySelector('[data-nav-toggle]');
    var nav = document.querySelector('[data-nav]');
    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Seat selection: live summary and max-seat limit. The server re-validates everything.
    var seatForm = document.querySelector('[data-seat-form]');
    if (seatForm) {
        var fare = parseFloat(seatForm.getAttribute('data-fare')) || 0;
        var max = parseInt(seatForm.getAttribute('data-max'), 10) || 6;
        var boxes = seatForm.querySelectorAll('input[name="seat_ids[]"]');
        var outSeats = seatForm.querySelector('[data-selected-seats]');
        var outTotal = seatForm.querySelector('[data-total]');
        var submit = seatForm.querySelector('[data-submit]');

        var update = function (changed) {
            var chosen = [];
            boxes.forEach(function (b) { if (b.checked) { chosen.push(b.getAttribute('data-label')); } });
            if (chosen.length > max && changed) {
                changed.checked = false;
                chosen.pop();
                alert('You can request at most ' + max + ' seats in one booking.');
            }
            outSeats.textContent = chosen.length ? chosen.join(', ') : 'None selected';
            outTotal.textContent = 'Rs. ' + (chosen.length * fare).toLocaleString('en-IN');
            if (submit) { submit.disabled = chosen.length === 0; }
        };
        boxes.forEach(function (b) { b.addEventListener('change', function () { update(b); }); });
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
})();
