(($) => {
    "use strict";
    const cfg = window.ToseeDelivery;
    if (!cfg) return;
    const ready = new WeakSet();
    let pending = 0;
    function init(box) {
        if (ready.has(box)) return;
        ready.add(box);
        const select = box.querySelector("[data-td-select]");
        if (!select) return;
        const days = box.querySelector("[data-td-days]"),
            slots = box.querySelector("[data-td-slots]"),
            status = box.querySelector("[data-td-status]"),
            options = [...select.options].filter((o) => o.value);
        select.hidden = true;
        select.required = false;
        let day =
            select.selectedOptions[0]?.dataset.day ||
            options.find((o) => !o.disabled)?.dataset.day ||
            options[0]?.dataset.day;
        function draw() {
            days.replaceChildren();
            slots.replaceChildren();
            if (box.dataset.today !== "1")
                for (const d of new Set(options.map((o) => o.dataset.day))) {
                    const rows = options.filter((o) => o.dataset.day === d),
                        b = document.createElement("button");
                    b.type = "button";
                    b.className = "td-day";
                    const [label, date] = rows[0].dataset.dayLabel.split("|");
                    for (const [tag, value] of [
                        ["strong", label],
                        ["span", date || ""],
                        ["small", rows[0].dataset.price || ""],
                    ]) {
                        const el = document.createElement(tag);
                        el.textContent = value;
                        b.append(el);
                    }
                    b.disabled = rows.every((o) => o.disabled);
                    b.setAttribute("aria-pressed", String(day === d));
                    b.addEventListener("click", () => {
                        day = d;
                        draw();
                    });
                    days.append(b);
                }
            for (const o of options.filter((o) => o.dataset.day === day)) {
                const b = document.createElement("button");
                b.type = "button";
                b.className = "td-slot";
                b.disabled = o.disabled;
                b.setAttribute("aria-pressed", String(select.value === o.value));
                const label = document.createElement("strong"),
                    cap = document.createElement("small");
                label.textContent = o.dataset.time;
                cap.textContent = o.disabled
                    ? "تکمیل ظرفیت"
                    : "ظرفیت باقی‌مانده: " + o.dataset.remaining;
                b.append(label, cap);
                b.addEventListener("click", () => book(o.value));
                slots.append(b);
            }
        }
        async function book(value) {
            if (box.dataset.busy === "1") return;
            const previous = select.value;
            pending++;
            box.dataset.busy = "1";
            box.setAttribute("aria-busy", "true");
            status.textContent = "در حال بررسی و رزرو ظرفیت…";
            try {
                const response = await fetch(cfg.url, {
                    method: "POST",
                    credentials: "same-origin",
                    body: new URLSearchParams({
                        nonce: cfg.nonce,
                        package: box.dataset.package,
                        method: box.dataset.method,
                        value,
                    }),
                });
                const json = await response.json();
                if (!response.ok || !json.success) {
                    const e = new Error(
                        json?.data?.message || "رزرو انجام نشد؛ زمان دیگری انتخاب کنید.",
                    );
                    e.delivery = true;
                    throw e;
                }
                select.value = value;
                status.textContent = json.data.label + " — رزرو موقت ثبت شد";
                $(document.body).trigger("update_checkout");
            } catch (e) {
                select.value = previous;
                day = options.find((o) => o.value === previous)?.dataset.day || day;
                status.textContent = e.delivery
                    ? e.message
                    : "ارتباط برقرار نشد؛ انتخاب قبلی حفظ شد. دوباره تلاش کنید.";
            } finally {
                pending--;
                box.dataset.busy = "0";
                box.setAttribute("aria-busy", "false");
                draw();
            }
        }
        draw();
    }
    function scan() {
        document.querySelectorAll("[data-td-rate-kind]").forEach((e) => {
            const li = e.closest("li");
            if (li) {
                li.classList.add("td-rate-card");
                li.classList.toggle(
                    "is-selected",
                    !!li.querySelector("input.shipping_method:checked") ||
                        li.querySelector("input.shipping_method")?.type === "hidden",
                );
            }
        });
        document.querySelectorAll("[data-td-choice]").forEach(init);
    }
    scan();
    $(document.body).on("updated_checkout", scan);
    function valid() {
        for (const s of document.querySelectorAll("[data-td-select]"))
            if (!s.value || pending) {
                const box = s.closest("[data-td-choice]");
                box.querySelector("[data-td-status]").textContent = pending
                    ? "منتظر تأیید ظرفیت بمانید."
                    : "زمان تحویل را انتخاب کنید.";
                box.scrollIntoView({ block: "center" });
                return false;
            }
        return true;
    }
    document.querySelector("form.checkout")?.addEventListener(
        "submit",
        (e) => {
            if (!valid()) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        },
        true,
    );
    document.addEventListener("tosee:validate-delivery", (e) => {
        if (!valid()) e.preventDefault();
    });
})(jQuery);
