<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
ensure_promo_schema();

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_promo' || $action === 'edit_promo') {
        $promoId = input_int('promo_id');
        $cat     = input('category') === 'discount' ? 'discount' : 'offer';
        $code    = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', input('code')));
        $title   = trim(mb_substr(input('title'), 0, 100));
        $desc    = trim(mb_substr(input('description'), 0, 255));
        $type    = input('discount_type') === 'fixed' ? 'fixed' : 'percent';
        $val     = (float) input('discount_value');
        $minFare = max(0.0, (float) input('min_fare'));
        $maxRaw  = trim(input('max_discount'));
        $maxDisc = ($type === 'percent' && $maxRaw !== '' && (float) $maxRaw > 0) ? (float) $maxRaw : null;
        $expRaw  = trim(input('expires_at'));
        $expires = null;
        if ($expRaw !== '') {
            $dObj = DateTime::createFromFormat('Y-m-d', $expRaw);
            if ($dObj && $dObj->format('Y-m-d') === $expRaw) {
                $expires = $expRaw . ' 23:59:59';
            }
        }

        if (strlen($code) < 3 || strlen($code) > 30) {
            flash('error', 'Promo code must be 3–30 letters/numbers (e.g. SUNRISE15).');
        } elseif (mb_strlen($title) < 3) {
            flash('error', 'Enter a short offer title (e.g. Weekend 15% Off).');
        } elseif ($type === 'percent' && ($val < 1 || $val > 80)) {
            flash('error', 'Percentage discount must be between 1% and 80%.');
        } elseif ($type === 'fixed' && ($val < 10 || $val > 10000)) {
            flash('error', 'Flat discount must be between Rs. 10 and Rs. 10,000.');
        } else {
            try {
                if ($action === 'add_promo') {
                    db_exec(
                        'INSERT INTO promo_codes (operator_id, category, code, title, description, discount_type, discount_value, min_fare, max_discount, active, expires_at, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,1,?,?)',
                        [$opId, $cat, $code, $title, $desc, $type, $val, $minFare, $maxDisc, $expires, now()]
                    );
                    $pid = (int) db()->lastInsertId();
                    audit('promo_added', 'promo', $pid, "{$code} ({$cat}: {$title})");
                    flash('success', "Published {$cat} {$code}! It is now visible on the Home Page & Offers page.");
                } else {
                    $existing = db_one('SELECT id FROM promo_codes WHERE id = ? AND operator_id = ?', [$promoId, $opId]);
                    if (!$existing) {
                        flash('error', 'Offer not found.');
                    } else {
                        db_exec(
                            'UPDATE promo_codes SET category = ?, code = ?, title = ?, description = ?, discount_type = ?, discount_value = ?, min_fare = ?, max_discount = ?, expires_at = ?
                             WHERE id = ? AND operator_id = ?',
                            [$cat, $code, $title, $desc, $type, $val, $minFare, $maxDisc, $expires, $promoId, $opId]
                        );
                        audit('promo_updated', 'promo', $promoId, "{$code} ({$cat}: {$title})");
                        flash('success', "Updated {$cat} {$code}.");
                    }
                }
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    flash('error', "Promo code '{$code}' is already in use. Choose a unique code.");
                } else {
                    throw $ex;
                }
            }
        }
    } elseif ($action === 'toggle_promo') {
        $promoId = input_int('promo_id');
        $row = db_one('SELECT id, code, active FROM promo_codes WHERE id = ? AND operator_id = ?', [$promoId, $opId]);
        if ($row) {
            $next = (int) $row['active'] ? 0 : 1;
            db_exec('UPDATE promo_codes SET active = ? WHERE id = ? AND operator_id = ?', [$next, $promoId, $opId]);
            audit('promo_toggled', 'promo', $promoId, "{$row['code']} -> " . ($next ? 'active' : 'paused'));
            flash('success', "Offer {$row['code']} is now " . ($next ? 'active' : 'paused') . '.');
        }
    } elseif ($action === 'delete_promo') {
        $promoId = input_int('promo_id');
        $row = db_one('SELECT id, code FROM promo_codes WHERE id = ? AND operator_id = ?', [$promoId, $opId]);
        if ($row) {
            db_exec('DELETE FROM promo_codes WHERE id = ? AND operator_id = ?', [$promoId, $opId]);
            audit('promo_deleted', 'promo', $promoId, $row['code']);
            flash('success', "Deleted offer {$row['code']}.");
        }
    }

    redirect('operator/promos.php');
}

$promos = db_all('SELECT * FROM promo_codes WHERE operator_id = ? ORDER BY created_at DESC', [$opId]);

