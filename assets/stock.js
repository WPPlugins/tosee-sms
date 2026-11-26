(function ($) {
    "use strict";
    document.querySelectorAll("[data-ts-stock]").forEach((root) => {
        let product = Number(root.dataset.product);
        const message = root.querySelector("[data-ts-stock-message]");
        const update = () => {
            root.querySelectorAll(".ts-shell").forEach(
                (el) => (el.dataset.stockProduct = String(product)),
            );
        };
        update();
        if (root.dataset.variable === "1") {
            $("form.variations_form")
                .on("found_variation", function (_, v) {
                    product = Number(v.variation_id);
                    root.hidden = !!v.is_in_stock && !!v.is_purchasable;
                    message.textContent = "";
                    update();
                })
                .on("reset_data hide_variation", () => {
                    root.hidden = true;
                    product = 0;
                    update();
                });
        }
        root.addEventListener("tosee:verified", async (e) => {
            e.stopPropagation();
            root.querySelector("dialog")?.close();
            message.textContent = e.detail.message;
            try {
                const res = await fetch(root.dataset.ajax, {
                    method: "POST",
                    credentials: "same-origin",
                    cache: "no-store",
                    body: new URLSearchParams({ action: "tosee_sms_boot" }),
                });
                const data = await res.json();
                if (!data.success) throw Error("boot");
                root.dataset.nonce = data.data.stock_nonce;
                root.querySelector("[data-ts-stock-auth]")?.remove();
                const actions = document.createElement("div");
                actions.className = "ts-stock-actions";
                actions.innerHTML =
                    '<button type="button" class="ts-launch" data-ts-stock-op="subscribe">ثبت درخواست</button><button type="button" class="ts-stock-cancel" data-ts-stock-op="cancel">لغو درخواست</button>';
                root.insertBefore(actions, message);
            } catch {
                message.textContent += " برای مدیریت درخواست، صفحه را تازه کنید.";
            }
        });
        root.addEventListener("click", async (e) => {
            const button = e.target.closest("[data-ts-stock-op]");
            if (!button || !product) return;
            const buttons = root.querySelectorAll("[data-ts-stock-op]");
            buttons.forEach((b) => (b.disabled = true));
            message.textContent = "در حال ثبت…";
            const finish = window.ToseeLoading?.begin(root);
            try {
                const res = await fetch(root.dataset.ajax, {
                    method: "POST",
                    credentials: "same-origin",
                    body: new URLSearchParams({
                        action: "tosee_sms_stock",
                        nonce: root.dataset.nonce,
                        op: button.dataset.tsStockOp,
                        product_id: String(product),
                    }),
                });
                const data = await res.json();
                message.textContent = data.data?.message || "پاسخ قابل خواندن نیست.";
            } catch {
                message.textContent = "ارتباط برقرار نشد؛ دوباره بررسی کنید.";
            } finally {
                finish?.();
                buttons.forEach((b) => (b.disabled = false));
            }
        });
    });
})(jQuery);
