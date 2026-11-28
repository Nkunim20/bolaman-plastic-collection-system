<div class="info-banner mb-16">
    <strong>Important Policy:</strong> Bolaman Plastic Collection Management System coordinates the collection of <strong>recyclable plastics only</strong>. General household rubbish, organic food scraps, glass, and hazardous waste are not collected by Bolaman.
</div>

<div class="grid-2">
    <?php foreach ($guidelines as $g): ?>
        <article class="card">
            <div class="card-header">
                <h3><?= e($g['title']) ?></h3>
                <?php if ($g['category_code']): ?>
                    <span class="badge badge-success"><?= e($g['category_code']) ?></span>
                <?php endif; ?>
            </div>
            <p><?= e($g['instructions']) ?></p>
            <?php if ($g['accepted_examples']): ?>
                <p class="mt-8 text-success"><strong>Accepted:</strong> <?= e($g['accepted_examples']) ?></p>
            <?php endif; ?>
            <?php if ($g['rejected_examples']): ?>
                <p class="mt-8 text-danger"><strong>Keep Out:</strong> <?= e($g['rejected_examples']) ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>

<?php if ($showRates && !empty($rates)): ?>
<section class="card mt-16">
    <div class="card-header"><h3>Applicable Plastic Reference Rates</h3></div>
    <table class="table">
        <thead><tr><th>Code</th><th>Category</th><th>Approved Rate</th><th>Effective From</th></tr></thead>
        <tbody>
        <?php foreach ($rates as $r): ?>
            <tr>
                <td><strong><?= e($r['category_code']) ?></strong></td>
                <td><?= e($r['category_name']) ?></td>
                <td><?= format_money($r['rate_per_unit'], $r['currency']) ?> / <?= e($r['unit_of_measurement']) ?></td>
                <td><?= format_date($r['effective_from']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
