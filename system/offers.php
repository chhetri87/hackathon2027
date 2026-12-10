<?php
require_once __DIR__ . '/includes/bootstrap.php';

$dbPromos = active_promo_codes();
$tones = ['emerald', 'sky', 'amber', 'purple'];
$offers = [];
foreach ($dbPromos as $i => $pr) {
    $isPct = $pr['discount_type'] === 'percent';
    $badge = $isPct ? ((int) $pr['discount_value'] . '% OFF') : ('NPR ' . (int) $pr['discount_value'] . ' OFF');
    $org   = !empty($pr['organization_name']) ? $pr['organization_name'] : 'All Verified Yatayats';
    $validParts = [$org];
    if ((float) $pr['min_fare'] > 0) {
        $validParts[] = 'Min fare ' . npr((float) $pr['min_fare']);
    }
    if (!empty($pr['expires_at'])) {
        $validParts[] = 'Valid till ' . fmt_date($pr['expires_at']);
    }
    $cat = ($pr['category'] ?? 'offer') === 'discount' ? 'discount' : 'offer';
    $offers[] = [
        'cat'   => $cat,
        'code'  => $pr['code'],
        'badge' => $badge,
        'type'  => $isPct ? 'percent' : 'flat',
        'value' => (int) $pr['discount_value'],
        'title' => $pr['title'],
        'desc'  => $pr['description'] ?: 'Apply this promo code during ticket booking for an instant discount.',
        'valid' => implode(' · ', $validParts) . ' · 1 use per passenger',
        'icon'  => $cat === 'discount' ? 'fa-percent' : 'fa-gift',
        'tone'  => $cat === 'discount' ? 'sky' : 'emerald',
    ];
}

$pageTitle = 'Offers & Discounts';
$floatingHeader = true;
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <span class="why-eyebrow"><i class="fa-solid fa-tags"></i> Deals &amp; Concessions</span>
    <h1>Travel More, <em>Save More</em></h1>
    <p>Explore exclusive offers and discounts published by verified Yatayat operators across <?= e(setting('site_name', APP_NAME)) ?>. Copy any code below and apply it during ticket or rental booking.</p>
    <div class="filter-pills" role="tablist" aria-label="Filter offers" data-filter-group="offers">
        <button type="button" class="fpill active" data-filter="all"><i class="fa-solid fa-border-all"></i> All</button>
        <button type="button" class="fpill" data-filter="offer"><i class="fa-solid fa-gift"></i> Offers</button>
        <button type="button" class="fpill" data-filter="discount"><i class="fa-solid fa-percent"></i> Discounts</button>
    </div>
</section>

<!-- Interactive Coupon Grid -->
<?php if (!$offers): ?>
    <section class="card empty" style="padding:44px 16px;text-align:center">
        <i class="fa-solid fa-tags" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
        <p style="margin:0;font-weight:600;color:#14281f">No active offers or discounts right now.</p>
        <small class="muted">Check back soon for new deals from verified Yatayat operators.</small>
    </section>
<?php else: ?>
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
                <button type="button" class="btn btn-sm btn-solid-pill" data-copy-code="<?= e($o['code']) ?>"><i class="fa-regular fa-copy"></i> Copy</button>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
