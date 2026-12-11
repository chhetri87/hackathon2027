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
<style>
.coupon-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(340px, 430px));
    justify-content: center;
    gap: 18px;
    margin: 0 auto 44px;
}
.coupon-card {
    position: relative;
    display: flex;
    align-items: stretch;
    background: #fff;
    border: 1px solid #d9e8df;
    border-radius: 14px;
    overflow: visible;
    box-shadow: 0 8px 22px rgba(15, 23, 42, .06);
    transition: transform .18s ease, box-shadow .18s ease;
}
.coupon-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 14px 30px rgba(15, 92, 66, .12);
}
.coupon-stub {
    position: relative;
    width: 108px;
    flex-shrink: 0;
    background: linear-gradient(155deg, #1b7a57, #0f523a);
    color: #fff;
    border-radius: 13px 0 0 13px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 14px 10px;
    text-align: center;
    border-right: 2px dashed rgba(255, 255, 255, .45);
}
.coupon-card[data-cat="discount"] .coupon-stub {
    background: linear-gradient(155deg, #0d7a8a, #0e5466);
}
.coupon-stub::before,
.coupon-stub::after {
    content: "";
    position: absolute;
    right: -9px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #eef6f0;
    border: 1px solid #d9e8df;
    z-index: 2;
}
.coupon-stub::before { top: -9px; }
.coupon-stub::after  { bottom: -9px; }
.coupon-stub-val {
    font-size: 1.38rem;
    font-weight: 800;
    line-height: 1.05;
    letter-spacing: -.02em;
}
.coupon-stub-off {
    font-size: .68rem;
    font-weight: 700;
    letter-spacing: .16em;
    text-transform: uppercase;
    opacity: .9;
    margin-top: 2px;
}
.coupon-stub-cat {
    margin-top: 8px;
    font-size: .62rem;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
    background: rgba(255, 255, 255, .18);
    padding: 2px 7px;
    border-radius: 999px;
}
.coupon-body {
    flex: 1;
    min-width: 0;
    padding: 13px 16px 13px 18px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 8px;
}
.coupon-body h3 {
    margin: 0 0 2px;
    font-size: .98rem;
    color: #0f172a;
    line-height: 1.25;
}
.coupon-body p {
    margin: 0;
    font-size: .8rem;
    color: #475569;
    line-height: 1.35;
}
.coupon-meta {
    font-size: .72rem;
    color: #64748b;
    line-height: 1.35;
}
.coupon-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding-top: 8px;
    border-top: 1px dashed #e2ece6;
}
.coupon-code {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: .82rem;
    font-weight: 800;
    letter-spacing: .08em;
    color: #0f5c42;
    background: #f1faf5;
    border: 1px dashed #8cc5a6;
    padding: 4px 10px;
    border-radius: 8px;
}
</style>
<section class="coupon-grid" data-filter-list="offers">
    <?php foreach ($offers as $o):
        $stubVal = $o['type'] === 'percent' ? ($o['value'] . '%') : ('Rs.' . $o['value']);
    ?>
        <article class="coupon-card" data-cat="<?= e($o['cat']) ?>">
            <div class="coupon-stub">
                <div class="coupon-stub-val"><?= e($stubVal) ?></div>
                <div class="coupon-stub-off">OFF</div>
                <span class="coupon-stub-cat"><?= e($o['cat']) ?></span>
            </div>
            <div class="coupon-body">
                <div>
                    <h3><?= e($o['title']) ?></h3>
                    <p><?= e($o['desc']) ?></p>
                </div>
                <div class="coupon-meta"><?= e($o['valid']) ?></div>
                <div class="coupon-foot">
                    <code class="coupon-code"><?= e($o['code']) ?></code>
                    <button type="button" class="btn btn-sm btn-solid-pill" style="padding:5px 13px;font-size:.78rem" data-copy-code="<?= e($o['code']) ?>">
                        <i class="fa-regular fa-copy"></i> Copy
                    </button>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
