(() => {
    "use strict";
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];
    let opener = null,
        snapshot = [];
    const field = (form, name) => form.querySelector('[name="profile[' + name + ']"]');
    const checked = (form, name) => form.querySelector('[name="profile[' + name + ']"]:checked');
    function valid(form, key) {
        const n = checked(form, "parcel_size"),
            states = $$('[name="profile[states][]"]:checked', form),
            preset = checked(form, "preset")?.value;
        if (key === "nature") return n ? "" : "ماهیت مرسوله را انتخاب کنید.";
        if (key === "province") return states.length ? "" : "حداقل یک استان انتخاب کنید.";
        if (key === "name")
            return field(form, "title").value.trim() ? "" : "نام تنظیمات را وارد کنید.";
        if (key === "price") {
            if (!checked(form, "lead_days")) return "مدت زمان ارسال را انتخاب کنید.";
            for (const k of ["cost", "today_extra", "prep"]) {
                const e = field(form, k);
                if (e.value === "" || !Number.isFinite(Number(e.value)) || Number(e.value) < 0)
                    return "هزینه و زمان باید عددی غیرمنفی باشند.";
            }
            if (!field(form, "accept_until").value) return "پایان پذیرش امروز را وارد کنید.";
            if (
                field(form, "free_enabled").checked &&
                !(Number(field(form, "free_over").value) > 0)
            )
                return "حداقل مبلغ خرید برای ارسال رایگان را وارد کنید.";
            return "";
        }
        if (key === "windows") {
            if (preset === "legacy") return "";
            if (!preset) return "یک الگوی بازه را انتخاب کنید.";
            const active = $$(
                '[data-td-preset="' + preset + '"] input[type=checkbox]:checked',
                form,
            );
            if (!active.length) return "حداقل یک بازه را روشن کنید.";
            for (const e of active) {
                const cap = e.closest(".td-capacity-row").querySelector("input[type=number]");
                if (!Number.isInteger(Number(cap.value)) || Number(cap.value) < 1)
                    return "ظرفیت هر بازهٔ روشن باید عدد صحیح بزرگ‌تر از صفر باشد.";
            }
            return "";
        }
        return "";
    }
    function refresh(form) {
        const preset = checked(form, "preset")?.value;
        $$("[data-td-preset]", form).forEach((e) => {
            e.hidden = e.dataset.tdPreset !== preset;
        });
        $$(".td-capacity-row", form).forEach((e) => {
            const on = e.querySelector("input[type=checkbox]").checked;
            e.classList.toggle("is-enabled", on);
            e.querySelector(".td-field").hidden = !on;
        });
        const type = field(form, "type")?.value;
        const pickup = type === "store_pickup";
        const pickupFields = form.querySelector(".td-pickup-fields"),
            shippingFields = form.querySelector(".td-shipping-fields");
        pickupFields.hidden = pickupFields.disabled = !pickup;
        shippingFields.hidden = shippingFields.disabled = pickup;
        field(form, "pickup_hours").required = pickup;
        form.querySelector("[data-td-free-threshold]").hidden = !field(form, "free_enabled")
            .checked;
        for (const key of ["nature", "province", "windows", "price", "name"]) {
            const error = valid(form, key),
                btn = form.querySelector('[data-td-open="' + key + '"]'),
                sum = form.querySelector('[data-td-summary="' + key + '"]'),
                state = form.querySelector('[data-td-state="' + key + '"]');
            btn.classList.toggle("is-complete", !error);
            btn.querySelector(".td-step-icon").textContent = error ? "!" : "✓";
            state.textContent = error ? "تکمیل نشده ‹" : "تکمیل شده ‹";
            state.classList.toggle("is-complete", !error);
            let text = "تکمیل نشده";
            if (!error) {
                if (key === "nature")
                    text = checked(form, "parcel_size").parentElement.textContent.trim();
                if (key === "province")
                    text =
                        $$('[name="profile[states][]"]:checked', form).length + " استان انتخاب شده";
                if (key === "name") text = field(form, "title").value.trim();
                if (key === "windows")
                    text =
                        preset === "none"
                            ? "بدون رزرو زمان"
                            : preset === "legacy"
                              ? "برنامهٔ قبلی"
                              : preset + " بازه در هر روز";
                if (key === "price")
                    text =
                        (checked(form, "lead_days").value === "0"
                            ? "از همان‌روز"
                            : "از " + checked(form, "lead_days").value + " روز بعد") +
                        "؛ هزینه " +
                        field(form, "cost").value;
            }
            sum.textContent = text;
        }
        const states = $$('[name="profile[states][]"]', form),
            all = form.querySelector("[data-td-all-states]");
        all.checked = states.length > 0 && states.every((e) => e.checked);
        all.indeterminate = !all.checked && states.some((e) => e.checked);
    }
    function close(dialog, cancel) {
        if (cancel)
            for (const [el, value, on] of snapshot) {
                el.value = value;
                el.checked = on;
            }
        dialog.close();
        refresh(dialog.closest("form"));
        opener?.focus();
        snapshot = [];
    }
    document.addEventListener("click", (e) => {
        const open = e.target.closest("[data-td-open]");
        if (open) {
            const form = open.closest("form"),
                d = form.querySelector('[data-td-dialog="' + open.dataset.tdOpen + '"]');
            opener = open;
            snapshot = $$("input,select,textarea", d).map((el) => [el, el.value, el.checked]);
            d.querySelector("[data-td-dialog-error]").textContent = "";
            d.showModal();
            return;
        }
        const cancel = e.target.closest("[data-td-cancel]");
        if (cancel) {
            close(cancel.closest("dialog"), true);
            return;
        }
        const confirm = e.target.closest("[data-td-confirm]");
        if (confirm) {
            const d = confirm.closest("dialog"),
                msg = valid(d.closest("form"), d.dataset.tdDialog);
            d.querySelector("[data-td-dialog-error]").textContent = msg;
            if (!msg) close(d, false);
            return;
        }
        if (
            e.target.closest("[data-td-delete]") &&
            !window.confirm("این تنظیمات حذف شود؟ اطلاعات سفارش‌های گذشته حفظ می‌شوند.")
        )
            e.preventDefault();
    });
    document.addEventListener(
        "cancel",
        (e) => {
            if (e.target.matches(".td-dialog")) {
                e.preventDefault();
                close(e.target, true);
            }
        },
        true,
    );
    document.addEventListener("change", (e) => {
        const form = e.target.closest(".td-profile-form");
        if (!form?.querySelector(".td-steps")) return;
        if (e.target.matches("[data-td-all-states]"))
            $$('[name="profile[states][]"]', form).forEach((x) => (x.checked = e.target.checked));
        refresh(form);
    });
    document.addEventListener("input", (e) => {
        if (e.target.matches("[data-td-province-search]")) {
            const q = e.target.value.trim();
            $$("[data-td-province-row]", e.target.closest("dialog")).forEach(
                (row) => (row.hidden = !row.textContent.includes(q)),
            );
        }
    });
    document.addEventListener(
        "submit",
        (e) => {
            const form = e.target;
            if (
                !form.matches(".td-profile-form") ||
                !form.querySelector(".td-steps") ||
                field(form, "type")?.value === "store_pickup"
            )
                return;
            const dialog = form.querySelector(".td-dialog[open]");
            if (dialog) {
                e.preventDefault();
                const error = valid(form, dialog.dataset.tdDialog);
                dialog.querySelector("[data-td-dialog-error]").textContent = error;
                if (!error) close(dialog, false);
                return;
            }
            for (const key of ["nature", "province", "windows", "price", "name"]) {
                const error = valid(form, key);
                if (error) {
                    e.preventDefault();
                    form.querySelector("[data-td-form-error]").textContent = error;
                    form.querySelector('[data-td-open="' + key + '"]').click();
                    return;
                }
            }
        },
        true,
    );
    function scan() {
        $$(".td-profile-form")
            .filter((f) => f.querySelector(".td-steps"))
            .forEach(refresh);
    }
    scan();
    new MutationObserver((rs) => {
        if (
            rs.some((r) =>
                [...r.addedNodes].some(
                    (n) =>
                        n.nodeType === 1 &&
                        (n.matches?.(".td-profiles") || n.querySelector?.(".td-profiles")),
                ),
            )
        )
            scan();
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
