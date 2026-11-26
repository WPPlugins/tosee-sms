(($) => {
    "use strict";
    document.querySelectorAll("[data-tly-redeem]").forEach((form) =>
        form.addEventListener("submit", () => {
            form.setAttribute("aria-busy", "true");
            form.querySelector("button").disabled = true;
            form.querySelector("[data-tly-status]").textContent = "در حال دریافت جایزه…";
        }),
    );
    let timer,
        serial = 0;
    function update() {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const n = ++serial;
            document.querySelectorAll("[data-tly-product]").forEach((el) => {
                const variation = Number(
                        document.querySelector("form.cart [name=variation_id]")?.value,
                    ),
                    quantity = Number(document.querySelector("form.cart input.qty")?.value) || 1;
                el.setAttribute("aria-busy", "true");
                $.get(window.ToseeLoyalty.ajax, {
                    action: "tosee_loyalty_estimate",
                    nonce: window.ToseeLoyalty.nonce,
                    product_id: variation || el.dataset.tlyProduct,
                    quantity,
                })
                    .done((r) => {
                        if (n !== serial) return;
                        if (r.success)
                            el.querySelector("[data-tly-estimate]").textContent =
                                r.data.points + " " + r.data.unit;
                    })
                    .fail(() => {
                        if (n === serial)
                            el.querySelector("[data-tly-estimate]").textContent =
                                "محاسبه در مرحله پرداخت";
                    })
                    .always(() => {
                        if (n === serial) el.removeAttribute("aria-busy");
                    });
            });
        }, 200);
    }
    $(document).on("change input", "form.cart input.qty", update);
    $(document).on("found_variation reset_data", "form.variations_form", update);
})(jQuery);

(() => {
    "use strict";
    const form = document.querySelector('form:has([name="operation"][value="entity"])');
    if (!form || form.querySelector("[data-tly-editor]")) return;
    const get = (name) => form.elements.namedItem(name),
        summary = form.querySelector("[data-tly-rule-summary]");
    const tips = {
        order: "هر سفارش موفق، یک فعالیت محسوب می‌شود.",
        first_order: "فقط نخستین خرید موفق مشتری واجد شرایط است.",
        products: "فقط اقلام محصولات انتخاب‌شده در خرید بررسی می‌شوند.",
        category: "فقط اقلام دسته‌های انتخاب‌شده در خرید بررسی می‌شوند.",
        spend: "مجموع مبلغ خریدهای واجد شرایط با هدف مقایسه می‌شود.",
        count: "تعداد خریدهای واجد شرایط با هدف مقایسه می‌شود.",
        review: "فقط دیدگاه تأییدشدهٔ محصول خریداری‌شده؛ هر مشتری برای هر محصول یک‌بار.",
        profile: "نام، نام خانوادگی و ایمیل معتبر؛ برای هر مشتری یک‌بار.",
    };
    function update() {
        const kind = get("kind").value,
            event = get("event")?.value || "order",
            mode = get("calculation")?.value || "fixed";
        const monetary = !["review", "profile"].includes(event),
            threshold = ["spend", "count"].includes(event);
        const show = (name, visible) => {
            const row = form.querySelector('[data-tly-field="' + name + '"]');
            if (row) row.hidden = !visible;
        };
        if (kind === "reward") show("value", get("reward_type").value !== "free_shipping");
        else {
            show("target", kind === "mission" || threshold);
            show("window_days", monetary || kind === "mission");
            show("unit_amount", kind === "rule" && monetary && !threshold && mode === "amount");
            show("calculation", kind === "rule" && monetary && !threshold);
            for (const name of ["minimum", "products", "categories", "basis", "tax", "shipping"])
                show(name, monetary);
            for (const name of ["priority", "cap", "stack"]) show(name, kind === "rule");
        }
        const value = (name) => get(name)?.value || "۰";
        let text = "";
        if (kind === "reward") {
            const type = get("reward_type").value,
                benefit =
                    type === "percent"
                        ? value("value") + " درصد تخفیف"
                        : type === "fixed_cart"
                          ? value("value") + " واحد پول فروشگاه تخفیف"
                          : "کوپن ارسال رایگان";
            text =
                "مشتری با پرداخت " +
                value("cost") +
                " سکه، " +
                benefit +
                " می‌گیرد. کوپن از روز دریافت " +
                value("valid_days") +
                " روز اعتبار دارد.";
        } else if (kind === "mission")
            text =
                (tips[event] || "فعالیت انتخاب‌شده بررسی می‌شود.") +
                " هدف: " +
                value("target") +
                (event === "spend" ? " واحد پول فروشگاه" : " فعالیت") +
                "؛ پاداش تکمیل هر دور: " +
                value("points") +
                " سکه. پاداش خودکار صادر می‌شود.";
        else
            text =
                (tips[event] || "فعالیت انتخاب‌شده بررسی می‌شود.") +
                (monetary && !threshold && mode === "amount"
                    ? " به‌ازای هر " +
                      value("unit_amount") +
                      " واحد کامل مبلغ خرید، " +
                      value("points") +
                      " سکه."
                    : " پاداش: " + value("points") + " سکه.") +
                (threshold
                    ? " پس از رسیدن به هدف " + value("target") + "، یک‌بار پاداش داده می‌شود."
                    : "");
        if (kind === "mission" && event === "profile")
            text += " برای تکمیل حساب، هدف را ۱ بگذارید.";
        summary.textContent =
            text.replaceAll("سکه", summary.dataset.tlyUnit || "سکه") +
            " این متن پیش‌نمایش تنظیمات است؛ برای اعمال، ذخیره را بزنید.";
    }
    form.addEventListener("input", update);
    form.addEventListener("change", update);
    update();
})();
