(() => {
    "use strict";
    const config = window.ToseeSMS;
    if (!config) return;
    const digits = (s) =>
        s.replace(/[۰-۹٠-٩]/g, (c) =>
            String("۰۱۲۳۴۵۶۷۸۹".includes(c) ? "۰۱۲۳۴۵۶۷۸۹".indexOf(c) : "٠١٢٣٤٥٦٧٨٩".indexOf(c)),
        );
    let bootPromise;
    async function call(action, values = {}) {
        const data = new URLSearchParams({ action: "tosee_sms_" + action, ...values });
        let response;
        try {
            response = await fetch(config.ajax, {
                method: "POST",
                credentials: "same-origin",
                cache: "no-store",
                body: data,
            });
        } catch (_) {
            const error = new Error(
                "ارتباط برقرار نشد؛ اتصال اینترنت را بررسی کنید و دوباره تلاش کنید.",
            );
            error.code = "network";
            throw error;
        }
        let json;
        try {
            json = await response.json();
        } catch (_) {
            throw new Error("پاسخ سرور خوانده نشد؛ اتصال و تنظیمات سایت را بررسی کنید.");
        }
        if (!json.success) {
            const error = new Error(json.data?.message || "درخواست انجام نشد.");
            error.code = json.data?.code || "";
            error.field = json.data?.field || "";
            throw error;
        }
        return json.data;
    }
    const boot = () =>
        (bootPromise ||= call("boot").catch((e) => {
            bootPromise = null;
            throw e;
        }));
    function preserveCheckout() {
        const fields = [];
        document.querySelectorAll("input,select,textarea").forEach((el) => {
            const key = el.name || el.id;
            if (
                !/^(billing[_-]|shipping[_-]|order_comments$|email$)/.test(key) ||
                ["password", "hidden", "file"].includes(el.type)
            )
                return;
            if (!el.value && el.type !== "checkbox") return;
            fields.push({ key, value: el.value, checked: el.checked, type: el.type });
        });
        try {
            sessionStorage.setItem(
                "tosee-checkout",
                JSON.stringify({ until: Date.now() + 300000, path: location.pathname, fields }),
            );
        } catch (_) {}
    }
    function restoreCheckout() {
        let saved;
        try {
            saved = JSON.parse(sessionStorage.getItem("tosee-checkout"));
        } catch (_) {}
        if (!saved) return;
        if (saved.until < Date.now() || saved.path !== location.pathname) {
            sessionStorage.removeItem("tosee-checkout");
            return;
        }
        let attempts = 0;
        const restore = () => {
            saved.fields = saved.fields.filter((f) => {
                const el =
                    document.querySelector(`[name="${CSS.escape(f.key)}"]`) ||
                    document.getElementById(f.key);
                if (!el) return true;
                if (el.readOnly || el.disabled) return false;
                if (el.type === "checkbox") el.checked = f.checked;
                else {
                    const proto =
                        el.tagName === "SELECT"
                            ? HTMLSelectElement.prototype
                            : el.tagName === "TEXTAREA"
                              ? HTMLTextAreaElement.prototype
                              : HTMLInputElement.prototype;
                    Object.getOwnPropertyDescriptor(proto, "value")?.set?.call(el, f.value);
                }
                el.dispatchEvent(new Event("input", { bubbles: true }));
                el.dispatchEvent(new Event("change", { bubbles: true }));
                return false;
            });
            if (saved.fields.length && ++attempts < 10) setTimeout(restore, 300);
            else sessionStorage.removeItem("tosee-checkout");
        };
        setTimeout(restore, 300);
    }
    function init(root) {
        if (root.dataset.ready || root.dataset.preview === "1") return;
        root.dataset.ready = "1";
        const form = root.querySelector("form"),
            submit = form.querySelector("[type=submit]"),
            message = form.querySelector(".ts-message"),
            retry = form.querySelector("[data-ts-retry]");
        let stage = "phone",
            challenge = "",
            timer,
            busy = false,
            lastAutoCode = "",
            retryUntil = 0,
            completed = false;
        const voiceButton = form.querySelector("[data-ts-voice]"),
            changePhoneButton = form.querySelector("[data-ts-change-phone],[data-ts-back]");
        const progress = root.querySelector(".ts-progress");
        const codeInput = form.elements.code,
            captchaBox = form.querySelector("[data-ts-captcha]");
        const setCaptcha = (c) => {
            if (!captchaBox) return;
            captchaBox.hidden = !c;
            if (c) {
                form.elements.captcha_id.value = c.id;
                form.elements.captcha_answer.value = "";
                captchaBox.querySelector("img").src = c.image;
            }
        };
        const refreshCaptcha = async () => {
            try {
                const { nonce } = await boot();
                setCaptcha(await call("captcha", { nonce }));
            } catch (e) {
                show(e.message, true);
            }
        };
        captchaBox
            ?.querySelector("[data-ts-captcha-refresh]")
            .addEventListener("click", refreshCaptcha);
        const readyLoading = window.ToseeLoading?.begin(root);
        boot()
            .then((data) => setCaptcha(data.captcha))
            .catch((e) => {
                show(e.message, true);
                if (retry) retry.hidden = false;
            })
            .finally(() => readyLoading?.());
        function autoVerify() {
            const code = digits(codeInput.value).replace(/\D/g, "").slice(0, 6);
            codeInput.value = code;
            if (code.length < 6) lastAutoCode = "";
            if (stage !== "code" || busy || code.length !== 6 || code === lastAutoCode) return;
            lastAutoCode = code;
            perform();
        }
        codeInput.addEventListener("input", autoVerify);
        codeInput.addEventListener("change", autoVerify);
        codeInput.addEventListener("compositionend", autoVerify);
        const show = (text, error = false) => {
            message.textContent = text || "";
            message.classList.toggle("ts-error", error);
            if (!error && retry) retry.hidden = true;
            message.setAttribute("role", error ? "alert" : "status");
            message.setAttribute("aria-live", error ? "assertive" : "polite");
        };
        function clearField(input) {
            if (!input) return;
            input.removeAttribute("aria-invalid");
            input.removeAttribute("aria-errormessage");
            document.getElementById(input.id + "-error")?.remove();
        }
        const clearErrors = () => form.querySelectorAll("[aria-invalid]").forEach(clearField);
        function invalid(input, text) {
            show(text, true);
            if (input) {
                clearField(input);
                const hint = document.createElement("small");
                hint.className = "ts-field-error";
                hint.id = input.id + "-error";
                hint.textContent = text;
                (input.closest(".ts-phone-wrap") || input).insertAdjacentElement("afterend", hint);
                input.setAttribute("aria-invalid", "true");
                input.setAttribute("aria-errormessage", hint.id);
                input.focus();
            }
            return false;
        }
        form.addEventListener("input", (e) => {
            if (e.target instanceof HTMLElement && e.target.matches("input,select")) {
                clearField(e.target);
                if (!form.querySelector("[aria-invalid]") && message.classList.contains("ts-error"))
                    show("");
            }
        });
        form.addEventListener("change", (e) => {
            if (e.target instanceof HTMLElement && e.target.matches("input,select"))
                clearField(e.target);
        });
        const phoneInput = form.elements.phone;
        function validate(target = stage) {
            clearErrors();
            if (target === "phone") {
                const phone = window.ToseeIranPhone(phoneInput.value);
                if (!phone)
                    return invalid(
                        phoneInput,
                        "شمارهٔ موبایل ایران را با صفر یا بدون صفر درست وارد کنید.",
                    );
                phoneInput.value = phone.slice(1);
                if (
                    !captchaBox?.hidden &&
                    form.elements.captcha_id?.value &&
                    !/^[0-9]{4}$/.test(digits(form.elements.captcha_answer.value))
                )
                    return invalid(form.elements.captcha_answer, "کد چهاررقمی تصویر را وارد کنید.");
            }
            if (target === "code" && !/^[0-9]{6}$/.test(digits(codeInput.value)))
                return invalid(codeInput, "کد شش‌رقمی پیامک را کامل وارد کنید.");
            if (target === "profile") {
                for (const [key, field] of Object.entries(config.fields || {})) {
                    const input = form.elements["field_" + key];
                    if (!input || field.mode === "off") continue;
                    if (
                        field.mode === "required" &&
                        (input.type === "checkbox" ? !input.checked : !input.value.trim())
                    )
                        return invalid(input, "«" + field.label + "» را تکمیل کنید.");
                    if (input.type === "email" && input.value && !input.validity.valid)
                        return invalid(input, "یک نشانی ایمیل معتبر وارد کنید.");
                    if (input.type === "date" && input.value && !input.validity.valid)
                        return invalid(input, "تاریخ معتبر وارد کنید.");
                }
            }
            return true;
        }
        const label = () =>
            stage === "phone"
                ? submit.dataset.initial
                : stage === "code"
                  ? "تأیید و ادامه"
                  : "ساخت حساب";
        function panel(next) {
            stage = next;
            codeInput.disabled = next !== "code";
            if (captchaBox) captchaBox.hidden = next !== "phone" || !form.elements.captcha_id.value;
            form.querySelectorAll("[data-ts-panel]").forEach(
                (el) => (el.hidden = el.dataset.tsPanel !== next),
            );
            const max = Number(progress?.getAttribute("aria-valuemax")) || 3,
                index = next === "phone" ? 1 : next === "code" ? 2 : 3;
            root.querySelector("[data-ts-step]").textContent = `مرحلهٔ ${index} از ${max}`;
            if (progress) {
                progress.setAttribute("aria-valuenow", String(index));
                progress.style.setProperty("--ts-progress", `${(index / max) * 100}%`);
            }
            root.querySelector("[data-ts-stage-label]").textContent =
                next === "phone"
                    ? "شماره موبایل"
                    : next === "code"
                      ? "تأیید شماره"
                      : "تکمیل اطلاعات";
            clearErrors();
            submit.textContent = label();
            form.querySelector(`[data-ts-panel="${next}"] input`)?.focus();
        }
        function countdown(seconds) {
            clearInterval(timer);
            const btn = form.querySelector("[data-ts-resend]");
            retryUntil = Date.now() + seconds * 1000;
            const tick = () => {
                const left = Math.max(0, Math.ceil((retryUntil - Date.now()) / 1000));
                btn.disabled = left > 0 || busy;
                btn.textContent = left ? `ارسال مجدد (${left})` : "ارسال مجدد";
                if (voiceButton) {
                    voiceButton.disabled = left > 0 || busy;
                    voiceButton.textContent = left
                        ? `تماس صوتی (${left})`
                        : "دریافت کد با تماس صوتی";
                }
                if (!left) clearInterval(timer);
            };
            tick();
            if (retryUntil > Date.now()) timer = setInterval(tick, 1000);
        }
        async function perform(resend = false) {
            if (busy || !validate(resend ? "phone" : stage)) return;
            busy = true;
            if (changePhoneButton) changePhoneButton.disabled = true;
            submit.disabled = true;
            submit.setAttribute("aria-busy", "true");
            submit.textContent =
                resend || stage === "phone"
                    ? "در حال ارسال کد…"
                    : stage === "profile"
                      ? "در حال ساخت حساب…"
                      : "در حال تأیید…";
            form.setAttribute("aria-busy", "true");
            show("");
            const resendButton = form.querySelector("[data-ts-resend]");
            if (resendButton) resendButton.disabled = true;
            if (voiceButton) voiceButton.disabled = true;
            try {
                const { nonce } = await boot();
                const values = Object.fromEntries(new FormData(form).entries());
                values.phone = window.ToseeIranPhone(values.phone || "");
                values.code = digits(values.code || "");
                values.nonce = nonce;
                values.challenge = challenge;
                values.stock_product = root.dataset.stockProduct || "";
                values.redirect = root.dataset.checkout === "1" ? location.href : "";
                const action =
                    resend || stage === "phone"
                        ? "request"
                        : stage === "code"
                          ? "verify"
                          : "profile";
                const result = await call(action, values);
                show(result.message);
                if (result.challenge) {
                    const recipient = root.querySelector("[data-ts-recipient]");
                    if (recipient) {
                        const number = document.createElement("bdi");
                        number.dir = "ltr";
                        number.textContent = values.phone;
                        recipient.replaceChildren("کد به شمارهٔ ", number, " ارسال شد.");
                    }
                    challenge = result.challenge;
                    lastAutoCode = "";
                    codeInput.value = "";
                    panel("code");
                    countdown(result.retry);
                }
                if (result.step === "profile") panel("profile");
                if (result.done) {
                    completed = true;
                    submit.textContent = "انجام شد";
                    if (root.dataset.stockProduct && root.dataset.stockProduct !== "0") {
                        bootPromise = null;
                        root.dispatchEvent(
                            new CustomEvent("tosee:verified", { bubbles: true, detail: result }),
                        );
                        return;
                    }
                    const checkoutDialog = root.closest("[data-ts-checkout-modal]");
                    if (checkoutDialog) {
                        checkoutDialog.close();
                        location.reload();
                        return;
                    }
                    if (root.dataset.checkout === "1") preserveCheckout();
                    location.assign(result.redirect);
                }
            } catch (e) {
                show(
                    e.message || "ارتباط برقرار نشد؛ اتصال اینترنت را بررسی و دوباره تلاش کنید.",
                    true,
                );
                if (retry) retry.hidden = !["network", "busy", "storage", "send"].includes(e.code);
                const field = e.field ? form.elements["field_" + e.field] : null;
                if (field) invalid(field, e.message);
                else if (["phone", "captcha", "code"].includes(e.code))
                    invalid(
                        e.code === "phone"
                            ? phoneInput
                            : e.code === "captcha"
                              ? form.elements.captcha_answer
                              : codeInput,
                        e.message,
                    );
                if (form.elements.captcha_id?.value && (resend || stage === "phone"))
                    await refreshCaptcha();
            } finally {
                busy = false;
                if (changePhoneButton) changePhoneButton.disabled = completed;
                submit.disabled = completed;
                submit.removeAttribute("aria-busy");
                submit.textContent = completed ? "انجام شد" : label();
                form.removeAttribute("aria-busy");
                if (resendButton) resendButton.disabled = completed || Date.now() < retryUntil;
                if (voiceButton) voiceButton.disabled = completed || Date.now() < retryUntil;
                if (
                    !completed &&
                    stage === "code" &&
                    digits(codeInput.value).length === 6 &&
                    digits(codeInput.value) !== lastAutoCode
                )
                    queueMicrotask(autoVerify);
            }
        }
        voiceButton?.addEventListener("click", async () => {
            if (busy || completed || stage !== "code" || !challenge || Date.now() < retryUntil)
                return;
            busy = true;
            if (changePhoneButton) changePhoneButton.disabled = true;
            voiceButton.disabled = true;
            voiceButton.textContent = "در حال درخواست تماس…";
            voiceButton.setAttribute("aria-busy", "true");
            submit.disabled = true;
            form.querySelector("[data-ts-resend]").disabled = true;
            show("");
            try {
                const { nonce } = await boot();
                const result = await call("voice", { nonce, challenge });
                show(result.message);
                countdown(result.retry);
            } catch (e) {
                show(e.message || "تماس برقرار نشد؛ بعداً دوباره تلاش کنید.", true);
            } finally {
                busy = false;
                if (changePhoneButton) changePhoneButton.disabled = completed;
                voiceButton.removeAttribute("aria-busy");
                voiceButton.disabled = Date.now() < retryUntil;
                voiceButton.textContent = voiceButton.disabled
                    ? voiceButton.textContent
                    : "دریافت کد با تماس صوتی";
                submit.disabled = false;
                form.querySelector("[data-ts-resend]").disabled = Date.now() < retryUntil;
            }
        });
        form.addEventListener("submit", (e) => {
            e.preventDefault();
            perform();
        });
        retry?.addEventListener("click", () => perform());
        changePhoneButton?.addEventListener("click", () => {
            if (busy || completed) return;
            clearInterval(timer);
            challenge = "";
            lastAutoCode = "";
            retryUntil = 0;
            form.elements.code.value = "";
            const recipient = root.querySelector("[data-ts-recipient]");
            if (recipient) recipient.replaceChildren();
            if (retry) retry.hidden = true;
            panel("phone");
            countdown(0);
            phoneInput.select();
            if (form.elements.captcha_id?.value) refreshCaptcha();
            show("");
        });
        form.querySelector("[data-ts-resend]").addEventListener("click", () => {
            if (form.elements.captcha_id?.value) {
                panel("phone");
                refreshCaptcha();
                show("برای ارسال مجدد، کد تصویر تازه را وارد کنید.");
            } else perform(true);
        });
    }
    function scan() {
        document.querySelectorAll(".ts-shell").forEach(init);
    }
    function closeAccountMenu(menu) {
        if (!menu) return;
        menu.querySelector("[data-ts-account-toggle]")?.setAttribute("aria-expanded", "false");
        const panel = menu.querySelector(".ts-account-panel");
        if (panel) panel.hidden = true;
    }
    document.addEventListener("click", (e) => {
        const accountToggle = e.target.closest("[data-ts-account-toggle]");
        if (accountToggle) {
            const menu = accountToggle.closest(".ts-account-menu"),
                panel = menu?.querySelector(".ts-account-panel"),
                open = accountToggle.getAttribute("aria-expanded") === "true";
            document.querySelectorAll(".ts-account-menu").forEach((other) => {
                if (other !== menu) closeAccountMenu(other);
            });
            accountToggle.setAttribute("aria-expanded", String(!open));
            if (panel) panel.hidden = open;
            if (!open) menu.querySelector(".ts-account-panel a")?.focus();
            return;
        }
        if (!e.target.closest(".ts-account-menu"))
            document.querySelectorAll(".ts-account-menu").forEach(closeAccountMenu);
        const trigger = e.target.closest("[data-ts-open]");
        if (trigger) {
            const dialog = document.getElementById(trigger.dataset.tsOpen);
            dialog?.showModal();
            dialog
                ?.querySelector(
                    "[data-ts-panel]:not([hidden]) input:not([type=hidden]):not([disabled])",
                )
                ?.focus();
        }
        const close = e.target.closest(".ts-close");
        if (close) close.closest("dialog").close();
        if (e.target instanceof HTMLDialogElement) {
            const r = e.target.getBoundingClientRect();
            if (
                e.clientX < r.left ||
                e.clientX > r.right ||
                e.clientY < r.top ||
                e.clientY > r.bottom
            )
                e.target.close();
        }
    });
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
            const menu = document
                .querySelector('.ts-account-menu [data-ts-account-toggle][aria-expanded="true"]')
                ?.closest(".ts-account-menu");
            if (menu) {
                closeAccountMenu(menu);
                menu.querySelector("[data-ts-account-toggle]")?.focus();
            }
        }
    });
    function start() {
        scan();
        restoreCheckout();
        const dialog = document.querySelector("[data-ts-checkout-modal]");
        if (dialog && !dialog.open) {
            dialog.showModal();
            dialog.querySelector('input[name="phone"]')?.focus();
        }
    }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
    else start();
    new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
})();
