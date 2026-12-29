const collectionDialog = document.querySelector("#collection-dialog");
const collectionDialogTitle = document.querySelector("#collection-dialog-title");
const collectionDialogMessage = document.querySelector("#collection-dialog-message");
const continueCollectionDialog = document.querySelector("#collection-dialog-continue");

function showCollectionDialog(title, message) {
    if (!collectionDialog || !collectionDialogTitle || !collectionDialogMessage || !message) return;

    collectionDialogTitle.textContent = title;
    collectionDialogMessage.textContent = message;
    if (!collectionDialog.open) collectionDialog.showModal();
}

continueCollectionDialog?.addEventListener("click", () => {
    const refreshStudentPickups = collectionDialog?.dataset.currentRole === "student"
        && collectionDialog.dataset.currentTab === "pickups"
        && collectionDialogTitle?.textContent === "Food collected!";
    collectionDialog?.close();
    if (refreshStudentPickups) window.location.reload();
});

if (collectionDialog?.dataset.popupMessage) {
    showCollectionDialog(
        collectionDialog.dataset.popupTitle || "Success!",
        collectionDialog.dataset.popupMessage,
    );
}

if (collectionDialog) {
    let notificationCursor = Number(collectionDialog.dataset.notificationCursor || 0);

    async function checkCollectionNotifications() {
        if (document.visibilityState === "hidden") return;

        try {
            const response = await fetch(
                `index.php?ajax=collection-notifications&after=${encodeURIComponent(notificationCursor)}`,
                { headers: { Accept: "application/json" }, cache: "no-store" },
            );
            if (!response.ok) {
                if (response.status === 401) return;
                throw new Error(`Notification check failed (${response.status}).`);
            }

            const data = await response.json();
            for (const notification of data.notifications) {
                notificationCursor = Math.max(notificationCursor, Number(notification.id));
                const title = notification.title === "Food collected"
                    ? "Food collected!"
                    : "Collection confirmed!";
                showCollectionDialog(title, notification.message);
            }
        } catch (error) {
            console.error("Could not check FoodLoop collection updates.", error);
        }
    }

    window.setInterval(checkCollectionNotifications, 5000);
    document.addEventListener("visibilitychange", () => {
        if (document.visibilityState === "visible") checkCollectionNotifications();
    });
}

const collectionForm = document.querySelector("#collection-form");
const photoInput = document.querySelector("#qr-photo-input");
const galleryInput = document.querySelector("#qr-gallery-input");
const collectionStatus = document.querySelector("#collection-status");
const resultCard = document.querySelector("#collection-result");
const methodInput = document.querySelector("#verification-method");
const proofInput = document.querySelector("#verification-proof");
const reservationIdInput = document.querySelector("#verified-reservation-id");
const manualCodeInput = document.querySelector("#manual-pickup-code");
const verifyCodeButton = document.querySelector("#verify-pickup-code");
const confirmCollectionButton = document.querySelector("#confirm-collection");
const cancelVerificationButton = document.querySelector("#cancel-verification");
const photoButton = document.querySelector("#take-qr-photo");
const galleryButton = document.querySelector("#choose-qr-image");

function setCollectionBusy(isBusy, message = "") {
    if (collectionStatus) {
        collectionStatus.textContent = message;
        collectionStatus.classList.toggle("collection-status-error", !isBusy && /invalid|unauthorised|not authorised|cancelled|collected|expired|outside|unable|failure|could not|too many/i.test(message));
        collectionStatus.classList.toggle("collection-status-success", !isBusy && /^Collection confirmed/i.test(message));
        collectionStatus.classList.toggle("collection-status-warning", !isBusy && /wait 15 minutes|enter the pickup code|verify a qr image/i.test(message));
    }
    [photoButton, galleryButton, verifyCodeButton, confirmCollectionButton, cancelVerificationButton]
        .forEach((button) => {
            if (button) button.disabled = isBusy;
        });
}

function showReservation(reservation, method, proof) {
    if (!resultCard || !methodInput || !proofInput || !reservationIdInput) return;

    for (const [field, value] of Object.entries(reservation)) {
        const target = resultCard.querySelector(`[data-reservation-field="${field}"]`);
        if (target) target.textContent = String(value);
    }
    methodInput.value = method;
    proofInput.value = proof;
    reservationIdInput.value = String(reservation.id);
    resultCard.hidden = false;
    if (collectionStatus) collectionStatus.textContent = "";
    confirmCollectionButton?.focus();
}

