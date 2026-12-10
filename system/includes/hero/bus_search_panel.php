<?php
/**
 * Floating bus search panel wired directly into search.php.
 * Combines live DB route places with key Nepal destinations.
 * Expects optional $places (array) and $today (string) in scope.
 */
$today = $today ?? date('Y-m-d');
$nepalDefaults = ['Kathmandu', 'Pokhara', 'Butwal', 'Chitwan', 'Biratnagar', 'Dhading Besi', 'Gorkha', 'Baglung'];
$allPlaces = array_values(array_unique(array_merge($places ?? [], $nepalDefaults)));
sort($allPlaces, SORT_NATURAL | SORT_FLAG_CASE);
?>
<form class="gg-search-panel" method="get" action="<?= e(url('search.php')) ?>" id="find-bus">
    <div class="gg-search-field">
        <button type="button" class="gg-search-ic" style="border:0;background:transparent;padding:0;cursor:pointer" title="Pick Source on Map" aria-label="Pick Source on Map"
                onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#gg-from',toInput:'#gg-to',startMode:'A'})">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
        </button>
        <div class="gg-search-body">
            <label for="gg-from">From</label>
            <input type="text" id="gg-from" name="from" list="gg-places" placeholder="Dhading Besi" autocomplete="off">
        </div>
    </div>

    <button type="button" class="gg-swap-btn" data-swap-from="gg-from" data-swap-to="gg-to" title="Swap From and To" aria-label="Swap departure and destination">
        <i class="fa-solid fa-right-left"></i>
    </button>

    <div class="gg-search-field">
        <button type="button" class="gg-search-ic" style="border:0;background:transparent;padding:0;cursor:pointer" title="Pick Destination on Map" aria-label="Pick Destination on Map"
                onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#gg-from',toInput:'#gg-to',startMode:'B'})">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
        </button>
        <div class="gg-search-body">
            <label for="gg-to">To</label>
            <input type="text" id="gg-to" name="to" list="gg-places" placeholder="Kathmandu" autocomplete="off">
        </div>
    </div>

    <div class="gg-search-field">
        <span class="gg-search-ic" aria-hidden="true">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
        </span>
        <div class="gg-search-body">
            <label for="gg-date">Travel Date</label>
            <input type="date" id="gg-date" name="date" required min="<?= e($today) ?>" value="<?= e($today) ?>">
        </div>
    </div>

    <button class="gg-search-btn" type="submit">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        Search Vehicles
    </button>

    <datalist id="gg-places">
        <?php foreach ($allPlaces as $pl): ?><option value="<?= e($pl) ?>"><?php endforeach; ?>
    </datalist>
</form>
<?php if (empty($GLOBALS['__gg_geoapify_assets'])): $GLOBALS['__gg_geoapify_assets'] = true; ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script src="<?= e(url('assets/js/geoapify-route.js')) ?>"></script>
<?php endif; ?>
