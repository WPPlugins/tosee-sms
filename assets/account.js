(() => {
    "use strict";
    const cfg = window.ToseeAccount || {},
        root = document;
    const post = async (action, data = {}, options = {}) => {
        const body = new URLSearchParams();
        body.set("action", action);
        body.set("nonce", options.nonce || cfg.nonce || "");
        for (const [key, value] of Object.entries(data)) {
            if (Array.isArray(value)) value.forEach((item) => body.append(key + "[]", item));
            else body.set(key, String(value));
        }
        const region =
            document.activeElement?.closest(
                ".tsa-product-card,.tsa-inbox,[data-tsa-phone-change],[data-tsa-survey]",
            ) || document.querySelector(".tosee-account-tab");
        const finish = options.keepalive
            ? () => {}
            : window.ToseeLoading?.begin(region) || (() => {});
        try {
            const res = await fetch(cfg.ajax, {
                method: "POST",
                credentials: "same-origin",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body,
                keepalive: !!options.keepalive,
            });
            const json = await res.json();
            if (!res.ok || !json.success)
                throw new Error(json?.data?.message || cfg.i18n?.error || "درخواست ناموفق بود.");
            return json.data;
        } finally {
            finish();
        }
    };
    root.addEventListener("click", async (e) => {
        const favorite = e.target.closest("[data-tsa-favorite]");
        if (favorite) {
            favorite.disabled = true;
            try {
                const result = await post(
                    "tosee_account_toggle_favorite",
                    { product_id: favorite.dataset.tsaFavorite },
                    { nonce: cfg.favoriteNonce },
                );
                favorite.setAttribute("aria-pressed", String(result.active));
                favorite.textContent = result.active
                    ? "حذف از علاقه‌مندی‌ها"
                    : "افزودن به علاقه‌مندی‌ها";
                const card = favorite.closest(".tsa-product-card");
                if (card && !result.active) card.remove();
            } catch (err) {
                favorite.textContent = err.message;
            } finally {
                favorite.disabled = false;
            }
            return;
        }
        const noticeLink = e.target.closest("[data-tsa-notice] a");
        if (noticeLink) {
            const item = noticeLink.closest("[data-tsa-notice]");
            if (item?.classList.contains("is-unread")) {
                item.classList.remove("is-unread");
                post(
                    "tosee_account_mark_read",
                    { ids: [item.dataset.noticeId] },
                    { keepalive: true },
                ).catch(() => {});
                const badge = document.querySelector(".tsa-inbox-shortcut b");
                if (badge) {
                    const count = Math.max(0, (parseInt(badge.textContent, 10) || 0) - 1);
                    badge.textContent = String(count);
                    if (!count) badge.remove();
                }
            }
        }
        const copy = e.target.closest("[data-tsa-copy-coupon]");
        if (copy) {
            const card = copy.closest(".tsa-promo"),
                code = card?.querySelector("[data-tsa-coupon]")?.textContent?.trim(),
                status = card?.querySelector("[data-tsa-copy-status]");
            if (!code) return;
            try {
                await navigator.clipboard.writeText(code);
                status.textContent = "کد کپی شد";
                copy.textContent = "کپی شد";
                setTimeout(() => {
                    copy.textContent = "کپی کد";
                    status.textContent = "";
                }, 2200);
            } catch {
                status.textContent = "کپی نشد؛ کد را انتخاب و کپی کنید.";
            }
            return;
        }
        const score = e.target.closest("button[data-score]");
        if (score) {
            const form = score.closest("[data-tsa-survey]");
            form.querySelectorAll("[data-score]").forEach((b) => {
                b.setAttribute("aria-pressed", String(b === score));
            });
            form.dataset.score = score.dataset.score;
            form.querySelector("[data-reason-wrap]").hidden = Number(score.dataset.score) >= 10;
            form.querySelector("[data-survey-submit]").disabled = false;
            return;
        }
        const submit = e.target.closest("[data-survey-submit]");
        if (submit) {
            const form = submit.closest("[data-tsa-survey]"),
                status = form.querySelector("[data-survey-status]");
            if (!form.dataset.score) return;
            submit.disabled = true;
            submit.dataset.original = submit.textContent;
            submit.textContent = "در حال ثبت…";
            try {
                const data = await post("tosee_account_survey", {
                    order_id: form.dataset.order,
                    score: form.dataset.score,
                    reason: form.querySelector("[data-reason]")?.value || "",
                });
                form.innerHTML = `<div class="tsa-survey-success" role="status">✓ ${escapeHtml(data.message)}</div>`;
            } catch (err) {
                status.textContent = err.message;
                status.setAttribute("role", "alert");
                submit.disabled = false;
                submit.textContent = submit.dataset.original;
            }
            return;
        }
        const read = e.target.closest("[data-tsa-read-all]");
        if (read) {
            const box = read.closest(".tsa-inbox"),
                items = [...box.querySelectorAll("[data-tsa-notice]")];
            read.disabled = true;
            read.textContent = "در حال ثبت…";
            try {
                await post("tosee_account_mark_read", {
                    ids: items.map((n) => n.dataset.noticeId),
                });
                items.forEach((n) => n.classList.remove("is-unread"));
                read.textContent = "همه خوانده شد";
                const note = box.querySelector(".tsa-inbox-head p");
                if (note) note.textContent = "همهٔ اعلان‌ها خوانده شده‌اند.";
            } catch (err) {
                read.textContent = err.message;
                read.disabled = false;
            }
            return;
        }
        const filter = e.target.closest("[data-tsa-filter]");
        if (filter) {
            const box = filter.closest(".tsa-inbox");
            box.querySelectorAll("[data-tsa-filter]").forEach((b) => {
                b.setAttribute("aria-pressed", String(b === filter));
            });
            const kind = filter.dataset.tsaFilter;
            box.querySelectorAll("[data-tsa-notice]").forEach(
                (n) => (n.hidden = kind !== "all" && n.dataset.kind !== kind),
            );
            return;
        }
    });
    function toggleEntity(select) {
        const legal = select.value === "legal";
        document
            .querySelectorAll(".tsa-profile-field")
            .forEach((el) => (el.hidden = (el.dataset.entity === "legal") !== legal));
        document.querySelectorAll(".tsa-checkout-legal-field").forEach((el) => {
            const wrap = el.closest(".form-row") || el;
            wrap.hidden = !legal;
        });
        document.querySelectorAll(".tsa-checkout-individual-field").forEach((el) => {
            const wrap = el.closest(".form-row") || el;
            wrap.hidden = legal;
        });
        const company = document.querySelector("#billing_company_field");
        if (company) company.hidden = !legal;
    }
    root.addEventListener("change", (e) => {
        if (e.target.matches("#tsa-address-picker")) {
            let rows = {};
            try {
                rows = JSON.parse(e.target.dataset.tsaAddresses || "{}");
            } catch {}
            const selected = document.querySelector('input[name="tosee_address_id"]');
            if (selected) selected.value = e.target.value;
            const address = rows[e.target.value];
            if (address) {
                const prefix = document.querySelector("#ship-to-different-address-checkbox")
                    ?.checked
                    ? "shipping_"
                    : "billing_";
                for (const [key, value] of Object.entries(address)) {
                    if (
                        ![
                            "first_name",
                            "last_name",
                            "phone",
                            "country",
                            "state",
                            "city",
                            "address_1",
                            "address_2",
                            "postcode",
                        ].includes(key)
                    )
                        continue;
                    const input = document.getElementById(prefix + key);
                    if (input) {
                        input.value = value;
                        input.dispatchEvent(new Event("change", { bubbles: true }));
                    }
                }
                if (window.jQuery) window.jQuery(document.body).trigger("update_checkout");
            }
            return;
        }
        if (e.target.matches("#tosee_customer_type,#billing_tosee_customer_type"))
            toggleEntity(e.target);
    });
    document
        .querySelectorAll("#tosee_customer_type,#billing_tosee_customer_type")
        .forEach((el) => toggleEntity(el));
    if (window.jQuery)
        window
            .jQuery(document.body)
            .on("updated_checkout", () =>
                document.querySelectorAll("#billing_tosee_customer_type").forEach(toggleEntity),
            );
    function escapeHtml(s) {
        const el = document.createElement("span");
        el.textContent = String(s);
        return el.innerHTML;
    }
    root.addEventListener("submit", async (e) => {
        const form = e.target.closest("[data-tsa-phone-change]");
        if (!form) return;
        e.preventDefault();
        await changePhone(form, form.dataset.phase ? "verify" : "start");
    });
    root.addEventListener("click", async (e) => {
        const resend = e.target.closest("[data-tsa-change-resend]"),
            restart = e.target.closest("[data-tsa-change-restart]");
        if (resend) await changePhone(resend.closest("form"), "resend");
        if (restart) {
            const f = restart.closest("form");
            delete f.dataset.phase;
            f.querySelector("[name=phone]").readOnly = false;
            f.querySelector("[data-tsa-change-code]").hidden = true;
            f.querySelector("[name=code]").required = false;
            f.querySelector("[data-tsa-change-resend]").hidden = true;
            restart.hidden = true;
            f.querySelector("[data-tsa-change-submit]").textContent = "ارسال کد به شمارهٔ فعلی";
            f.querySelector("[data-tsa-change-status]").textContent = "";
        }
    });
    async function changePhone(form, step) {
        if (form.dataset.busy) return;
        form.dataset.busy = "1";
        const buttons = [...form.querySelectorAll("button")],
            status = form.querySelector("[data-tsa-change-status]");
        buttons.forEach((b) => (b.disabled = true));
        status.textContent = "در حال بررسی…";
        try {
            const data = await post("tosee_account_change_phone", {
                step,
                phone: form.querySelector("[name=phone]").value,
                code: form.querySelector("[name=code]").value,
            });
            status.textContent = data.message;
            if (data.phase === "done") {
                const current = document.querySelector("[data-tsa-current-phone]");
                if (current) current.textContent = data.phone;
                form.querySelectorAll("input,button").forEach((el) => (el.hidden = true));
                form.dataset.done = "1";
            } else {
                form.dataset.phase = data.phase;
                form.querySelector("[name=phone]").readOnly = true;
                form.querySelector("[data-tsa-change-code]").hidden = false;
                const code = form.querySelector("[name=code]");
                code.value = "";
                code.required = true;
                form.querySelector("[data-tsa-change-label]").textContent =
                    data.phase === "old"
                        ? "کد ارسال‌شده به شمارهٔ فعلی"
                        : "کد ارسال‌شده به شمارهٔ جدید";
                form.querySelector("[data-tsa-change-submit]").textContent = "تأیید کد";
                form.querySelector("[data-tsa-change-resend]").hidden = false;
                form.querySelector("[data-tsa-change-restart]").hidden = false;
                code.focus();
            }
        } catch (err) {
            status.textContent = err.message;
        } finally {
            delete form.dataset.busy;
            if (!form.dataset.done) buttons.forEach((b) => (b.disabled = false));
        }
    }
})();
