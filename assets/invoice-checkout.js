/* Classic checkout only. Blocks owns its fields and is validated server-side. */
(function () {
    "use strict";
    function update() {
        const box = document.getElementById("billing_tosee_invoice_request");
        if (!box) return;
        const field = (key) => document.getElementById(key);
        const legal = field("billing_tosee_customer_type")?.value === "legal";
        const address =
            legal && window.ToseeInvoiceCheckout?.hasCompanyAddress
                ? []
                : ["billing_address_1", "billing_postcode"];
        const keys = ["billing_phone", ...address].concat(
            legal
                ? ["billing_company", "billing_tosee_company_national_id"]
                : ["billing_first_name", "billing_last_name", "billing_tosee_national_id"],
        );
        const ready = keys.every((k) => Boolean(field(k)?.value.trim()));
        box.disabled = !ready && !box.checked;
        let hint = document.getElementById("tosee-invoice-help");
        if (!hint) {
            hint = document.createElement("small");
            hint.id = "tosee-invoice-help";
            hint.setAttribute("role", "status");
            box.closest(".form-row")?.appendChild(hint);
            box.setAttribute("aria-describedby", hint.id);
        }
        hint.textContent = ready
            ? ""
            : "برای انتخاب صورتحساب کامل، اطلاعات هویتی و نشانی صورتحساب را تکمیل کنید.";
    }
    document.addEventListener("input", update);
    document.addEventListener("change", update);
    document.addEventListener("DOMContentLoaded", update);
    if (window.jQuery) window.jQuery(document.body).on("updated_checkout", update);
    update();
})();
