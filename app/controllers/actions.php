<?php

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'login':
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $attemptKey = login_attempt_key($email);
        if (login_is_blocked($pdo, $attemptKey)) {
            throw new DomainException('Too many sign-in attempts. Please wait 15 minutes and try again.');
        }
        $statement = $pdo->prepare(
            'SELECT id, name, email, password_hash, role, status FROM users WHERE email = ? LIMIT 1'
        );
        $statement->execute([$email]);
        $account = $statement->fetch();

        if (!$account || $account['status'] !== 'active' || !password_verify($password, $account['password_hash'])) {
            record_failed_login($pdo, $attemptKey);
            throw new DomainException('That email and password combination was not accepted.');
        }
        $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = ?')->execute([$attemptKey]);

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $account['id'],
            'name' => $account['name'],
            'email' => $account['email'],
            'role' => $account['role'],
        ];
        $_SESSION['login_loading'] = true;
        redirect('index.php?loading=login');

    case 'register':
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw new DomainException('Enter a name between 2 and 120 characters.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid email address.');
        }
        if (strlen($password) < 10) {
            throw new DomainException('Use a password with at least 10 characters.');
        }

        $statement = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        if ($statement->fetch()) {
            throw new DomainException('An account already uses that email address.');
        }

        $statement = $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')"
        );
        try {
            $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('An account already uses that email address.');
            }
            throw $exception;
        }
        $userId = (int) $pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $userId, 'name' => $name, 'email' => $email, 'role' => 'student'];
        set_flash('success', 'Your student account is ready.');
        redirect('index.php');

    case 'logout':
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        redirect('index.php');

    case 'reserve':
        $user = require_role(['student']);
        $listingId = validate_positive_integer($_POST['listing_id'] ?? null, 'Listing');
        $quantity = validate_positive_integer($_POST['quantity'] ?? 1, 'Quantity');
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                "SELECT l.id, l.provider_id, l.title, l.quantity_available, l.status, l.expires_at
                 FROM listings l JOIN users u ON u.id = l.provider_id AND u.status = 'active' AND u.role = 'provider'
                 WHERE l.id = ? FOR UPDATE"
            );
            $statement->execute([$listingId]);
            $listing = $statement->fetch();
            if (!$listing || $listing['status'] !== 'active' || strtotime($listing['expires_at']) <= time()) {
                throw new DomainException('This food listing is no longer available.');
            }
            if ((int) $listing['quantity_available'] < $quantity) {
                throw new DomainException('There is not enough food available for that quantity.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO reservations (listing_id, user_id, quantity)
                 VALUES (?, ?, ?)'
            );
            $statement->execute([$listingId, $user['id'], $quantity]);
            $reservationId = (int) $pdo->lastInsertId();
            $credentials = create_collection_credentials($reservationId, $appKey);
            $pdo->prepare('UPDATE reservations SET qr_token = ?, pickup_code = ? WHERE id = ?')
                ->execute([$credentials['qr_token'], $credentials['pickup_code'], $reservationId]);
            $remaining = (int) $listing['quantity_available'] - $quantity;
            $status = $remaining === 0 ? 'sold_out' : 'active';
            $pdo->prepare('UPDATE listings SET quantity_available = ?, status = ? WHERE id = ?')
                ->execute([$remaining, $status, $listingId]);
            notify_user($pdo, (int) $listing['provider_id'], 'New food reservation', $quantity . ' item(s) reserved from "' . $listing['title'] . '".');
            notify_user($pdo, (int) $user['id'], 'Reservation confirmed', 'You reserved ' . $quantity . ' item(s) of "' . $listing['title'] . '".');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        set_flash('success', 'Reserved! Open My pickups to show your QR code at collection.');
        redirect('index.php?tab=pickups');

    case 'cancel_reservation':
        $user = require_role(['student']);
        $reservationId = validate_positive_integer($_POST['reservation_id'] ?? null, 'Reservation');
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                "SELECT r.id, r.quantity, r.status, l.id AS listing_id, l.provider_id, l.title, l.status AS listing_status, l.pickup_start, l.expires_at
                 FROM reservations r JOIN listings l ON l.id = r.listing_id
                 WHERE r.id = ? AND r.user_id = ? FOR UPDATE"
            );
            $statement->execute([$reservationId, $user['id']]);
            $reservation = $statement->fetch();
            if (!$reservation || $reservation['status'] !== 'reserved') {
                throw new DomainException('Only a current pickup can be cancelled.');
            }
            if (strtotime($reservation['pickup_start']) <= time()) {
                throw new DomainException('Cancellation closes when the pickup window starts.');
            }
            $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?")
                ->execute([$reservationId]);
            if ($reservation['listing_status'] !== 'expired' && strtotime($reservation['expires_at']) > time()) {
                // Stock returns to the listing; only a sold-out listing changes status.
                $pdo->prepare(
                    "UPDATE listings SET quantity_available = quantity_available + ?,
                     status = IF(status = 'sold_out', 'active', status) WHERE id = ?"
                )->execute([$reservation['quantity'], $reservation['listing_id']]);
            }
            notify_user($pdo, (int) $reservation['provider_id'], 'Reservation cancelled', 'A pickup for "' . $reservation['title'] . '" was cancelled.');
            notify_user($pdo, (int) $user['id'], 'Reservation cancelled', 'Your pickup of "' . $reservation['title'] . '" was cancelled.');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        set_flash('success', 'Your reservation was cancelled.');
        redirect('index.php?tab=pickups');

    case 'save_listing':
        $user = require_role(['provider']);
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $allergenInfo = trim((string) ($_POST['allergen_info'] ?? ''));
        $location = trim((string) ($_POST['pickup_location'] ?? ''));
        $categoryId = validate_positive_integer($_POST['category_id'] ?? null, 'Category');
        // An existing listing may stay at 0 portions while its details are corrected.
        $quantity = $listingId > 0
            ? filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : validate_positive_integer($_POST['quantity'] ?? null, 'Quantity');
        if ($quantity === false) {
            throw new DomainException('Quantity must be a whole number of zero or more.');
        }
        $pickupStart = normalize_datetime_input((string) ($_POST['pickup_start'] ?? ''));
        $expiresAt = normalize_datetime_input((string) ($_POST['expires_at'] ?? ''));
        $priceEnabled = $_POST['price_enabled'] ?? '0';
        if (!in_array($priceEnabled, ['0', '1'], true)) {
            throw new DomainException('Choose whether this listing is free or priced.');
        }
        $unitPrice = $priceEnabled === '1'
            ? validate_positive_amount($_POST['unit_price'] ?? null, 'Unit price', true)
            : '0.00';

        if (
            $title === ''
            || mb_strlen($title) > 160
            || $description === ''
            || mb_strlen($description) > 5000
            || mb_strlen($allergenInfo) > 2000
            || $location === ''
            || mb_strlen($location) > 190
        ) {
            throw new DomainException('Complete the listing details using the stated field limits.');
        }
        $statement = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
        $statement->execute([$categoryId]);
        if (!$statement->fetchColumn()) {
            throw new DomainException('Choose a valid food category.');
        }
        if (!$pickupStart || !$expiresAt || strtotime($expiresAt) <= strtotime($pickupStart) || strtotime($expiresAt) <= time()) {
            throw new DomainException('Choose a pickup start and a later, future expiry deadline.');
        }
        if ($listingId === 0 && strtotime($pickupStart) <= time()) {
            throw new DomainException('Choose a future pickup start and a later expiry deadline.');
        }

        if ($listingId > 0) {
            $pdo->beginTransaction();
            try {
                $statement = $pdo->prepare(
                    "SELECT quantity_available, pickup_start FROM listings
                     WHERE id = ? AND provider_id = ? AND status IN ('active', 'sold_out') FOR UPDATE"
                );
                $statement->execute([$listingId, $user['id']]);
                $current = $statement->fetch();
                if (!$current) {
                    throw new DomainException('That listing cannot be edited.');
                }
                // The form only holds minutes. An unchanged start may already be in the past.
                if (substr($current['pickup_start'], 0, 16) === substr($pickupStart, 0, 16)) {
                    $pickupStart = $current['pickup_start'];
                } elseif (strtotime($pickupStart) <= time()) {
                    throw new DomainException('A new pickup start must be in the future.');
                }
                // Apply the provider's change to the current stock, so reservations made
                // while the form was open are not overwritten.
                $seen = filter_var($_POST['original_quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                $availableQuantity = $seen === false
                    ? $quantity
                    : (int) $current['quantity_available'] + $quantity - $seen;
                if ($availableQuantity < 0) {
                    throw new DomainException('Portions were reserved while you were editing. Reload and check the quantity.');
                }
                $statement = $pdo->prepare(
                    "SELECT COALESCE(SUM(quantity), 0) FROM reservations
                     WHERE listing_id = ? AND status IN ('reserved', 'collected')"
                );
                $statement->execute([$listingId]);
                $allocatedQuantity = (int) $statement->fetchColumn();
                $statement = $pdo->prepare(
                    'SELECT COALESCE(SUM(quantity), 0) FROM redistributions WHERE listing_id = ?'
                );
                $statement->execute([$listingId]);
                $allocatedQuantity += (int) $statement->fetchColumn();
                $pdo->prepare(
                    'UPDATE listings SET title = ?, description = ?, category_id = ?, allergen_info = ?,
                     unit_price = ?, quantity_total = GREATEST(quantity_total, ?), quantity_available = ?,
                     status = ?, pickup_location = ?, pickup_start = ?, expires_at = ? WHERE id = ?'
                )->execute([
                    $title, $description, $categoryId, $allergenInfo, $unitPrice,
                    $availableQuantity + $allocatedQuantity, $availableQuantity,
                    $availableQuantity === 0 ? 'sold_out' : 'active', $location,
                    $pickupStart, $expiresAt, $listingId,
                ]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            set_flash('success', 'The listing has been updated.');
        } else {
            $statement = $pdo->prepare(
                "INSERT INTO listings
                 (provider_id, category_id, title, description, allergen_info, unit_price,
                  quantity_available, quantity_total, pickup_location, pickup_start, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $statement->execute([
                $user['id'], $categoryId, $title, $description, $allergenInfo, $unitPrice, $quantity, $quantity,
                $location, $pickupStart, $expiresAt,
            ]);
            set_flash('success', 'Your food listing is live.');
        }
        redirect('index.php?tab=listings');

    case 'archive_listing':
        $user = require_role(['provider']);
        $listingId = validate_positive_integer($_POST['listing_id'] ?? null, 'Listing');
        $statement = $pdo->prepare(
            "UPDATE listings SET status = 'archived' WHERE id = ? AND provider_id = ? AND status IN ('active', 'sold_out')"
        );
        $statement->execute([$listingId, $user['id']]);
        if (!$statement->rowCount()) {
            throw new DomainException('That listing cannot be archived.');
        }
        set_flash('success', 'The listing has been archived.');
        redirect('index.php?tab=listings');

    case 'report_waste':
        $user = require_login();
        $category = trim((string) ($_POST['category'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $quantity = filter_var($_POST['quantity_kg'] ?? null, FILTER_VALIDATE_FLOAT);
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        if ($category === '' || mb_strlen($category) > 80 || $description === '' || mb_strlen($description) > 5000 || $quantity === false || $quantity <= 0 || $quantity > 999999) {
            throw new DomainException('Enter a category, a positive estimated weight, and a short description.');
        }
        if ($listingId > 0) {
            $check = $pdo->prepare('SELECT id FROM listings WHERE id = ?');
            $check->execute([$listingId]);
            if (!$check->fetch()) {
                throw new DomainException('Choose a valid food listing or leave it unselected.');
            }
        }
        $statement = $pdo->prepare(
            'INSERT INTO waste_reports (reporter_id, listing_id, category, quantity_kg, description)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([$user['id'], $listingId ?: null, $category, $quantity, $description]);
        $coordinators = $pdo->query(
            "SELECT id FROM users WHERE role = 'coordinator' AND status = 'active'"
        )->fetchAll();
        foreach ($coordinators as $coordinator) {
            notify_user($pdo, (int) $coordinator['id'], 'New waste report', $category . ' report submitted by ' . $user['name'] . '.');
        }
        set_flash('success', 'Your report has been sent to the food coordination team.');
        redirect('index.php?tab=waste');

    case 'resolve_waste':
        $user = require_role(['coordinator']);
        $reportId = validate_positive_integer($_POST['report_id'] ?? null, 'Report');
        $notes = trim((string) ($_POST['resolution_notes'] ?? ''));
        if ($notes === '' || mb_strlen($notes) > 2000) {
            throw new DomainException('Add a resolution note of up to 2,000 characters before closing the report.');
        }
        $statement = $pdo->prepare(
            "UPDATE waste_reports SET status = 'resolved', coordinator_id = ?, resolution_notes = ?, resolved_at = NOW()
             WHERE id = ? AND status = 'open'"
        );
        $statement->execute([$user['id'], $notes, $reportId]);
        if (!$statement->rowCount()) {
            throw new DomainException('That report is already resolved or does not exist.');
        }
        $report = $pdo->prepare('SELECT reporter_id, category FROM waste_reports WHERE id = ?');
        $report->execute([$reportId]);
        $resolved = $report->fetch();
        notify_user($pdo, (int) $resolved['reporter_id'], 'Waste report updated', 'Your "' . $resolved['category'] . '" report has been resolved.');
        set_flash('success', 'Waste report closed.');
        redirect('index.php?tab=waste');

    case 'save_coordinator_contact':
        $user = require_role(['coordinator']);
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        $contactType = (string) ($_POST['contact_type'] ?? '');
        $name = trim((string) ($_POST['name'] ?? ''));
        $organizationType = trim((string) ($_POST['organization_type'] ?? ''));
        $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (!in_array($contactType, ['partner', 'recipient', 'volunteer'], true)) {
            throw new DomainException('Choose a valid contact type.');
        }
        if ($name === '' || mb_strlen($name) > 160 || mb_strlen($organizationType) > 80
            || mb_strlen($contactPerson) > 120 || mb_strlen($email) > 190 || mb_strlen($phone) > 40
            || mb_strlen($location) > 190 || mb_strlen($notes) > 4000) {
            throw new DomainException('Complete the contact name and keep each detail within its field limit.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid contact email address.');
        }
        if ($email === '' && $phone === '') {
            throw new DomainException('Add either an email address or a phone number so this contact can be reached.');
        }
        if ($contactId > 0) {
            $statement = $pdo->prepare(
                'UPDATE coordinator_contacts
                 SET name = ?, organization_type = ?, contact_person = ?, email = ?, phone = ?, location = ?, notes = ?
                 WHERE id = ? AND contact_type = ?'
            );
            $statement->execute([
                $name, $organizationType ?: null, $contactPerson ?: null, $email ?: null,
                $phone ?: null, $location ?: null, $notes ?: null, $contactId, $contactType,
            ]);
            if (!$statement->rowCount()) {
                $exists = $pdo->prepare(
                    'SELECT id FROM coordinator_contacts WHERE id = ? AND contact_type = ?'
                );
                $exists->execute([$contactId, $contactType]);
                if (!$exists->fetch()) {
                    throw new DomainException('That contact does not exist in this contact group.');
                }
            }
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO coordinator_contacts
                 (contact_type, name, organization_type, contact_person, email, phone, location, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $contactType, $name, $organizationType ?: null, $contactPerson ?: null,
                $email ?: null, $phone ?: null, $location ?: null, $notes ?: null, $user['id'],
            ]);
        }
        set_flash('success', $contactId > 0 ? 'Contact details updated.' : 'Contact added to the food network.');
        redirect('index.php?tab=network');

    case 'toggle_coordinator_contact':
        require_role(['coordinator']);
        $contactId = validate_positive_integer($_POST['contact_id'] ?? null, 'Contact');
        $statement = $pdo->prepare(
            "UPDATE coordinator_contacts
             SET status = CASE WHEN status = 'active' THEN 'inactive' ELSE 'active' END
             WHERE id = ?"
        );
        $statement->execute([$contactId]);
        if (!$statement->rowCount()) {
            $exists = $pdo->prepare('SELECT id FROM coordinator_contacts WHERE id = ?');
            $exists->execute([$contactId]);
            if (!$exists->fetch()) {
                throw new DomainException('That contact does not exist.');
            }
        }
        set_flash('success', 'Contact availability updated.');
        redirect('index.php?tab=network');

    case 'save_rescued_food':
        $user = require_role(['coordinator']);
        $partnerId = validate_positive_integer($_POST['partner_id'] ?? null, 'Food partner');
        $sourcePickupStatus = (string) ($_POST['source_pickup_status'] ?? '');
        $sourcePickupAt = normalize_datetime_input((string) ($_POST['source_pickup_at'] ?? ''));
        $foodName = trim((string) ($_POST['food_name'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? ''));
        $unit = (string) ($_POST['unit'] ?? '');
        $quantity = validate_positive_amount(
            $_POST['quantity'] ?? null,
            'Quantity',
            $unit === 'kg'
        );
        $safeUntil = normalize_datetime_input((string) ($_POST['safe_until'] ?? ''));
        $storageType = (string) ($_POST['storage_type'] ?? '');
        $safetyStatus = (string) ($_POST['safety_status'] ?? '');
        $halalStatus = (string) ($_POST['halal_status'] ?? '');
        $temperatureRaw = trim((string) ($_POST['temperature_c'] ?? ''));
        $allergenNotes = trim((string) ($_POST['allergen_notes'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($foodName === '' || mb_strlen($foodName) > 160 || $category === '' || mb_strlen($category) > 60) {
            throw new DomainException('Enter a food name and category within the field limits.');
        }
        if (!in_array($sourcePickupStatus, ['scheduled', 'collected'], true)
            || !in_array($unit, ['portions', 'kg', 'boxes'], true)
            || !in_array($storageType, ['ambient', 'chilled', 'frozen'], true)
            || !in_array($safetyStatus, ['pending', 'passed', 'hold'], true)
            || !in_array($halalStatus, ['not_checked', 'halal', 'not_halal'], true)) {
            throw new DomainException('Choose valid quantity, storage, and food-safety details.');
        }
        if (!$safeUntil || strtotime($safeUntil) <= time()) {
            throw new DomainException('Set a food-safe deadline in the future.');
        }
        if ($sourcePickupStatus === 'scheduled'
            && (!$sourcePickupAt || strtotime($sourcePickupAt) <= time() || strtotime($sourcePickupAt) >= strtotime($safeUntil))) {
            throw new DomainException('Schedule the partner pickup before the safe-until time.');
        }
        $temperature = null;
        if ($temperatureRaw !== '') {
            if (!preg_match('/^-?\d{1,3}(?:\.\d{1,2})?$/', $temperatureRaw)
                || (float) $temperatureRaw < -50 || (float) $temperatureRaw > 100) {
                throw new DomainException('Enter a temperature between -50 and 100 °C, with up to two decimal places.');
            }
            $temperature = number_format((float) $temperatureRaw, 2, '.', '');
        }
        if ($safetyStatus === 'passed' && $storageType !== 'ambient' && $temperature === null) {
            throw new DomainException('Record the chilled or frozen food temperature before marking it safe.');
        }
        if (mb_strlen($allergenNotes) > 4000 || mb_strlen($notes) > 4000) {
            throw new DomainException('Keep food notes within 4,000 characters.');
        }
        $partner = $pdo->prepare(
            "SELECT id FROM coordinator_contacts
             WHERE id = ? AND contact_type = 'partner' AND status = 'active'"
        );
        $partner->execute([$partnerId]);
        if (!$partner->fetch()) {
            throw new DomainException('Choose an active food partner.');
        }
        $pdo->prepare(
            'INSERT INTO rescued_food
             (partner_id, coordinator_id, source_pickup_status, source_pickup_at, source_collected_at,
              food_name, category, quantity_received, quantity_available, unit, safe_until, storage_type,
              temperature_c, temperature_checked_at, safety_status, halal_status, allergen_notes, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $partnerId, $user['id'], $sourcePickupStatus, $sourcePickupStatus === 'scheduled' ? $sourcePickupAt : null,
            $sourcePickupStatus === 'collected' ? date('Y-m-d H:i:s') : null, $foodName, $category, $quantity,
            $sourcePickupStatus === 'collected' ? $quantity : '0', $unit, $safeUntil, $storageType, $temperature,
            $temperature !== null ? date('Y-m-d H:i:s') : null, $safetyStatus, $halalStatus,
            $allergenNotes ?: null, $notes ?: null,
        ]);
        set_flash('success', $sourcePickupStatus === 'scheduled'
            ? 'Food source pickup scheduled. The stock will become available when it is marked collected.'
            : 'Rescued food added to stock.');
        redirect('index.php?tab=stock');

    case 'update_rescued_food':
        require_role(['coordinator']);
        $foodId = validate_positive_integer($_POST['food_id'] ?? null, 'Food stock');
        $safeUntil = normalize_datetime_input((string) ($_POST['safe_until'] ?? ''));
        $sourcePickupAt = normalize_datetime_input((string) ($_POST['source_pickup_at'] ?? ''));
        $storageType = (string) ($_POST['storage_type'] ?? '');
        $safetyStatus = (string) ($_POST['safety_status'] ?? '');
        $halalStatus = (string) ($_POST['halal_status'] ?? '');
        $temperatureRaw = trim((string) ($_POST['temperature_c'] ?? ''));
        $allergenNotes = trim((string) ($_POST['allergen_notes'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (!$safeUntil
            || !in_array($storageType, ['ambient', 'chilled', 'frozen'], true)
            || !in_array($safetyStatus, ['pending', 'passed', 'hold'], true)
            || !in_array($halalStatus, ['not_checked', 'halal', 'not_halal'], true)
            || mb_strlen($allergenNotes) > 4000 || mb_strlen($notes) > 4000) {
            throw new DomainException('Choose valid food-safety details and a valid safe-until time.');
        }
        $temperature = null;
        if ($temperatureRaw !== '') {
            if (!preg_match('/^-?\d{1,3}(?:\.\d{1,2})?$/', $temperatureRaw)
                || (float) $temperatureRaw < -50 || (float) $temperatureRaw > 100) {
                throw new DomainException('Enter a temperature between -50 and 100 °C, with up to two decimal places.');
            }
            $temperature = number_format((float) $temperatureRaw, 2, '.', '');
        }
        if ($safetyStatus === 'passed' && $storageType !== 'ambient' && $temperature === null) {
            throw new DomainException('Record the chilled or frozen food temperature before marking it safe.');
        }
        $pdo->beginTransaction();
        try {
            $source = $pdo->prepare('SELECT source_pickup_status FROM rescued_food WHERE id = ? FOR UPDATE');
            $source->execute([$foodId]);
            $sourcePickupStatus = $source->fetchColumn();
            if ($sourcePickupStatus === false) {
                throw new DomainException('That food stock record does not exist.');
            }
            if ($sourcePickupStatus === 'scheduled'
                && (!$sourcePickupAt || strtotime($sourcePickupAt) <= time() || strtotime($sourcePickupAt) >= strtotime($safeUntil))) {
                throw new DomainException('Schedule the partner pickup before the safe-until time.');
            }
            $plannedQuery = $safetyStatus === 'passed'
                ? 'SELECT COUNT(*) FROM food_distributions WHERE food_id = ? AND status = \'planned\' AND scheduled_at >= ?'
                : 'SELECT COUNT(*) FROM food_distributions WHERE food_id = ? AND status = \'planned\'';
            $plannedStatement = $pdo->prepare($plannedQuery);
            $plannedStatement->execute($safetyStatus === 'passed' ? [$foodId, $safeUntil] : [$foodId]);
            if ((int) $plannedStatement->fetchColumn() > 0) {
                throw new DomainException('Cancel or reschedule planned handoffs before changing this food to an unsafe status or earlier deadline.');
            }
            $statement = $pdo->prepare(
                'UPDATE rescued_food
                 SET safe_until = ?, source_pickup_at = ?, storage_type = ?, temperature_c = ?,
                     temperature_checked_at = ?, safety_status = ?, halal_status = ?, allergen_notes = ?, notes = ?
                 WHERE id = ?'
            );
            $statement->execute([
                $safeUntil, $sourcePickupStatus === 'scheduled' ? $sourcePickupAt : null, $storageType,
                $temperature, $temperature !== null ? date('Y-m-d H:i:s') : null,
                $safetyStatus, $halalStatus, $allergenNotes ?: null, $notes ?: null, $foodId,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        set_flash('success', 'Food-safety details updated.');
        redirect('index.php?tab=stock');

    case 'mark_rescued_food_collected':
        require_role(['coordinator']);
        $foodId = validate_positive_integer($_POST['food_id'] ?? null, 'Food stock');
        $statement = $pdo->prepare(
            "UPDATE rescued_food
             SET source_pickup_status = 'collected', source_collected_at = NOW(),
                 quantity_available = quantity_received
             WHERE id = ? AND source_pickup_status = 'scheduled'"
        );
        $statement->execute([$foodId]);
        if (!$statement->rowCount()) {
            throw new DomainException('That partner pickup is already collected or does not exist.');
        }
        set_flash('success', 'Partner pickup marked collected. Food stock is now recorded in inventory.');
        redirect('index.php?tab=stock');

    case 'cancel_rescued_food_pickup':
        require_role(['coordinator']);
        $foodId = validate_positive_integer($_POST['food_id'] ?? null, 'Food stock');
        $statement = $pdo->prepare(
            "UPDATE rescued_food
             SET source_pickup_status = 'cancelled', source_pickup_at = NULL, quantity_available = 0
             WHERE id = ? AND source_pickup_status = 'scheduled'"
        );
        $statement->execute([$foodId]);
        if (!$statement->rowCount()) {
            throw new DomainException('That partner pickup is no longer scheduled or does not exist.');
        }
        set_flash('success', 'Partner pickup cancelled. No food was added to stock.');
        redirect('index.php?tab=stock');

    case 'plan_food_distribution':
        $user = require_role(['coordinator']);
        $foodId = validate_positive_integer($_POST['food_id'] ?? null, 'Food stock');
        $recipientId = validate_positive_integer($_POST['recipient_id'] ?? null, 'Recipient');
        $volunteerId = (int) ($_POST['volunteer_id'] ?? 0);
        $deliveryMode = (string) ($_POST['delivery_mode'] ?? '');
        $scheduledAt = normalize_datetime_input((string) ($_POST['scheduled_at'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (!in_array($deliveryMode, ['recipient_pickup', 'volunteer_delivery'], true)
            || !$scheduledAt || strtotime($scheduledAt) < time() || mb_strlen($notes) > 4000) {
            throw new DomainException('Choose a future distribution time and valid delivery details.');
        }
        if ($deliveryMode === 'volunteer_delivery' && $volunteerId < 1) {
            throw new DomainException('Choose a volunteer for a scheduled delivery.');
        }

        $pdo->beginTransaction();
        try {
            $food = $pdo->prepare(
                "SELECT id, quantity_available, unit, safe_until FROM rescued_food
                 WHERE id = ? AND source_pickup_status = 'collected'
                   AND safety_status = 'passed' AND safe_until > NOW()
                 FOR UPDATE"
            );
            $food->execute([$foodId]);
            $stock = $food->fetch();
            if (!$stock || (float) $stock['quantity_available'] <= 0) {
                throw new DomainException('This food is not cleared for distribution or has passed its safe-until time.');
            }
            if (strtotime($scheduledAt) >= strtotime($stock['safe_until'])) {
                throw new DomainException('Schedule the handoff before the food safe-until time.');
            }
            $quantity = validate_positive_amount(
                $_POST['quantity'] ?? null,
                'Quantity',
                $stock['unit'] === 'kg'
            );
            if ((float) $stock['quantity_available'] < (float) $quantity) {
                throw new DomainException('There is not enough cleared food stock for this distribution.');
            }
            $recipient = $pdo->prepare(
                "SELECT id FROM coordinator_contacts
                 WHERE id = ? AND contact_type = 'recipient' AND status = 'active'"
            );
            $recipient->execute([$recipientId]);
            if (!$recipient->fetch()) {
                throw new DomainException('Choose an active recipient organization.');
            }
            if ($volunteerId > 0) {
                $volunteer = $pdo->prepare(
                    "SELECT id FROM coordinator_contacts
                     WHERE id = ? AND contact_type = 'volunteer' AND status = 'active'"
                );
                $volunteer->execute([$volunteerId]);
                if (!$volunteer->fetch()) {
                    throw new DomainException('Choose an active volunteer.');
                }
            } else {
                $volunteerId = null;
            }
            $pdo->prepare(
                'UPDATE rescued_food SET quantity_available = quantity_available - ? WHERE id = ?'
            )->execute([$quantity, $foodId]);
            $pdo->prepare(
                'INSERT INTO food_distributions
                 (food_id, recipient_id, volunteer_id, coordinator_id, quantity, delivery_mode, scheduled_at, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $foodId, $recipientId, $volunteerId, $user['id'], $quantity,
                $deliveryMode, $scheduledAt, $notes ?: null,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        set_flash('success', 'Distribution scheduled and food stock reserved.');
        redirect('index.php?tab=distribution');

    case 'complete_food_distribution':
        require_role(['coordinator']);
        $distributionId = validate_positive_integer($_POST['distribution_id'] ?? null, 'Distribution');
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                'SELECT id, food_id, status, scheduled_at
                 FROM food_distributions WHERE id = ? FOR UPDATE'
            );
            $statement->execute([$distributionId]);
            $distribution = $statement->fetch();
            if (!$distribution || $distribution['status'] !== 'planned') {
                throw new DomainException('That distribution is already closed or does not exist.');
            }
            if (strtotime($distribution['scheduled_at']) > time()) {
                throw new DomainException('Mark the handoff delivered only after its scheduled time.');
            }
            $food = $pdo->prepare('SELECT safe_until FROM rescued_food WHERE id = ?');
            $food->execute([$distribution['food_id']]);
            if (strtotime((string) $food->fetchColumn()) <= time()) {
                throw new DomainException('The food safe-until time has passed. Cancel this handoff instead.');
            }
            $pdo->prepare(
                "UPDATE food_distributions SET status = 'completed', completed_at = NOW() WHERE id = ?"
            )->execute([$distributionId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        set_flash('success', 'Distribution marked as delivered.');
        redirect('index.php?tab=distribution');

    case 'cancel_food_distribution':
        require_role(['coordinator']);
        $distributionId = validate_positive_integer($_POST['distribution_id'] ?? null, 'Distribution');
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                "SELECT id, food_id, quantity FROM food_distributions
                 WHERE id = ? AND status = 'planned' FOR UPDATE"
            );
            $statement->execute([$distributionId]);
            $distribution = $statement->fetch();
            if (!$distribution) {
                throw new DomainException('That distribution is already closed or does not exist.');
            }
            $pdo->prepare(
                "UPDATE food_distributions SET status = 'cancelled' WHERE id = ? AND status = 'planned'"
            )->execute([$distributionId]);
            $pdo->prepare(
                'UPDATE rescued_food SET quantity_available = quantity_available + ? WHERE id = ?'
            )->execute([$distribution['quantity'], $distribution['food_id']]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        set_flash('success', 'Distribution cancelled and remaining stock returned to inventory.');
        redirect('index.php?tab=distribution');

    case 'validate_collection':
        $user = require_role(['provider', 'coordinator', 'admin']);
        $method = (string) ($_POST['verification_method'] ?? '');
        $proof = (string) ($_POST['verification_proof'] ?? '');
        $reservationId = resolve_collection_reservation($pdo, $method, $proof, $appKey, $user);
        $reservation = find_collection_reservation($pdo, $reservationId);
        if (!$reservation) {
            throw new DomainException($method === 'manual' ? 'Invalid pickup code.' : 'Invalid QR code.');
        }
        try {
            assert_collection_is_valid($reservation, $user);
        } catch (DomainException $exception) {
            if ($method === 'manual') {
                record_manual_collection_failure($pdo, (int) $user['id']);
            }
            throw $exception;
        }
        json_response([
            'reservation' => [
                'id' => (int) $reservation['id'],
                'student_name' => $reservation['student_name'],
                'food_name' => $reservation['title'],
                'quantity' => (int) $reservation['quantity'],
                'pickup_location' => $reservation['pickup_location'],
                'pickup_time' => format_datetime($reservation['pickup_start']),
                'status' => ucfirst($reservation['status']),
            ],
        ]);

    case 'complete_collection':
        $user = require_role(['provider', 'coordinator', 'admin']);
        $requestedId = validate_positive_integer($_POST['reservation_id'] ?? null, 'Reservation');
        $method = (string) ($_POST['verification_method'] ?? '');
        $proof = (string) ($_POST['verification_proof'] ?? '');
        $reservationId = resolve_collection_reservation($pdo, $method, $proof, $appKey, $user);
        if ($reservationId !== $requestedId) {
            throw new DomainException('The verified reservation no longer matches. Verify it again.');
        }

        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                'SELECT r.id, r.user_id, r.quantity, r.status, student.name AS student_name,
                        l.provider_id, l.title, l.pickup_location, l.pickup_start, l.expires_at
                 FROM reservations r
                 JOIN users student ON student.id = r.user_id
                 JOIN listings l ON l.id = r.listing_id
                 WHERE r.id = ? FOR UPDATE'
            );
            $statement->execute([$reservationId]);
            $reservation = $statement->fetch();
            if (!$reservation) {
                throw new DomainException('This reservation is no longer available.');
            }
            assert_collection_is_valid($reservation, $user);
            $pdo->prepare(
                "UPDATE reservations
                 SET status = 'collected', collected_at = NOW(), collected_by = ?
                 WHERE id = ? AND status = 'reserved'"
            )->execute([$user['id'], $reservationId]);
            if ((int) $pdo->query('SELECT ROW_COUNT()')->fetchColumn() !== 1) {
                throw new DomainException('This reservation has already been collected.');
            }

            $statement = $pdo->prepare(
                'INSERT IGNORE INTO reservation_rewards (reservation_id, provider_id, points)
                 VALUES (?, ?, 10)'
            );
            $statement->execute([$reservationId, $reservation['provider_id']]);
            if ($statement->rowCount() === 1) {
                $pdo->prepare('UPDATE users SET points = points + 10 WHERE id = ?')
                    ->execute([$reservation['provider_id']]);
            }
            notify_user(
                $pdo,
                (int) $reservation['user_id'],
                'Food collected',
                'Your pickup of "' . $reservation['title'] . '" was collected and confirmed.'
            );
            notify_user(
                $pdo,
                (int) $reservation['provider_id'],
                'Student collection confirmed',
                $reservation['student_name'] . ' collected ' . (int) $reservation['quantity']
                    . ' portion(s) of "' . $reservation['title'] . '".'
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        json_response([
            'message' => 'Collection confirmed successfully. The food provider earned 10 recognition points.',
            'reservation_id' => $reservationId,
        ]);

    case 'submit_feedback':
        $user = require_role(['student']);
        $reservationId = validate_positive_integer($_POST['reservation_id'] ?? null, 'Reservation');
        $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $comment = trim((string) ($_POST['comment'] ?? ''));
        if ($rating === false || $comment === '' || mb_strlen($comment) > 2000) {
            throw new DomainException('Choose a rating from 1 to 5 and add a comment of up to 2,000 characters.');
        }
        $statement = $pdo->prepare(
            "SELECT r.id, l.provider_id FROM reservations r JOIN listings l ON l.id = r.listing_id
             WHERE r.id = ? AND r.user_id = ? AND r.status = 'collected'"
        );
        $statement->execute([$reservationId, $user['id']]);
        $reservation = $statement->fetch();
        if (!$reservation) {
            throw new DomainException('Feedback is available only for your completed pickups.');
        }
        $statement = $pdo->prepare(
            'SELECT id FROM feedback WHERE reservation_id = ? LIMIT 1'
        );
        $statement->execute([$reservationId]);
        if ($statement->fetch()) {
            throw new DomainException('Feedback has already been submitted for this pickup.');
        }
        $pdo->prepare(
            'INSERT INTO feedback (reservation_id, user_id, provider_id, rating, comment) VALUES (?, ?, ?, ?, ?)'
        )->execute([$reservationId, $user['id'], $reservation['provider_id'], $rating, $comment]);
        notify_user($pdo, (int) $reservation['provider_id'], 'New pickup feedback', 'A student left feedback for a completed collection.');
        set_flash('success', 'Thanks for sharing your feedback.');
        redirect('index.php?tab=pickups');

    case 'update_user':
        $admin = require_role(['admin']);
        $userId = validate_positive_integer($_POST['user_id'] ?? null, 'User');
        $role = (string) ($_POST['role'] ?? '');
        $status = (string) ($_POST['status'] ?? '');
        if (!in_array($role, ['student', 'provider', 'coordinator', 'admin'], true) || !in_array($status, ['active', 'disabled'], true)) {
            throw new DomainException('Choose a valid role and account status.');
        }
        if ($userId === (int) $admin['id'] && ($role !== 'admin' || $status !== 'active')) {
            throw new DomainException('You cannot disable or demote your own administrator account.');
        }
        $statement = $pdo->prepare('UPDATE users SET role = ?, status = ? WHERE id = ?');
        $statement->execute([$role, $status, $userId]);
        if (!$statement->rowCount()) {
            $exists = $pdo->prepare('SELECT id FROM users WHERE id = ?');
            $exists->execute([$userId]);
            if (!$exists->fetch()) {
                throw new DomainException('That user account does not exist.');
            }
        }
        set_flash('success', 'User account updated.');
        redirect('index.php?tab=users');

    case 'mark_notification_read':
        $user = require_login();
        $notificationId = validate_positive_integer($_POST['notification_id'] ?? null, 'Notification');
        $pdo->prepare(
            'UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL'
        )->execute([$notificationId, $user['id']]);
        redirect('index.php?tab=notifications');

    default:
        throw new DomainException('Unknown form action.');
}