$pageTitle     = 'Offers & Promos';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<style>
.pr-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    padding: 20px 22px;
    margin-bottom: 18px;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.pr-form-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    align-items: end;
}
@media (max-width: 980px) {
    .pr-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 600px) {
    .pr-form-grid { grid-template-columns: 1fr; }
}
.pr-form-grid .field { margin-bottom: 0; }
.pr-form-grid label {
    display: block;
    font-size: .75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #5c7065;
    margin-bottom: 6px;
}
.pr-form-grid input,
.pr-form-grid select {
    width: 100%;
    height: 41px;
    padding: 0 12px;
    border: 1px solid #d5e0da;
    border-radius: 10px;
    background: #fbfdfc;
    font-size: .88rem;
}
.pr-form-grid input:focus,
.pr-form-grid select:focus {
    border-color: var(--brand);
    background: #fff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(15, 92, 66, .1);
}
.pr-table th {
    background: #f6f9f7;
    color: #5c7065;
    font-size: .73rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    padding: 13px 16px;
    border-bottom: 1px solid #e6eee9;
}
.pr-table td {
    padding: 15px 16px;
    vertical-align: middle;
}
.pr-table tbody tr:hover {
    background: #fafdfb;
}
.pr-disc-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 999px;
    background: #e9f6f0;
    color: #0f5c42;
    font-weight: 800;
    font-size: .82rem;
    white-space: nowrap;
}
.pr-act-btn {
    height: 34px;
    padding: 0 12px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: .8rem;
    font-weight: 600;
    white-space: nowrap;
}
.pr-code-pill {
    display: inline-block;
    font-family: ui-monospace, Consolas, monospace;
    font-weight: 800;
    font-size: .86rem;
    letter-spacing: .05em;
    color: #0f5c42;
    background: #e9f6f0;
    border: 1px dashed #9fd4ba;
    padding: 4px 10px;
    border-radius: 8px;
}
.pr-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 999;
    background: rgba(10, 25, 18, .48);
    backdrop-filter: blur(3px);
    align-items: center;
    justify-content: center;
    padding: 18px;
}
.pr-modal-backdrop.is-open { display: flex; }
.pr-modal {
    width: 100%;
    max-width: 680px;
    background: #fff;
    border-radius: 22px;
    box-shadow: 0 22px 54px rgba(10, 28, 20, .24);
    overflow: hidden;
}
</style>

<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-tags"></i> <span>/</span> <span>Offers &amp; Promos</span></div>
    <h1>Offers &amp; Promo Codes</h1>
    <p>Create discount offers for your Yatayat. Published promo codes appear on the Home Page and apply automatically when passengers enter them at checkout.</p>
</div>

<!-- Horizontal Add Offer Form -->
<section class="pr-card">
    <h2 style="margin:0 0 14px;font-size:1.06rem;color:#12261d"><i class="fa-solid fa-plus-circle" style="color:var(--brand);margin-right:6px"></i> Create New Offer</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_promo">
        <div class="pr-form-grid">
            <div class="field">
                <label for="pr_cat">Category</label>
                <select id="pr_cat" name="category">
                    <option value="offer">Offer</option>
                    <option value="discount">Discount</option>
                </select>
            </div>
            <div class="field">
                <label for="pr_code">Promo Code</label>
                <input type="text" id="pr_code" name="code" required maxlength="30" placeholder="e.g. SUNRISE15" style="text-transform:uppercase;font-family:ui-monospace,monospace;font-weight:700">
            </div>
            <div class="field">
                <label for="pr_title">Title</label>
                <input type="text" id="pr_title" name="title" required maxlength="100" placeholder="e.g. Weekend 15% Off">
            </div>
            <div class="field">
                <label for="pr_type">Discount Type</label>
                <select id="pr_type" name="discount_type">
                    <option value="percent">Percentage (%)</option>
                    <option value="fixed">Flat Amount (NPR)</option>
                </select>
            </div>
            <div class="field">
                <label for="pr_val">Discount Value</label>
                <input type="number" id="pr_val" name="discount_value" required min="1" max="10000" value="10">
            </div>
            <div class="field">
                <label for="pr_min">Min Fare (NPR)</label>
                <input type="number" id="pr_min" name="min_fare" min="0" max="50000" value="0">
            </div>
            <div class="field">
                <label for="pr_max">Max Discount (NPR, % only)</label>
                <input type="number" id="pr_max" name="max_discount" min="0" max="50000" placeholder="Optional">
            </div>
            <div class="field">
                <label for="pr_exp">Expiry Date (Optional)</label>
                <input type="date" id="pr_exp" name="expires_at" min="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="field" style="grid-column:1/-1">
                <label for="pr_desc">Short Description</label>
                <input type="text" id="pr_desc" name="description" maxlength="255" placeholder="Shown on Home Page &amp; Offers card">
            </div>
        </div>
        <div style="display:flex;justify-content:flex-end;margin-top:14px">
            <button type="submit" class="btn btn-primary" style="border-radius:11px;padding:10px 22px"><i class="fa-solid fa-tags"></i> Publish Offer</button>
        </div>
    </form>
