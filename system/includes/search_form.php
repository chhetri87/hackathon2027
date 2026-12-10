<?php
/**
 * Reusable search form. Expects optional $places, $from, $to, $date in scope.
 */
$places = $places ?? known_places();
$from   = $from ?? '';
$to     = $to ?? '';
$date   = $date ?? date('Y-m-d');
?>
<form class="search-form" method="get" action="<?= e(url('search.php')) ?>">
    <div class="grid">
        <div>
            <label for="from">From <span class="ne">कहाँबाट</span></label>
            <input type="text" id="from" name="from" list="places" required placeholder="e.g. Dhading Besi" value="<?= e($from) ?>" autocomplete="off">
        </div>
        <div>
            <label for="to">To <span class="ne">कहाँसम्म</span></label>
            <input type="text" id="to" name="to" list="places" required placeholder="e.g. Kathmandu" value="<?= e($to) ?>" autocomplete="off">
        </div>
        <div>
            <label for="date">Travel date <span class="ne">मिति</span></label>
            <input type="date" id="date" name="date" required min="<?= e(date('Y-m-d')) ?>" value="<?= e($date) ?>">
        </div>
        <div>
            <button class="btn btn-primary btn-block" type="submit">Search buses</button>
        </div>
    </div>
    <datalist id="places">
        <?php foreach ($places as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?>
    </datalist>
</form>
