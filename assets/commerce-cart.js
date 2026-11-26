(($) => {
    "use strict";
    let busy = false;
    const cfg = window.ToseeLiveCart || {};
    const status = document.createElement("div");
    status.className = "tsq-status";
    status.setAttribute("role", "status");
    status.setAttribute("aria-live", "polite");
    document.body.append(status);
    function setBusy(on) {
        busy = on;
        $(document.body).trigger(on ? "tosee_cart_loading" : "tosee_cart_idle");
        document.querySelectorAll(".tsq").forEach((e) => {
            e.setAttribute("aria-busy", String(on));
            e.querySelectorAll("button,input").forEach((i) => {
                if (on) {
                    i.dataset.tsqDisabled = String(i.disabled);
                    i.disabled = true;
                } else if ("tsqDisabled" in i.dataset) {
                    i.disabled = i.dataset.tsqDisabled === "true";
                    delete i.dataset.tsqDisabled;
                }
            });
        });
    }
    function update(box, qty) {
        if (busy) return;
        const input = box.querySelector("input"),
            old = input.defaultValue;
        qty = String(qty);
        if (!/^\d{1,6}$/.test(qty)) {
            input.value = old;
            status.textContent = "تعداد معتبر وارد کنید.";
            return;
        }
        const full = !!document.querySelector("[data-ts-live-cart]");
        setBusy(true);
        status.textContent = "در حال به‌روزرسانی سبد…";
        $.ajax({
            url: cfg.url,
            method: "POST",
            data: {
                nonce: box.dataset.tsqNonce,
                key: box.dataset.tsqKey,
                quantity: qty,
                full: full ? 1 : 0,
            },
            dataType: "json",
        })
            .done((r) => {
                if (!r.success) {
                    input.value = old;
                    status.textContent = r.data?.message || "تغییر انجام نشد.";
                    return;
                }
                if (full && r.data.cart_html) {
                    const current = document.querySelector("[data-ts-live-cart]"),
                        wrap = document.createElement("div");
                    wrap.innerHTML = r.data.cart_html;
                    const replacement = wrap.querySelector("[data-ts-live-cart]");
                    if (current) {
                        if (replacement) current.replaceWith(replacement);
                        else {
                            current.innerHTML = r.data.cart_html;
                        }
                    }
                }
                Object.entries(r.data.fragments || {}).forEach(([selector, html]) => {
                    $(selector).replaceWith(html);
                });
                status.textContent = "سبد خرید به‌روز شد.";
                $(document.body).trigger("wc_fragment_refresh").trigger("tosee_cart_updated");
                if (full) $(document.body).trigger("updated_wc_div");
            })
            .fail((xhr) => {
                input.value = old;
                status.textContent =
                    xhr.responseJSON?.data?.message || "ارتباط برقرار نشد؛ دوباره تلاش کنید.";
            })
            .always(() => setBusy(false));
    }
    document.addEventListener("click", (e) => {
        const b = e.target.closest("[data-tsq-change]");
        if (!b) return;
        e.preventDefault();
        const box = b.closest(".tsq"),
            input = box.querySelector("input");
        update(box, Math.max(0, Number(input.value) + Number(b.dataset.tsqChange)));
    });
    document.addEventListener("change", (e) => {
        if (e.target.matches(".tsq input")) update(e.target.closest(".tsq"), e.target.value);
    });
    document.addEventListener("keydown", (e) => {
        if (e.target.matches(".tsq input") && e.key === "Enter") {
            e.preventDefault();
            e.target.blur();
        }
    });
    document.documentElement.classList.add("tsq-ready");
})(jQuery);
