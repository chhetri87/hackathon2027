<?php
require_once __DIR__ . '/includes/bootstrap.php';

$offers = [
    [
        'cat' => 'first', 'code' => 'GANTABYA10', 'badge' => '10% OFF', 'type' => 'percent', 'value' => 10,
        'title' => 'First Rural Route Discount',
        'desc'  => 'Save 10% on your very first bus booking across Dhading, Gorkha, Pokhara and rural routes.',
        'valid' => 'Valid for new passengers · Demo offer',
        'icon'  => 'fa-ticket', 'tone' => 'emerald',
    ],
    [
        'cat' => 'student', 'code' => 'STUDENT15', 'badge' => '15% OFF', 'type' => 'percent', 'value' => 15,
        'title' => 'Student & Senior Citizen Concession',
        'desc'  => 'Show your valid student or senior citizen ID card to the conductor when boarding to enjoy 15% off.',
        'valid' => 'ID verification at boarding · Demo offer',
        'icon'  => 'fa-graduation-cap', 'tone' => 'sky',
    ],
    [
        'cat' => 'group', 'code' => 'GROUP200', 'badge' => 'NPR 200 OFF', 'type' => 'flat', 'value' => 200,
        'title' => 'Family & Group Booking Bonus',
        'desc'  => 'Travelling together? Get flat NPR 200 off when reserving 3 or more seats in a single request.',
        'valid' => 'Min. 3 seats per booking · Demo offer',
        'icon'  => 'fa-users', 'tone' => 'amber',
    ],
    [
        'cat' => 'festive', 'code' => 'FESTIVE20', 'badge' => '20% OFF', 'type' => 'percent', 'value' => 20,
        'title' => 'Early-Bird Festive Travel Pass',
        'desc'  => 'Book at least 5 days ahead during Dashain, Tihar, or Lhosar seasons and save up to 20%.',
        'valid' => 'Early-bird advance bookings · Demo offer',
        'icon'  => 'fa-gift', 'tone' => 'purple',
    ],
    [
        'cat' => 'rental', 'code' => 'RENTAL500', 'badge' => 'NPR 500 OFF', 'type' => 'flat', 'value' => 500,
        'title' => 'Full-Day Jeep & Bus Charter Deal',
        'desc'  => 'Mention this code in your rental request notes to save NPR 500 on any 2+ day vehicle charter.',
        'valid' => 'Applies to Rental Service · Demo offer',
        'icon'  => 'fa-van-shuttle', 'tone' => 'emerald',
    ],
    [
        'cat' => 'group', 'code' => 'RETURN100', 'badge' => 'NPR 100 OFF', 'type' => 'flat', 'value' => 100,
        'title' => 'Round-Trip Return Saver',
        'desc'  => 'Save NPR 100 on your return journey when travelling back with the same Yatayat operator.',
        'valid' => 'Same operator round-trip · Demo offer',
        'icon'  => 'fa-right-left', 'tone' => 'sky',
    ],
];

$pageTitle = 'Offers & Discounts';
$floatingHeader = true;
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <span class="why-eyebrow"><i class="fa-solid fa-tags"></i> Deals &amp; Concessions</span>
    <h1>Travel More, <em>Save More</em></h1>
    <p>Explore student concessions, family group savings, and festive travel offers across <?= e(setting('site_name', APP_NAME)) ?>. Click any code to copy or test it in the live fare calculator below.</p>
    <div class="filter-pills" role="tablist" aria-label="Filter offers" data-filter-group="offers">
        <button type="button" class="fpill active" data-filter="all"><i class="fa-solid fa-border-all"></i> All Offers</button>
        <button type="button" class="fpill" data-filter="first"><i class="fa-solid fa-star"></i> First Booking</button>
        <button type="button" class="fpill" data-filter="student"><i class="fa-solid fa-graduation-cap"></i> Student &amp; Senior</button>
        <button type="button" class="fpill" data-filter="group"><i class="fa-solid fa-users"></i> Group</button>
        <button type="button" class="fpill" data-filter="festive"><i class="fa-solid fa-gift"></i> Festive</button>
        <button type="button" class="fpill" data-filter="rental"><i class="fa-solid fa-key"></i> Rentals</button>
    </div>
</section>

<!-- Interactive Fare Savings Calculator -->
<section class="card calc-card" data-offer-calc>
    <div class="calc-head">
        <div>
            <h2 style="margin:0 0 2px"><i class="fa-solid fa-calculator" style="color:var(--brand);margin-right:6px"></i> Instant Savings Calculator</h2>
            <small class="muted">Test how much you can save on your trip before booking.</small>
        </div>
        <div class="calc-result">
            <span class="muted">Estimated Total</span>
            <strong id="calc_final">NPR 900</strong>
            <small id="calc_saved" style="color:var(--ok);font-weight:700">You save NPR 100</small>
        </div>
    </div>
    <div class="grid grid-3" style="margin-top:14px">
        <div class="field" style="margin:0">
            <label for="calc_fare">Ticket Fare per Seat (NPR)</label>
            <input type="number" id="calc_fare" min="50" max="50000" value="500">
        </div>
        <div class="field" style="margin:0">
            <label for="calc_seats">Number of Seats</label>
            <input type="number" id="calc_seats" min="1" max="12" value="2">
        </div>
        <div class="field" style="margin:0">
            <label for="calc_promo">Apply Promo Code</label>
            <select id="calc_promo">
                <?php foreach ($offers as $o): ?>
                    <option value="<?= e($o['code']) ?>" data-type="<?= e($o['type']) ?>" data-val="<?= (int) $o['value'] ?>">
                        <?= e($o['code'] . ' (' . $o['badge'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</section>

<!-- Interactive Coupon Grid -->
<section class="offer-grid" data-filter-list="offers">
    <?php foreach ($offers as $o): ?>
        <article class="offer-card" data-cat="<?= e($o['cat']) ?>">
            <div class="offer-top">
                <span class="why-ic <?= e($o['tone']) ?>" style="width:44px;height:44px;font-size:1.1rem;margin:0"><i class="fa-solid <?= e($o['icon']) ?>"></i></span>
                <span class="offer-badge"><?= e($o['badge']) ?></span>
            </div>
            <h3><?= e($o['title']) ?></h3>
            <p><?= e($o['desc']) ?></p>
            <small class="muted"><?= e($o['valid']) ?></small>
            <div class="offer-code-row">
                <code class="offer-code"><?= e($o['code']) ?></code>
                <div class="row" style="gap:6px">
                    <button type="button" class="btn btn-sm" data-apply-promo="<?= e($o['code']) ?>">Test</button>
                    <button type="button" class="btn btn-sm btn-solid-pill" data-copy-code="<?= e($o['code']) ?>"><i class="fa-regular fa-copy"></i> Copy</button>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