</section>

<!-- Operator Offers Table -->
<section class="pr-card" style="padding:0;overflow:hidden">
    <div style="padding:16px 20px;border-bottom:1px solid #ebf1ee;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
        <div class="row" style="align-items:center;gap:10px">
            <h2 style="margin:0;font-size:1.06rem;color:#12261d">My Published Offers</h2>
            <span style="font-size:.75rem;font-weight:700;padding:2px 9px;border-radius:999px;background:#e9f6f0;color:var(--brand)"><?= count($promos) ?></span>
        </div>
    </div>
    <?php if (!$promos): ?>
        <div class="empty" style="padding:40px 16px">
            <i class="fa-solid fa-tags" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
            <p style="margin:0;font-weight:600;color:#14281f">No offers created yet.</p>
            <small class="muted">Create your first promo code above to attract more passengers on the Home Page.</small>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table pr-table" style="margin:0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Offer Details</th>
                        <th>Discount</th>
                        <th>Rules</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($promos as $pr):
                    $isExpired = !empty($pr['expires_at']) && strtotime($pr['expires_at']) < time();
                    $discText = $pr['discount_type'] === 'percent'
                        ? ((int) $pr['discount_value'] . '% OFF')
                        : (npr((float) $pr['discount_value']) . ' OFF');
                ?>
                    <tr>
                        <td><span class="pr-code-pill"><?= e($pr['code']) ?></span></td>
                        <td>
                            <strong style="color:#12261d"><?= e($pr['title']) ?></strong>
                            <span class="tag" style="margin-left:6px;font-size:.7rem;<?= ($pr['category'] ?? 'offer') === 'discount' ? 'background:#e0f2fe;color:#0369a1' : 'background:#fef3c7;color:#92400e' ?>"><?= ($pr['category'] ?? 'offer') === 'discount' ? 'Discount' : 'Offer' ?></span><br>
                            <small class="muted"><?= e($pr['description'] ?: '—') ?></small>
                        </td>
                        <td>
                            <span class="pr-disc-pill"><i class="fa-solid fa-tag"></i> <?= e($discText) ?></span>
                            <?php if ($pr['max_discount'] !== null && (float) $pr['max_discount'] > 0): ?>
                                <br><small class="muted" style="margin-top:3px;display:inline-block">Max <?= e(npr((float) $pr['max_discount'])) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small>Min fare: <strong><?= (float) $pr['min_fare'] > 0 ? e(npr((float) $pr['min_fare'])) : 'None' ?></strong></small><br>
                            <small class="muted">Expires: <?= !empty($pr['expires_at']) ? e(fmt_date($pr['expires_at'])) : 'No expiry' ?></small>
                        </td>
                        <td>
                            <?php if ($isExpired): ?>
                                <span class="badge badge-muted">Expired</span>
                            <?php elseif ((int) $pr['active']): ?>
                                <span class="badge badge-ok">Active</span>
                            <?php else: ?>
                                <span class="badge badge-warn">Paused</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:nowrap">
                                <button type="button" class="btn btn-sm btn-primary pr-act-btn pr-edit-btn"
                                    data-id="<?= (int) $pr['id'] ?>"
                                    data-cat="<?= e($pr['category'] ?? 'offer') ?>"
                                    data-code="<?= e($pr['code']) ?>"
                                    data-title="<?= e($pr['title']) ?>"
                                    data-desc="<?= e($pr['description']) ?>"
                                    data-type="<?= e($pr['discount_type']) ?>"
                                    data-val="<?= e((string) (float) $pr['discount_value']) ?>"
                                    data-min="<?= e((string) (float) $pr['min_fare']) ?>"
                                    data-max="<?= $pr['max_discount'] !== null ? e((string) (float) $pr['max_discount']) : '' ?>"
                                    data-exp="<?= !empty($pr['expires_at']) ? e(substr((string) $pr['expires_at'], 0, 10)) : '' ?>">
                                    <i class="fa-regular fa-pen-to-square"></i> Edit
                                </button>
                                <form method="post" style="margin:0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_promo">
                                    <input type="hidden" name="promo_id" value="<?= (int) $pr['id'] ?>">
                                    <button type="submit" class="btn btn-sm pr-act-btn" style="<?= (int) $pr['active'] ? 'background:#fffbeb;color:#b45309;border:1px solid #fde68a' : 'background:#eef7f2;color:#0f5c42;border:1px solid #bfe0ce' ?>">
                                        <i class="fa-solid <?= (int) $pr['active'] ? 'fa-pause' : 'fa-play' ?>"></i> <?= (int) $pr['active'] ? 'Pause' : 'Activate' ?>
                                    </button>
                                </form>
                                <form method="post" style="margin:0" data-confirm="Delete promo code <?= e($pr['code']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_promo">
                                    <input type="hidden" name="promo_id" value="<?= (int) $pr['id'] ?>">
                                    <button type="submit" class="btn btn-sm pr-act-btn" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca">
                                        <i class="fa-regular fa-trash-can"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Edit Offer Modal -->