async function postCollection(action, method, proof) {
    if (!collectionForm) return null;

    const formData = new FormData(collectionForm);
    formData.set("action", action);
    formData.set("verification_method", method);
    formData.set("verification_proof", proof);

    let response;
    try {
        response = await fetch("index.php", {
            method: "POST",
            body: formData,
            headers: { Accept: "application/json" },
            cache: "no-store",
        });
    } catch {
        throw new Error("Network or server connection failure. Check the connection and try again.");
    }

    let data;
    try {
        data = await response.json();
    } catch {
        throw new Error("Network or server connection failure. Check the connection and try again.");
    }
    if (!response.ok) throw new Error(data.error || "The server could not verify this reservation.");
    return data;
}

async function verifyReservation(method, proof) {
    setCollectionBusy(true, method === "qr" ? "Validating QR code..." : "Validating pickup code...");
    if (resultCard) resultCard.hidden = true;
    try {
        const data = await postCollection("validate_collection", method, proof);
        showReservation(data.reservation, method, proof);
    } catch (error) {
        setCollectionBusy(false, error.message);
    } finally {
        setCollectionBusy(false, collectionStatus?.textContent || "");
    }
}

async function decodeQrFile(file) {
    if (!file) return;
    if (typeof window.Html5Qrcode !== "function") {
        setCollectionBusy(false, "The QR image decoder could not load. Refresh the page or enter the pickup code.");
        return;
    }

    setCollectionBusy(true, "Reading QR image on this device...");
    try {
        const reader = new window.Html5Qrcode("qr-reader", { verbose: false });
        const token = await reader.scanFile(file, false);
        await verifyReservation("qr", token);
    } catch {
        setCollectionBusy(false, "Unable to read QR image. Please try again.");
    } finally {
        if (photoInput) photoInput.value = "";
        if (galleryInput) galleryInput.value = "";
    }
}

photoButton?.addEventListener("click", () => photoInput?.click());
galleryButton?.addEventListener("click", () => galleryInput?.click());
photoInput?.addEventListener("change", () => decodeQrFile(photoInput.files?.[0]));
galleryInput?.addEventListener("change", () => decodeQrFile(galleryInput.files?.[0]));

verifyCodeButton?.addEventListener("click", () => {
    const code = manualCodeInput?.value.trim() || "";
    if (!code) {
        setCollectionBusy(false, "Enter the pickup code shown below the student's QR code.");
        manualCodeInput?.focus();
        return;
    }
    verifyReservation("manual", code);
});

manualCodeInput?.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
        event.preventDefault();
        verifyCodeButton?.click();
    }
});

confirmCollectionButton?.addEventListener("click", async () => {
    const reservationId = reservationIdInput?.value || "";
    const method = methodInput?.value || "";
    const proof = proofInput?.value || "";
    if (!reservationId || !method || !proof) {
        setCollectionBusy(false, "Verify a QR image or pickup code before confirming collection.");
        return;
    }

    setCollectionBusy(true, "Confirming collection...");
    try {
        const data = await postCollection("complete_collection", method, proof);
        const pendingRow = document.querySelector(`[data-reservation-row="${data.reservation_id}"]`);
        pendingRow?.remove();
        if (pendingRow && !document.querySelector("[data-reservation-row]")) {
            const table = pendingRow.closest(".table-wrap");
            if (table) {
                const emptyMessage = document.createElement("div");
                emptyMessage.className = "empty-panel";
                emptyMessage.textContent = "No reserved pickups are waiting for confirmation.";
                table.replaceWith(emptyMessage);
            }
        }
        if (resultCard) resultCard.hidden = true;
        if (manualCodeInput) manualCodeInput.value = "";
        methodInput.value = "";
        proofInput.value = "";
        reservationIdInput.value = "";
        setCollectionBusy(false, data.message);
        showCollectionDialog("Collection confirmed!", data.message);
    } catch (error) {
        setCollectionBusy(false, error.message);
    }
});

cancelVerificationButton?.addEventListener("click", () => {
    if (resultCard) resultCard.hidden = true;
    if (methodInput) methodInput.value = "";
    if (proofInput) proofInput.value = "";
    if (reservationIdInput) reservationIdInput.value = "";
    if (collectionStatus) collectionStatus.textContent = "";
});

document.querySelectorAll("[data-price-toggle]").forEach((button) => {
    const form = button.closest("form");
    const priceEnabledInput = form?.querySelector('[name="price_enabled"]');
    const priceFields = form?.querySelector("[data-price-fields]");
    const priceInput = form?.querySelector('[name="unit_price"]');
    if (!priceEnabledInput || !priceFields || !priceInput) return;

    const setPriceEnabled = (enabled) => {
        priceEnabledInput.value = enabled ? "1" : "0";
        priceFields.hidden = !enabled;
        priceInput.disabled = !enabled;
        priceInput.required = enabled;
        button.textContent = enabled ? "Keep it free" : "Set a price";
        button.setAttribute("aria-expanded", String(enabled));
    };

    setPriceEnabled(priceEnabledInput.value === "1");
    button.addEventListener("click", () => {
        setPriceEnabled(priceEnabledInput.value !== "1");
    });
});
