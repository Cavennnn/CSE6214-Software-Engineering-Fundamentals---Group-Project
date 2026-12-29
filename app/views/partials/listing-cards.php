<div class="food-grid">
    <?php foreach ($cards as $listing): ?>
        <?php $tones = ['sage', 'peach', 'mint', 'butter']; $tone = $tones[((int) $listing['id']) % count($tones)]; ?>
        <article class="food-card">
            <div class="food-art food-art-<?= h($tone) ?>"><span class="food-tag"><?= h($listing['category']) ?></span><span class="food-emoji" aria-hidden="true">🥗</span></div>
            <div class="food-card-content">
                <div class="provider-row"><span><?= h($listing['provider_name']) ?></span><span class="provider-check" aria-label="FoodLoop provider">✓</span></div>
                <h3><?= h($listing['title']) ?></h3>
                <p class="food-description"><?= h($listing['description']) ?></p>
                <p class="food-allergens"><strong>Allergens:</strong> <?= h(trim((string) ($listing['allergen_info'] ?? '')) ?: 'Not provided') ?></p>
                <div class="food-meta"><span>◷ <?= h(format_datetime($listing['pickup_start'])) ?> – <?= h(format_datetime($listing['expires_at'], 'g:i a')) ?></span><span>⌖ <?= h($listing['pickup_location']) ?></span></div>
                <div class="food-card-footer"><span class="quantity"><span class="quantity-dot"></span><?= (int) $listing['quantity_available'] ?> portions left</span><span class="food-price"><?= (float) $listing['unit_price'] > 0 ? 'RM ' . h(number_format((float) $listing['unit_price'], 2)) . ' / portion' : 'Free' ?></span>
                    <form method="post" class="reserve-inline"><?= csrf_field() ?><input type="hidden" name="action" value="reserve"><input type="hidden" name="return_tab" value="<?= $tab === 'home' ? 'home' : 'explore' ?>"><input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>"><label class="sr-only" for="qty-<?= (int) $listing['id'] ?>">Quantity to reserve</label><input id="qty-<?= (int) $listing['id'] ?>" type="number" name="quantity" min="1" max="<?= (int) $listing['quantity_available'] ?>" value="1"><button class="reserve-button" type="submit">Reserve <span aria-hidden="true">→</span></button></form>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$cards): ?><p class="empty-state">No food listings match your search right now. Check back later.</p><?php endif; ?>
</div>
