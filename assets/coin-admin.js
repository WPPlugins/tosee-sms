(() => {
    "use strict";
    const root = document.querySelector("[data-tly-editor]");
    if (!root) return;
    const form = root.closest("form"),
        kind = root.dataset.coinKind,
        unit = root.dataset.coinUnit || "سکه",
        money = root.dataset.coinCurrency;
    const get = (n) => form.elements.namedItem(n),
        val = (n) => get(n)?.value ?? "",
        num = (n) => Number(val(n)),
        fmt = (n) => new Intl.NumberFormat("fa-IR", { maximumFractionDigits: 2 }).format(n);
    const dialogs = [...root.querySelectorAll("[data-coin-dialog]")],
        confirmed = new Set(),
        snapshots = new Map();
    let opener = null;
    const eventNotes = {
        order: "هر سفارش پرداخت‌شده، پس از رسیدن به وضعیت تعیین‌شده در تنظیمات پایه، بررسی می‌شود.",
        first_order: "فقط نخستین خرید واجد شرایط مشتری پاداش می‌گیرد.",
        products: "محصولات را در مرحله شرایط از روی نام انتخاب کنید.",
        category: "دسته‌ها را در مرحله شرایط از روی نام انتخاب کنید.",
        count: "تعداد خریدهای واجد شرایط مشتری جمع می‌شود تا به هدف برسد.",
        spend: "مبلغ خریدهای واجد شرایط مشتری جمع می‌شود تا به هدف برسد.",
        review: "دیدگاه تأییدشده برای محصول خریداری‌شده؛ هر مشتری برای هر محصول یک‌بار.",
        profile: "تکمیل حساب یعنی نام، نام خانوادگی و ایمیل معتبر.",
    };
    const titles = {
        activity: kind === "reward" ? "نوع جایزه" : "فعالیت مشتری",
        amount: kind === "reward" ? "هزینه سکه و مقدار جایزه" : "مقدار سکه",
        conditions: "شرایط",
        name: "نام و انتشار",
    };
    function show(n, on) {
        const row = root.querySelector('[data-tly-field="' + n + '"]');
        if (row) row.hidden = !on;
    }
    function fieldLabel(n, text) {
        const span = root.querySelector('[data-tly-field="' + n + '"]>span');
        if (span) span.textContent = text;
    }
    function validNumber(n, min = 0, integer = false, max = 1e9) {
        const el = get(n);
        return (
            !!el &&
            val(n) !== "" &&
            Number.isFinite(num(n)) &&
            num(n) >= min &&
            num(n) <= max &&
            (!integer || Number.isInteger(num(n)))
        );
    }
    function state(step) {
        const event = val("event"),
            threshold = ["count", "spend"].includes(event),
            monetary = !["review", "profile"].includes(event);
        if (step === "activity")
            return kind === "reward"
                ? ["percent", "fixed_cart", "free_shipping"].includes(val("reward_type"))
                : !!val("event");
        if (step === "amount") {
            if (kind === "reward")
                return (
                    validNumber("cost", 1, true) &&
                    validNumber("valid_days", 1, true) &&
                    (val("reward_type") === "free_shipping" ||
                        validNumber(
                            "value",
                            Number.MIN_VALUE,
                            false,
                            val("reward_type") === "percent" ? 100 : 1e9,
                        ))
                );
            return (
                validNumber("points", 1, true) &&
                (!(kind === "mission" || threshold) ||
                    validNumber("target", 1, event !== "spend")) &&
                (!(kind === "rule" && monetary && !threshold && val("calculation") === "amount") ||
                    validNumber("unit_amount", Number.MIN_VALUE))
            );
        }
        if (step === "conditions") {
            if (!validNumber("limit", 1, true) || !validNumber("minimum")) return false;
            if (kind !== "reward" && !validNumber("window_days", 0, true)) return false;
            if (event === "products" && !val("products")) return false;
            if (event === "category" && !val("categories")) return false;
            return true;
        }
        return val("title").trim().length > 0;
    }
    function refresh() {
        const event = val("event"),
            monetary = !["review", "profile"].includes(event),
            threshold = ["count", "spend"].includes(event),
            mode = val("calculation");
        if (kind === "reward") {
            show("value", val("reward_type") !== "free_shipping");
            fieldLabel(
                "value",
                val("reward_type") === "percent" ? "چند درصد تخفیف؟" : "چند " + money + " تخفیف؟",
            );
        } else {
            show("calculation", kind === "rule" && monetary && !threshold);
            show("unit_amount", kind === "rule" && monetary && !threshold && mode === "amount");
            show("target", kind === "mission" || threshold);
            fieldLabel(
                "target",
                event === "spend"
                    ? "مجموع خرید به چند " + money + " برسد؟"
                    : event === "review"
                      ? "چند دیدگاه تأییدشده؟"
                      : event === "profile"
                        ? "چند بار تکمیل حساب؟ (۱ وارد کنید)"
                        : "بعد از چند خرید؟",
            );
            for (const n of ["minimum", "products", "categories", "basis", "tax", "shipping"])
                show(n, monetary);
            show("window_days", kind === "mission" || threshold);
            const note = root.querySelector("[data-coin-event-note]");
            if (note)
                note.textContent =
                    eventNotes[event] || "فعالیت انتخاب‌شده طبق شرایط افزونه بررسی می‌شود.";
        }
        const filters = root.querySelector("[data-coin-filter-area]");
        if (filters) {
            filters.hidden = kind !== "reward" && !monetary;
            if (["products", "category"].includes(event)) filters.open = true;
        }
        const filter = root.querySelector("[data-coin-filter-note]");
        if (filter) filter.hidden = kind !== "reward" && !monetary;
        let activity =
            kind === "reward"
                ? get("reward_type").selectedOptions[0].textContent
                : get("event").selectedOptions[0].textContent;
        let amount = "",
            preview = "",
            benefit = "";
        if (kind === "reward") {
            benefit =
                val("reward_type") === "percent"
                    ? fmt(num("value")) + "٪ تخفیف"
                    : val("reward_type") === "fixed_cart"
                      ? fmt(num("value")) + " " + money + " تخفیف"
                      : "کوپن ارسال رایگان";
            amount = fmt(num("cost")) + " " + unit + " برای " + benefit;
            preview =
                "مشتری " +
                fmt(num("cost")) +
                " " +
                unit +
                " خرج می‌کند و " +
                benefit +
                " می‌گیرد. کوپن تا " +
                fmt(num("valid_days")) +
                " روز پس از دریافت اعتبار دارد.";
            if (val("reward_type") === "free_shipping")
                preview += " روش ارسال رایگانِ پذیرنده کوپن باید در تنظیمات حمل‌ونقل فعال باشد.";
        } else {
            amount = fmt(num("points")) + " " + unit;
            if (kind === "mission" || threshold) {
                const target =
                    fmt(num("target")) +
                    (event === "spend"
                        ? " " + money
                        : event === "review"
                          ? " دیدگاه"
                          : event === "profile"
                            ? " بار تکمیل حساب"
                            : " خرید");
                amount = "هدف " + target + "؛ پاداش " + amount;
                preview =
                    "بعد از " +
                    target +
                    " واجد شرایط، " +
                    fmt(num("points")) +
                    " " +
                    unit +
                    " پاداش داده می‌شود.";
            } else if (monetary && mode === "amount") {
                amount = "هر " + fmt(num("unit_amount")) + " " + money + "، " + amount;
                preview =
                    "به‌ازای هر " +
                    fmt(num("unit_amount")) +
                    " " +
                    money +
                    " کامل از مبلغ خرید، " +
                    fmt(num("points")) +
                    " " +
                    unit +
                    " داده می‌شود. بخش ناقص محاسبه نمی‌شود.";
            } else preview = activity + "، " + amount + " پاداش دارد.";
            if (num("window_days") > 0 && (kind === "mission" || threshold))
                preview += " خریدهای " + fmt(num("window_days")) + " روز گذشته بررسی می‌شوند.";
        }
        if (!get("active").checked) preview += " این مورد پس از ذخیره غیرفعال می‌ماند.";
        const summaries = {
            activity,
            amount,
            conditions:
                num("minimum") > 0
                    ? "حداقل خرید " + fmt(num("minimum")) + " " + money
                    : "بدون حداقل خرید",
            name: val("title").trim() || "یک نام وارد کنید",
        };
        if (val("products") || val("categories"))
            summaries.conditions += "؛ محدود به انتخاب‌های شما";
        for (const step of Object.keys(titles)) {
            const ok = state(step),
                button = root.querySelector('[data-coin-open="' + step + '"]');
            button.dataset.valid = ok ? "1" : "0";
            button.dataset.confirmed = confirmed.has(step) ? "1" : "0";
            root.querySelector('[data-coin-summary="' + step + '"]').textContent = summaries[step];
            root.querySelector('[data-coin-state="' + step + '"]').textContent = !ok
                ? "تکمیل کن"
                : confirmed.has(step)
                  ? "تأیید شد"
                  : "بررسی کن";
        }
        root.querySelector("[data-coin-preview-title]").textContent =
            val("title") || "پیش‌نمایش " + (kind === "reward" ? "جایزه" : "پاداش");
        root.querySelector("[data-coin-preview]").textContent = preview;
        const sample = root.querySelector("[data-coin-sample]");
        sample.hidden = kind !== "rule" || !monetary || threshold;
        if (!sample.hidden) {
            const a = Number(root.querySelector("[data-coin-sample-amount]").value);
            let p = 0;
            if (Number.isFinite(a) && a >= num("minimum"))
                p =
                    mode === "amount"
                        ? num("unit_amount") > 0
                            ? Math.floor(a / num("unit_amount")) * num("points")
                            : 0
                        : num("points");
            if (num("cap") > 0) p = Math.min(p, num("cap"));
            root.querySelector("[data-coin-sample-result]").textContent =
                "پاداش این خرید نمونه: " + fmt(p) + " " + unit;
        }
    }
    function open(step) {
        const d = dialogs.find((d) => d.dataset.coinDialog === step);
        if (!d) return;
        opener = root.querySelector('[data-coin-open="' + step + '"]');
        snapshots.set(
            d,
            [...d.querySelectorAll("input,select,textarea")].map((el) => [
                el,
                el.value,
                el.checked,
            ]),
        );
        d._chips = [...d.querySelectorAll("[data-coin-selected]")].map((el) => [el, el.innerHTML]);
        d.querySelector("[data-coin-error]").textContent = "";
        d.showModal();
    }
    function close(d, cancel) {
        if (cancel) {
            for (const [el, v, c] of snapshots.get(d) || []) {
                el.value = v;
                el.checked = c;
            }
            for (const [el, html] of d._chips || []) el.innerHTML = html;
            refresh();
        }
        d.close();
        opener?.focus();
    }
    root.addEventListener("click", (e) => {
        const launch = e.target.closest("[data-coin-open]");
        if (launch) {
            open(launch.dataset.coinOpen);
            return;
        }
        const d = e.target.closest("dialog");
        if (!d) return;
        if (e.target.closest("[data-coin-cancel]")) close(d, true);
        if (e.target.closest("[data-coin-confirm]")) {
            if (!state(d.dataset.coinDialog)) {
                d.querySelector("[data-coin-error]").textContent =
                    d.dataset.coinDialog === "conditions"
                        ? "محدودیت‌ها را بررسی و محصول یا دسته لازم را انتخاب کنید."
                        : "مقدارهای این مرحله را کامل و معتبر وارد کنید.";
                return;
            }
            confirmed.add(d.dataset.coinDialog);
            refresh();
            close(d, false);
        }
    });
    for (const d of dialogs)
        d.addEventListener("cancel", (e) => {
            e.preventDefault();
            close(d, true);
        });
    form.addEventListener("input", refresh);
    form.addEventListener("change", (e) => {
        if (e.target.name === "event") {
            if (
                ["review", "profile", "spend", "count"].includes(val("event")) &&
                get("calculation")
            )
                get("calculation").value = "fixed";
            if (val("event") === "profile") {
                get("limit").value = 1;
                if (kind === "mission") get("target").value = 1;
            }
        }
        refresh();
    });
    form.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && e.target.tagName === "INPUT" && e.target.closest("dialog")) {
            e.preventDefault();
        }
    });
    form.addEventListener("submit", (e) => {
        const invalid = Object.keys(titles).find((k) => !state(k));
        if (invalid) {
            e.preventDefault();
            root.querySelector("[data-coin-save-error]").textContent =
                "مرحله «" + titles[invalid] + "» نیاز به تکمیل دارد.";
            open(invalid);
        }
    });
    for (const picker of root.querySelectorAll("[data-coin-picker]")) {
        const search = picker.querySelector("[data-coin-search]"),
            hidden = picker.querySelector("input[type=hidden]"),
            selected = picker.querySelector("[data-coin-selected]"),
            results = picker.querySelector("[data-coin-results]");
        let timer,
            controller,
            serial = 0;
        function ids() {
            return hidden.value.split(",").filter(Boolean);
        }
        function sync() {
            hidden.value = [...selected.querySelectorAll("[data-coin-remove]")]
                .map((b) => b.dataset.coinRemove)
                .join(",");
            hidden.dispatchEvent(new Event("input", { bubbles: true }));
        }
        picker.addEventListener("click", (e) => {
            const remove = e.target.closest("[data-coin-remove]");
            if (remove) {
                remove.remove();
                sync();
            }
        });
        search.addEventListener("input", () => {
            clearTimeout(timer);
            controller?.abort();
            const current = ++serial,
                q = search.value.trim();
            results.replaceChildren();
            if (q.length < 2) return;
            timer = setTimeout(async () => {
                controller = new AbortController();
                results.textContent = "در حال جستجو…";
                try {
                    const url = new URL(window.ToseeCoinAdmin.ajax, location.href);
                    url.search = new URLSearchParams({
                        action: "tosee_coin_lookup",
                        nonce: window.ToseeCoinAdmin.nonce,
                        kind: picker.dataset.coinPicker,
                        q,
                    });
                    const r = await fetch(url, {
                        credentials: "same-origin",
                        signal: controller.signal,
                    });
                    const data = await r.json();
                    if (current !== serial) return;
                    if (!data.success) throw new Error(data.data?.message || "جستجو انجام نشد.");
                    results.replaceChildren();
                    const items = data.data.items.filter(
                        (item) => !ids().includes(String(item.id)),
                    );
                    if (!items.length) results.textContent = "مورد تازه‌ای پیدا نشد.";
                    for (const item of items) {
                        const b = document.createElement("button");
                        b.type = "button";
                        b.textContent = item.name;
                        b.addEventListener("click", () => {
                            if (ids().includes(String(item.id))) return;
                            const chip = document.createElement("button");
                            chip.type = "button";
                            chip.dataset.coinRemove = item.id;
                            chip.textContent = item.name + " ×";
                            selected.append(chip);
                            sync();
                            search.value = "";
                            results.replaceChildren();
                            search.focus();
                        });
                        results.append(b);
                    }
                } catch (e) {
                    if (e.name !== "AbortError" && current === serial)
                        results.textContent = e.message;
                }
            }, 250);
        });
    }
    refresh();
})();
