<?php
/**
 * Reusable search form. Expects optional $places, $from, $to, $date in scope.
 */
$places = $places ?? known_places();
$from   = $from ?? '';
$to     = $to ?? '';
$date   = $date ?? date('Y-m-d');
?>
<style>
.sf-grid {
    display: grid;
    grid-template-columns: minmax(170px, 1.3fr) auto minmax(170px, 1.3fr) minmax(150px, .95fr) auto;
    gap: 10px;
    align-items: end;
}
@media (max-width: 820px) {
    .sf-grid { grid-template-columns: 1fr; }
    .sf-swap-btn { width: 100% !important; }
}
.sf-swap-btn {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    border: 1px solid #d5e0da;
    background: #f4f8f6;
    color: var(--brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .18s ease;
    font-size: .95rem;
}
.sf-swap-btn:hover {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
}
.sf-swap-btn.swapped {
    transform: rotate(180deg);
}
</style>
<form class="search-form" method="get" action="<?= e(url('search.php')) ?>">
    <div class="sf-grid">
        <div>
            <label for="from" style="display:flex;justify-content:space-between;align-items:center;gap:6px">
                <span>From</span>
                <button type="button" class="link-btn" style="font-size:.74rem;font-weight:700;color:var(--brand)" onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#from',toInput:'#to',startMode:'A'})"><i class="fa-solid fa-map-pin"></i> Pick on Map</button>
            </label>
            <input type="text" id="from" name="from" list="places" placeholder="Type any city or stop (e.g. Dhading)" value="<?= e($from) ?>" autocomplete="off">
        </div>
        <div>
            <button type="button" class="sf-swap-btn" data-swap-from="from" data-swap-to="to" title="Reverse From &amp; To locations" aria-label="Reverse locations">
                <i class="fa-solid fa-right-left"></i>
            </button>
        </div>
        <div>
            <label for="to" style="display:flex;justify-content:space-between;align-items:center;gap:6px">
                <span>To</span>
                <button type="button" class="link-btn" style="font-size:.74rem;font-weight:700;color:#dc2626" onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#from',toInput:'#to',startMode:'B'})"><i class="fa-solid fa-location-dot"></i> Map</button>
            </label>
            <input type="text" id="to" name="to" list="places" placeholder="Type destination (optional)" value="<?= e($to) ?>" autocomplete="off">
        </div>
        <div>
            <label for="date">Travel date</label>
            <input type="date" id="date" name="date" required min="<?= e(date('Y-m-d')) ?>" value="<?= e($date) ?>">
        </div>
        <div>
            <button class="btn btn-primary btn-block" type="submit" style="height:42px;padding:0 22px;white-space:nowrap">Search Vehicles</button>
        </div>
    </div>
    <datalist id="places">
        <?php foreach ($places as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?>
    </datalist>
</form>
<?php if (empty($GLOBALS['__gg_geoapify_assets'])): $GLOBALS['__gg_geoapify_assets'] = true; ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script src="<?= e(url('assets/js/geoapify-route.js')) ?>"></script>
<?php endif; ?>
