<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
$uid  = (int) $user['id'];

db()->exec("CREATE TABLE IF NOT EXISTS reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    passenger_id INT UNSIGNED NOT NULL,
    operator_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NULL,
    moderation_status ENUM('published','hidden') NOT NULL DEFAULT 'published',
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

if (is_post()) {
    csrf_verify();
    $bookingId = input_int('booking_id');
    $rating    = input_int('rating');
    $comment   = mb_substr(input('comment'), 0, 1500);

    $bk = db_one(
        "SELECT bk.id, bk.booking_reference, bk.status, t.status AS ticket_status, bu.operator_id, o.organization_name
         FROM bookings bk
         LEFT JOIN tickets t ON t.booking_id = bk.id
         JOIN schedules s ON s.id = bk.schedule_id
         JOIN buses bu    ON bu.id = s.bus_id
         JOIN operators o ON o.id = bu.operator_id
         WHERE bk.id = ? AND bk.passenger_id = ? AND (t.status = 'boarded' OR t.boarded_at IS NOT NULL OR bk.status = 'completed')",
        [$bookingId, $uid]
    );

    if (!$bk) {
        flash('error', 'You can only review a Yatayat after boarding their bus or completing your trip.');
    } elseif ($rating < 1 || $rating > 5) {
        flash('error', 'Please select a star rating from 1 to 5.');
    } elseif (db_val('SELECT 1 FROM reviews WHERE booking_id = ?', [$bookingId])) {
        flash('warn', 'You have already reviewed this trip.');
    } else {
        db_exec('INSERT INTO reviews (booking_id, passenger_id, operator_id, rating, comment, moderation_status, created_at) VALUES (?,?,?,?,?,?,?)',
            [$bookingId, $uid, (int) $bk['operator_id'], $rating, $comment ?: null, 'published', now()]);
        $rid = (int) db()->lastInsertId();
        audit('review_submitted', 'review', $rid, "{$bk['organization_name']} ({$rating}/5)");
        flash('success', "Thank you for rating {$bk['organization_name']} ({$rating}/5 stars)!");
    }
    redirect('reviews.php');
}

// Only trips where the passenger actually boarded the bus (ticket used) or completed the journey
$eligible = db_all(
    "SELECT bk.id, bk.booking_reference, bk.status, t.status AS ticket_status, t.boarded_at,
            s.travel_date, r.source, r.destination, o.organization_name
     FROM bookings bk
     LEFT JOIN tickets t ON t.booking_id = bk.id
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     LEFT JOIN reviews rv ON rv.booking_id = bk.id
     WHERE bk.passenger_id = ?
       AND (t.status = 'boarded' OR t.boarded_at IS NOT NULL OR bk.status = 'completed')
       AND rv.id IS NULL
     ORDER BY COALESCE(t.boarded_at, bk.created_at) DESC",
    [$uid]
);

$myReviews = db_all(
    "SELECT rv.*, bk.booking_reference, r.source, r.destination, s.travel_date, o.organization_name
     FROM reviews rv
     JOIN bookings bk ON bk.id = rv.booking_id
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN operators o ON o.id = rv.operator_id
     WHERE rv.passenger_id = ?
     ORDER BY rv.created_at DESC",
    [$uid]
);

$opRatings = db_all(
    "SELECT o.organization_name, COUNT(rv.id) AS total_reviews, ROUND(AVG(rv.rating), 1) AS avg_rating
     FROM operators o
     LEFT JOIN reviews rv ON rv.operator_id = o.id AND rv.moderation_status = 'published'
     WHERE o.verification_status = 'approved'
     GROUP BY o.id, o.organization_name
     ORDER BY avg_rating DESC, total_reviews DESC"
);

$stars = function (int $n): string {
    $out = '<span style="color:#f59e0b" aria-label="' . $n . ' out of 5 stars">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= $i <= $n ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>';
    }
    return $out . '</span>';
};

$pageTitle = 'Reviews & Ratings';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Reviews &amp; Ratings</span></div>
    <h1>Reviews &amp; Ratings</h1>
    <p>Rate your verified bus trips to help other passengers choose trustworthy Yatayat operators.</p>
