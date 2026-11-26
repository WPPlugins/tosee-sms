(() => {
    "use strict";
    document.addEventListener("input", (event) => {
        if (event.target.matches(".tosee-contact-form [data-tosee-mobile]")) {
            event.target.setCustomValidity("");
            event.target.removeAttribute("aria-invalid");
        }
    });
    document.addEventListener("submit", async (event) => {
        const form = event.target;
        if (!form.matches("form[data-tosee-contact]")) return;
        event.preventDefault();
        if (form.dataset.toseeContact !== "live" || form.dataset.busy) return;
        const body = new FormData(form);
        for (const input of form.querySelectorAll("[data-tosee-mobile]")) {
            if (!input.value.trim()) continue;
            const phone = window.ToseeIranPhone(input.value);
            if (!phone) {
                input.setAttribute("aria-invalid", "true");
                input.setCustomValidity("شمارهٔ موبایل ایران را با صفر یا بدون صفر درست وارد کنید.");
                input.reportValidity();
                return;
            }
            body.set(input.name, phone);
        }
        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector(".tosee-contact-status");
        const notify = (message, error) => {
            status.hidden = false;
            status.classList.toggle("is-error", error);
            status.textContent = message;
        };
        form.dataset.busy = "1";
        button.disabled = true;
        try {
            const response = await fetch(form.action, {
                method: "POST",
                body,
                credentials: "same-origin",
                cache: "no-store",
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                notify(result.data?.message || "ارسال فرم انجام نشد.", true);
                return;
            }
            form.reset();
            notify(result.data.message, false);
        } catch (_) {
            notify("پاسخ ارسال فرم دریافت نشد. اتصال را بررسی کنید.", true);
        } finally {
            delete form.dataset.busy;
            button.disabled = false;
        }
    });
})();
