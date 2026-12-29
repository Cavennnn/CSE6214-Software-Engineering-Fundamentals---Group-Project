<?php

/** Corrections after pickup starts, restocking and edits made during reservations. */
$provider = $t->as('provider');
$student = $t->as('student');
$row = static function (int $id) use ($t): array {
    $statement = $t->db->prepare('SELECT * FROM listings WHERE id = ?');
    $statement->execute([$id]);

    return $statement->fetch();
};
// Submits the edit form as it looked when the provider opened it.
$edit = static function (array $seen, array $changes) use ($provider): void {
    $provider->get('?tab=listings');
    $provider->post($changes + [
        'action' => 'save_listing', 'return_tab' => 'listings', 'listing_id' => $seen['id'], 'title' => $seen['title'],
        'description' => $seen['description'], 'allergen_info' => $seen['allergen_info'], 'category_id' => $seen['category_id'],
        'pickup_location' => $seen['pickup_location'], 'quantity' => $seen['quantity_available'],
        'original_quantity' => $seen['quantity_available'], 'price_enabled' => '0',
        'pickup_start' => date('Y-m-d\TH:i', strtotime($seen['pickup_start'])),
        'expires_at' => date('Y-m-d\TH:i', strtotime($seen['expires_at'])),
    ]);
};

$id = $t->listing($provider, 'Started listing');
$t->db->exec("UPDATE listings SET pickup_start = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE id = $id");
$edit($row($id), ['allergen_info' => 'milk']);
$t->check('allergens can be corrected after pickup starts', $row($id)['allergen_info'] === 'milk');
$edit($row($id), ['pickup_start' => Harness::inputTime(-60), 'title' => 'Moved into the past']);
$t->check('pickup start cannot be changed to a past time', $row($id)['title'] === 'Started listing');

$id = $t->listing($provider, 'Sold out listing', ['quantity' => 1]);
$t->reserve($student, $id);
$t->check('a sold-out listing still offers Edit', preg_match('/name="listing_id" value="' . $id . '">\s*<label/', $provider->get('?tab=listings')) === 1);
$edit($row($id), ['allergen_info' => 'egg']);
$t->check('a sold-out listing can be corrected', $row($id)['allergen_info'] === 'egg' && $row($id)['status'] === 'sold_out');
$edit($row($id), ['quantity' => 3]);
$t->check('it can be restocked', $row($id)['status'] === 'active' && (int) $row($id)['quantity_available'] === 3);

$id = $t->listing($provider, 'Busy listing');
$seen = $row($id);
$t->reserve($student, $id, 2);
$edit($seen, ['allergen_info' => 'soy']);
$t->check('saving an old form keeps a new reservation', (int) $row($id)['quantity_available'] === 3);
$edit($seen, ['quantity' => 7]);
$t->check('adding portions applies on top of it', (int) $row($id)['quantity_available'] === 5);
$t->reserve($student, $id, 4);
$edit($seen, ['quantity' => 1]);
$t->check('removing more than is left is refused', (int) $row($id)['quantity_available'] === 1);
