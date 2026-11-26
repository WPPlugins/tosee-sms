/* Tosee guided UI. Form submission, totals, coupons and payment remain WooCommerce-owned. */
(($) => {
    "use strict";
    const cfg = window.ToseeCommerce || {},
        form = document.querySelector("form.checkout"),
        steps = document.querySelector(".tsc-stepper"),
        actions = document.querySelector(".tsc-step-actions");
    let rows = cfg.rows || {},
        rawRows = cfg.rawRows || {};
    function quantityControls() {
        document.querySelectorAll("body.tosee-commerce-ui .quantity input.qty").forEach((input) => {
            if (input.dataset.tscQuantity) return;
            input.dataset.tscQuantity = "1";
            for (const [symbol, amount, label] of [
                ["−", -1, "کاهش تعداد"],
                ["+", 1, "افزایش تعداد"],
            ]) {
                const b = document.createElement("button");
                b.type = "button";
                b.className = "tsc-quantity";
                b.textContent = symbol;
                b.setAttribute("aria-label", label);
                b.addEventListener("click", () => {
                    try {
                        if (amount > 0) input.stepUp();
                        else input.stepDown();
                        input.dispatchEvent(new Event("change", { bubbles: true }));
                    } catch {
                        input.focus();
                    }
                });
                if (amount < 0) input.before(b);
                else input.after(b);
            }
        });
    }
    quantityControls();
    $(document.body).on("updated_wc_div", quantityControls);
    if (!form || !steps || !actions || !cfg.checkout) return;
    const details = form.querySelector("#customer_details"),
        review = form.querySelector("#order_review");
    if (!details || !review) return;
    let current = 1,
        busy = false,
        applying = false;
    const next = actions.querySelector("[data-tsc-next]"),
        prev = actions.querySelector("[data-tsc-prev]"),
        status = actions.querySelector("[data-tsc-status]");
    const summary = document.createElement("section");
    summary.className = "tsc-recipient-summary";
    summary.setAttribute("aria-label", "مشخصات تحویل");
    review.before(summary);
    if (Number(cfg.guided) !== 0) {
        form.classList.add("tsc-guided");
        steps.hidden = false;
        actions.hidden = false;
    }
    if (!cfg.shipping)
        steps.querySelector('[data-tsc-step="1"] span').textContent = "اطلاعات خریدار";
    const visibleSteps = cfg.shipping ? [1, 2, 3] : [1, 3];
    steps.querySelectorAll("[data-tsc-step]").forEach((button) => {
        const index = visibleSteps.indexOf(Number(button.dataset.tscStep));
        button.hidden = index < 0;
        if (index >= 0) {
            button.querySelector("b").textContent = String(index + 1);
            button.setAttribute(
                "aria-label",
                "مرحله " +
                    (index + 1) +
                    " از " +
                    visibleSteps.length +
                    "، " +
                    button.querySelector("span").textContent,
            );
        }
    });

    const sameBilling = form.querySelector("[name=tosee_billing_same_delivery]");
    const invoiceAddress = form.querySelector("[data-tsc-invoice-address]");
    let invoiceAddressOpen = !!form.querySelector("[name=billing_tosee_invoice_request]")?.checked;
    if (cfg.virtual) {
        const heading = form.querySelector(".woocommerce-billing-fields > h3");
        if (heading) heading.textContent = "اطلاعات خریدار";
        if (invoiceAddress) {
            invoiceAddress.hidden = false;
            invoiceAddress.addEventListener("click", () => {
                invoiceAddressOpen = !invoiceAddressOpen;
                syncBilling();
            });
        }
    }
    function syncVirtualAddress() {
        if (!cfg.virtual) return;
        const show =
            invoiceAddressOpen ||
            !!form.querySelector("[name=billing_tosee_invoice_request]")?.checked;
        form.querySelectorAll(".tsc-virtual-invoice-address").forEach((row) => {
            row.hidden = !show;
            // Woo address-i18n can reapply country-specific required flags on change.
            row.classList.remove("validate-required");
            row.querySelectorAll("input,select,textarea").forEach((input) => {
                input.required = false;
                input.setAttribute("aria-required", "false");
            });
        });
        if (invoiceAddress) {
            invoiceAddress.disabled = !!form.querySelector("[name=billing_tosee_invoice_request]")
                ?.checked;
            invoiceAddress.setAttribute("aria-expanded", String(show));
            invoiceAddress.textContent = show
                ? "بستن نشانی فاکتور رسمی"
                : "تکمیل نشانی برای فاکتور رسمی";
        }
    }

    function syncBilling() {
        const separate = form.querySelector("[name=ship_to_different_address]")?.checked;
        const same = !!cfg.shipping && !!separate;
        for (const key of ["country", "state", "city", "address_1", "address_2", "postcode"]) {
            const row = form.querySelector("#billing_" + key + "_field"),
                billing = form.elements.namedItem("billing_" + key),
                shipping = form.elements.namedItem("shipping_" + key);
            if (row) row.hidden = same;
            if (same && billing && shipping) {
                billing.value = shipping.value;
            }
        }
        syncVirtualAddress();
    }
    let draftTimer;
    function scheduleDraft(e) {
        if (
            !/^(billing_|shipping_|ship_to_different_address|tosee_billing_same_delivery)/.test(
                e.target.name || "",
            )
        )
            return;
        clearTimeout(draftTimer);
        draftTimer = setTimeout(() => {
            syncBilling();
            $(document.body).trigger("update_checkout");
        }, 350);
    }
    form.addEventListener("input", scheduleDraft);
    form.addEventListener("change", scheduleDraft);
    form.addEventListener("change", syncBilling);
    $(document.body).on("update_checkout updated_checkout country_to_state_changed", syncBilling);
    function textField(name) {
        return form.elements.namedItem(name)?.value || "";
    }
    function refreshSummary() {
        summary.replaceChildren();
        const prefix = form.querySelector("[name=ship_to_different_address]")?.checked
            ? "shipping"
            : "billing";
        const h = document.createElement("strong");
        h.textContent = cfg.shipping ? "تحویل به گیرنده" : "اطلاعات خریدار";
        summary.append(h);
        const p = document.createElement("p");
        p.textContent = [
            textField(prefix + "_first_name"),
            textField(prefix + "_last_name"),
            textField(prefix + "_city"),
            textField(prefix + "_address_1"),
            textField(prefix + "_address_2"),
        ]
            .filter(Boolean)
            .join("، ");
        summary.append(p);
        const edit = document.createElement("button");
        edit.type = "button";
        edit.className = "tsc-secondary";
        edit.textContent = "ویرایش مشخصات";
        edit.addEventListener("click", () => go(1));
        summary.append(edit);
    }
    function go(step) {
        if (Number(cfg.guided) === 0) {
            current = 3;
            summary.hidden = true;
            return;
        }
        current = step;
        form.dataset.tscStep = String(step);
        steps.querySelectorAll("[data-tsc-step]").forEach((b) => {
            b.setAttribute("aria-current", +b.dataset.tscStep === step ? "step" : "false");
            b.classList.toggle("is-complete", +b.dataset.tscStep < step);
        });
        prev.hidden = step === 1;
        next.hidden = step === 3;
        next.textContent =
            step === 1 && cfg.shipping ? "ادامه: روش ارسال" : "ادامه: بازبینی و پرداخت";
        refreshSummary();
        summary.hidden = step === 1;
        status.textContent = "";
    }
    function validDetails() {
        syncBilling();
        for (const row of details.querySelectorAll(".validate-required")) {
            const input = row.querySelector("input:not([type=hidden]),select,textarea");
            if (!input || input.disabled || !input.getClientRects().length) continue;
            if (
                !input.value.trim() ||
                input.validity?.typeMismatch ||
                input.validity?.patternMismatch
            ) {
                input.focus();
                row.classList.add("woocommerce-invalid");
                status.textContent =
                    "لطفاً " +
                    (row.querySelector("label")?.textContent.replace("*", "").trim() ||
                        "اطلاعات ضروری") +
                    " را کامل کنید.";
                return false;
            }
        }
        return true;
    }
    function advance() {
        if (busy) {
            status.textContent = "در حال محاسبه مبلغ و روش‌های ارسال…";
            return;
        }
        if (current === 1 && !validDetails()) return;
        if (current === 2) {
            if (
                !document.dispatchEvent(new Event("tosee:validate-delivery", { cancelable: true }))
            ) {
                status.textContent = "زمان تحویل را انتخاب کنید و منتظر تأیید ظرفیت بمانید.";
                return;
            }
            const shippingGroups = new Map();
            review.querySelectorAll('[name^="shipping_method["]').forEach((i) => {
                if (!shippingGroups.has(i.name)) shippingGroups.set(i.name, []);
                shippingGroups.get(i.name).push(i);
            });
            if (
                !shippingGroups.size ||
                [...shippingGroups.values()].some(
                    (group) => !group.some((i) => i.type === "hidden" || i.checked),
                )
            ) {
                status.textContent = "برای مقصد انتخابی، روش ارسال معتبر انتخاب کنید.";
                return;
            }
        }
        go(current === 1 && cfg.shipping ? 2 : 3);
        steps.scrollIntoView({ block: "start", behavior: "smooth" });
    }
    next.addEventListener("click", advance);
    prev.addEventListener("click", () => go(current === 3 && cfg.shipping ? 2 : 1));
    steps.addEventListener("click", (e) => {
        const b = e.target.closest("[data-tsc-step]");
        if (!b) return;
        const n = +b.dataset.tscStep;
        if (n < current) go(n);
        else if (n > current) advance();
    });
    form.addEventListener(
        "submit",
        (e) => {
            if (current !== 3) {
                e.preventDefault();
                e.stopImmediatePropagation();
                advance();
            }
        },
        true,
    );
    $(document.body)
        .on("update_checkout", () => {
            busy = true;
            next.disabled = true;
        })
        .on("updated_checkout", () => {
            busy = false;
            next.disabled = false;
            refreshSummary();
        })
        .on("checkout_error", () => {
            busy = false;
            next.disabled = false;
            if (details.querySelector(".woocommerce-invalid")) go(1);
            else go(3);
        });
    function setField(name, value) {
        const el = form.elements.namedItem(name);
        if (!el) return;
        el.value = value || "";
        $(el).trigger("change");
    }
    function selectAddress(a, id) {
        applying = true;
        const separate = form.querySelector("[name=ship_to_different_address]");
        if (separate && !separate.checked) {
            separate.checked = true;
            $(separate).trigger("change");
        }
        const prefix = separate ? "shipping" : "billing";
        setField(prefix + "_country", a.country);
        setField(prefix + "_state", a.state);
        for (const k of [
            "first_name",
            "last_name",
            "city",
            "address_1",
            "address_2",
            "postcode",
            "phone",
        ])
            setField(prefix + "_" + k, a[k]);
        const hidden = form.elements.namedItem("tosee_address_id");
        if (hidden) hidden.value = id || "";
        form.querySelectorAll("[name=tosee_address_choice]").forEach(
            (r) => (r.checked = r.value === id),
        );
        applying = false;
        syncBilling();
        refreshSummary();
        $(document.body).trigger("update_checkout");
    }
    function renderRows() {
        const list = form.querySelector("[data-tsc-address-list]");
        if (!list) return;
        list.replaceChildren();
        for (const [id, a] of Object.entries(rows)) {
            const label = document.createElement("label");
            label.className = "tsc-address-choice";
            const r = document.createElement("input");
            r.type = "radio";
            r.name = "tosee_address_choice";
            r.value = id;
            const span = document.createElement("span"),
                title = document.createElement("strong"),
                address = document.createElement("small"),
                recipient = document.createElement("small");
            title.textContent = a.label;
            address.textContent = [a.city, a.address_1, a.address_2].filter(Boolean).join("، ");
            recipient.textContent = [a.first_name, a.last_name, a.phone].filter(Boolean).join(" ");
            span.append(title, address, recipient);
            const b = document.createElement("button");
            b.type = "button";
            b.dataset.tscEdit = id;
            b.textContent = "ویرایش";
            label.append(r, span, b);
            list.append(label);
        }
    }
    form.addEventListener("change", (e) => {
        if (e.target.name === "tosee_address_choice" && rows[e.target.value])
            selectAddress(rows[e.target.value], e.target.value);
        else if (
            !applying &&
            /^(shipping|billing)_(first_name|last_name|country|state|city|address_1|address_2|postcode|phone)$/.test(
                e.target.name,
            ) &&
            e.target.name.startsWith(
                form.querySelector("[name=ship_to_different_address]")?.checked
                    ? "shipping_"
                    : "billing_",
            )
        ) {
            const selected = form.elements.namedItem("tosee_address_id"),
                a = rows[selected?.value],
                prefix = form.querySelector("[name=ship_to_different_address]")?.checked
                    ? "shipping"
                    : "billing";
            const matches =
                a &&
                [
                    "first_name",
                    "last_name",
                    "country",
                    "state",
                    "city",
                    "address_1",
                    "address_2",
                    "postcode",
                    "phone",
                ].every(
                    (k) =>
                        String(form.elements.namedItem(prefix + "_" + k)?.value || "").trim() ===
                        String(a[k] || "").trim(),
                );
            if (!matches) {
                if (selected) selected.value = "";
                form.querySelectorAll("[name=tosee_address_choice]").forEach(
                    (r) => (r.checked = false),
                );
            }
        }
    });
    form.querySelectorAll("[data-tsc-add],[data-tsc-edit]").forEach((b) => (b.hidden = false));
    form.addEventListener("click", (e) => {
        const add = e.target.closest("[data-tsc-add]"),
            edit = e.target.closest("[data-tsc-edit]");
        if (add || edit) {
            e.preventDefault();
            const id = edit?.dataset.tscEdit;
            document.dispatchEvent(
                new CustomEvent("tosee:address-open", { detail: { id, address: rawRows[id] } }),
            );
        }
    });
    document.addEventListener("tosee:address-saved", (e) => {
        rows = e.detail.rows;
        rawRows = e.detail.rawRows;
        renderRows();
        selectAddress(e.detail.address, e.detail.id);
    });
    // Resume draft values. Server pre-fills the selected/default address on first visit.
    syncBilling();
    go(1);
})(jQuery);