</div>

<div class="grid grid-side">
    <div class="stack">
        <section class="card">
            <h2>Boarded Yatayats Ready to Review (<?= count($eligible) ?>)</h2>
            <?php if (!$eligible): ?>
                <div class="empty" style="padding:20px 8px">
                    <i class="fa-solid fa-bus" style="font-size:1.6rem;color:var(--brand);margin-bottom:6px"></i>
                    <p style="margin:0">You can only review a Yatayat after boarding their bus (QR ticket verified by the conductor) or completing your trip.</p>
                </div>
            <?php else: ?>
                <?php foreach ($eligible as $eItem): ?>
                    <article class="summary-box" style="margin-bottom:14px">
                        <div class="row between" style="margin-bottom:8px">
                            <div>
                                <strong><?= e($eItem['organization_name']) ?></strong> · <?= e($eItem['source']) ?> → <?= e($eItem['destination']) ?>
                                <div class="muted" style="font-size:.84rem"><?= e(fmt_date($eItem['travel_date'])) ?> · <span class="ref" style="font-size:.82rem"><?= e($eItem['booking_reference']) ?></span></div>
                            </div>
                            <?= status_badge($eItem['ticket_status'] === 'boarded' ? 'boarded' : $eItem['status']) ?>
                        </div>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="booking_id" value="<?= (int) $eItem['id'] ?>">
                            <div class="field">
                                <label>Your Rating</label>
                                <div class="star-picker">
                                    <?php for ($s = 5; $s >= 1; $s--): ?>
                                        <input type="radio" id="st_<?= (int) $eItem['id'] ?>_<?= $s ?>" name="rating" value="<?= $s ?>" <?= $s === 5 ? 'checked' : '' ?>>
                                        <label for="st_<?= (int) $eItem['id'] ?>_<?= $s ?>" title="<?= $s ?> stars"><i class="fa-solid fa-star"></i></label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="field">
                                <label>Review <span class="hint">(optional)</span></label>
                                <textarea name="comment" maxlength="1500" style="min-height:70px" placeholder="How was the bus comfort, punctuality, and staff behaviour?"></textarea>
                            </div>
                            <button class="btn btn-sm btn-solid-pill" type="submit">Submit Review</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>My Submitted Reviews (<?= count($myReviews) ?>)</h2>
            <?php if (!$myReviews): ?>
                <p class="muted">You haven't posted any reviews yet.</p>
            <?php else: ?>
                <?php foreach ($myReviews as $rv): ?>
                    <article class="summary-box" style="margin-bottom:10px">
                        <div class="row between">
                            <strong><?= e($rv['organization_name']) ?></strong>
                            <?= $stars((int) $rv['rating']) ?>
                        </div>
                        <div class="muted" style="font-size:.82rem;margin:2px 0 6px">
                            <?= e($rv['source']) ?> → <?= e($rv['destination']) ?> · <?= e(fmt_date($rv['travel_date'])) ?> · Reviewed <?= e(fmt_date($rv['created_at'])) ?>
                        </div>
                        <?php if ($rv['comment']): ?><p style="margin:0;white-space:pre-line;font-size:.9rem"><?= e($rv['comment']) ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <aside class="card">
        <h2>Operator Ratings</h2>
        <p class="hint" style="margin-top:0">Based on verified passenger bookings.</p>
        <?php foreach ($opRatings as $or): ?>
            <div class="summary-box" style="margin-bottom:10px">
                <div class="row between">
                    <strong><?= e($or['organization_name']) ?></strong>
                    <span style="font-weight:700;color:#b45309">
                        <i class="fa-solid fa-star" style="color:#f59e0b"></i>
                        <?= $or['avg_rating'] !== null ? e($or['avg_rating']) : '—' ?>
                    </span>
                </div>
                <small class="muted"><?= (int) $or['total_reviews'] ?> verified review<?= (int) $or['total_reviews'] === 1 ? '' : 's' ?></small>
            </div>
        <?php endforeach; ?>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