<div class="pr-modal-backdrop" id="pr-edit-modal" aria-hidden="true">
    <div class="pr-modal" role="dialog" aria-modal="true">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 22px;border-bottom:1px solid #ebf1ee">
            <h3 style="margin:0;font-size:1.06rem;color:#12261d"><i class="fa-regular fa-pen-to-square" style="color:var(--brand);margin-right:6px"></i> Edit Offer</h3>
            <button type="button" id="pr-edit-close" style="width:32px;height:32px;border-radius:999px;border:1px solid #dbe5e0;background:#f6f9f7;cursor:pointer;font-size:1rem">&times;</button>
        </div>
        <form method="post" style="margin:0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_promo">
            <input type="hidden" name="promo_id" id="e_pr_id" value="">
            <div style="padding:20px 22px">
                <div class="pr-form-grid" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                    <div class="field" style="grid-column:1/-1">
                        <label for="e_pr_cat">Category</label>
                        <select id="e_pr_cat" name="category">
                            <option value="offer">Offer</option>
                            <option value="discount">Discount</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="e_pr_code">Promo Code</label>
                        <input type="text" id="e_pr_code" name="code" required maxlength="30" style="text-transform:uppercase;font-family:ui-monospace,monospace;font-weight:700">
                    </div>
                    <div class="field">
                        <label for="e_pr_title">Offer Title</label>
                        <input type="text" id="e_pr_title" name="title" required maxlength="100">
                    </div>
                    <div class="field">
                        <label for="e_pr_type">Discount Type</label>
                        <select id="e_pr_type" name="discount_type">
                            <option value="percent">Percentage (%)</option>
                            <option value="fixed">Flat Amount (NPR)</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="e_pr_val">Discount Value</label>
                        <input type="number" id="e_pr_val" name="discount_value" required min="1" max="10000">
                    </div>
                    <div class="field">
                        <label for="e_pr_min">Min Fare (NPR)</label>
                        <input type="number" id="e_pr_min" name="min_fare" min="0" max="50000">
                    </div>
                    <div class="field">
                        <label for="e_pr_max">Max Discount (NPR)</label>
                        <input type="number" id="e_pr_max" name="max_discount" min="0" max="50000">
                    </div>
                    <div class="field">
                        <label for="e_pr_exp">Expiry Date</label>
                        <input type="date" id="e_pr_exp" name="expires_at">
                    </div>
                    <div class="field">
                        <label for="e_pr_desc">Description</label>
                        <input type="text" id="e_pr_desc" name="description" maxlength="255">
                    </div>
                </div>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;padding:14px 22px 18px;border-top:1px solid #ebf1ee;background:#fafcfb">
                <button type="button" class="btn" id="pr-edit-cancel">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('pr-edit-modal');
    function closeM() { if (modal) { modal.classList.remove('is-open'); modal.setAttribute('aria-hidden', 'true'); } }
    document.querySelectorAll('.pr-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('e_pr_id').value = btn.getAttribute('data-id') || '';
            document.getElementById('e_pr_cat').value = btn.getAttribute('data-cat') || 'offer';
            document.getElementById('e_pr_code').value = btn.getAttribute('data-code') || '';
            document.getElementById('e_pr_title').value = btn.getAttribute('data-title') || '';
            document.getElementById('e_pr_desc').value = btn.getAttribute('data-desc') || '';
            document.getElementById('e_pr_type').value = btn.getAttribute('data-type') || 'percent';
            document.getElementById('e_pr_val').value = btn.getAttribute('data-val') || '';
            document.getElementById('e_pr_min').value = btn.getAttribute('data-min') || '0';
            document.getElementById('e_pr_max').value = btn.getAttribute('data-max') || '';
            document.getElementById('e_pr_exp').value = btn.getAttribute('data-exp') || '';
            if (modal) { modal.classList.add('is-open'); modal.setAttribute('aria-hidden', 'false'); }
        });
    });
    var c1 = document.getElementById('pr-edit-close');
    var c2 = document.getElementById('pr-edit-cancel');
    if (c1) c1.addEventListener('click', closeM);
    if (c2) c2.addEventListener('click', closeM);
    if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeM(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeM(); });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
