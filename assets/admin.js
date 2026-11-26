(() => {
    "use strict";
    const root = document.querySelector(".ta-app");
    if (!root) return;
    root.classList.add("ta-js");
    const main = document.getElementById("ta-settings");
    const config = window.ToseeSMSAdmin || {};
    const allowed = config.tabs || [
        "setup",
        "overview",
        "login",
        "design",
        "notifications",
        "growth",
        "stock",
        "automation",
        "limits",
        "sales-settings",
        "leads",
        "insights",
        "logs",
    ];
    const current = root.dataset.currentTab || "overview";
    const toast = document.createElement("div");
    toast.className = "ta-toast";
    toast.setAttribute("role", "status");
    toast.setAttribute("aria-live", "polite");
    toast.hidden = true;
    root.append(toast);
    let toastTimer;
    function notify(text) {
        clearTimeout(toastTimer);
        toast.textContent = text;
        toast.hidden = false;
        toastTimer = setTimeout(() => {
            toast.hidden = true;
        }, 4500);
    }
    const saved = root.querySelector("[data-ta-success]");
    if (saved) notify(saved.textContent.trim());
    function url(id) {
        const u = new URL(config.base || location.href, location.href);
        u.search = "";
        u.searchParams.set("page", "tosee-sms");
        u.searchParams.set("tab", allowed.includes(id) ? id : "overview");
        return u.href;
    }
    root.addEventListener("click", (event) => {
        const button = event.target.closest("button[data-ta-tab]");
        if (button && root.contains(button) && !event.defaultPrevented)
            location.assign(url(button.dataset.taTab));
    });
    root.querySelector("[data-ta-mobile-nav]")?.addEventListener("change", (e) =>
        location.assign(e.target.value),
    );
    const notice = root.querySelector("details.ta-pattern-notice");
    if (notice) notice.open = ["setup", "notifications"].includes(current);
    // Keep separate HTML forms. Controls in visual slots belong to external forms by id.
    ["test", "test_voice", "process", "unlink"].forEach((name) => {
        const form = document.getElementById(`ta-${name}-form`),
            slot = document.getElementById(`ta-${name}-slot`);
        if (!form || !slot) return;
        form.querySelectorAll("input,select,textarea,button").forEach((el) =>
            el.setAttribute("form", form.id),
        );
        const wrap = document.createElement("div");
        wrap.className = form.className;
        while (form.firstChild) wrap.append(form.firstChild);
        slot.append(wrap);
        form.hidden = true;
    });
    async function copyValue(el) {
        if (navigator.clipboard?.writeText) {
            try {
                await navigator.clipboard.writeText(el.value);
                return;
            } catch (_) {}
        }
        el.focus();
        el.select();
        if (!document.execCommand("copy")) throw Error("copy");
    }
    root.querySelectorAll("[data-ta-copy-text]").forEach((btn) =>
        btn.addEventListener("click", async () => {
            const el = document.getElementById(btn.dataset.taCopyText);
            if (!el) return;
            try {
                await copyValue(el);
                notify(btn.dataset.taCopySuccess || "متن الگو کپی شد.");
            } catch (_) {
                el.focus();
                el.select();
                notify("متن انتخاب شد؛ آن را با گزینهٔ کپی دستگاه بردارید.");
            }
        }),
    );
    root.querySelectorAll("[data-ta-delete-lead]").forEach((b) =>
        b.addEventListener("click", (e) => {
            if (!window.confirm("این درخواست و اطلاعات تماس آن حذف شود؟")) e.preventDefault();
        }),
    );
    const template = document.getElementById("ta-preview-template");
    const preview = document.getElementById("ta-preview-content");
    if (preview && template) preview.append(template.content.cloneNode(true));
    const inner = preview?.querySelector("form");
    if (inner) {
        const div = document.createElement("div");
        div.className = inner.className;
        while (inner.firstChild) div.append(inner.firstChild);
        inner.replaceWith(div);
    }
    preview?.querySelectorAll("button").forEach((el) => (el.type = "button"));
    preview?.querySelectorAll("input,select,button").forEach((el) => {
        el.removeAttribute("name");
        el.disabled = true;
    });
    preview?.querySelectorAll("a").forEach((el) => {
        el.removeAttribute("href");
    });
    const shell = preview?.querySelector(".ts-shell");
    let currentPreviewStep = "phone";
    function value(key) {
        return main?.querySelector(`[name="s[${key}]"]`)?.value || "";
    }
    root.querySelectorAll("[data-ta-media]").forEach((button) =>
        button.addEventListener("click", () => {
            if (!window.wp?.media) return;
            const key = button.dataset.taMedia;
            const picker = wp.media({
                title: key === "logo" ? "انتخاب لوگوی فرم" : "انتخاب تصویر قالب دو ستونه",
                button: { text: "استفاده از تصویر" },
                library: { type: "image" },
                multiple: false,
            });
            picker.on("select", () => {
                const selected = picker.state().get("selection").first();
                if (!selected) return;
                const file = selected.toJSON();
                if (file.type !== "image" || !/^https?:\/\//i.test(file.url || "")) return;
                const input = main?.querySelector(`[name="s[${key}]"]`);
                input.value = file.url;
                input.dispatchEvent(new Event("input", { bubbles: true }));
            });
            picker.open();
        }),
    );
    root.querySelectorAll("[data-ta-media-remove]").forEach((button) =>
        button.addEventListener("click", () => {
            const input = main?.querySelector(`[name="s[${button.dataset.taMediaRemove}]"]`);
            input.value = "";
            input.dispatchEvent(new Event("input", { bubbles: true }));
        }),
    );
    function update() {
        const launcherRadius = root.querySelector("[data-ta-launcher-radius]");
        if (launcherRadius) launcherRadius.textContent = value("launcher_radius");
        root.querySelectorAll("[data-ta-launcher-guest],[data-ta-launcher-account]").forEach(
            (el) => {
                el.textContent =
                    value(
                        el.hasAttribute("data-ta-launcher-guest")
                            ? "launcher_label"
                            : "launcher_account_label",
                    ) || " ";
                for (const [key, property] of [
                    ["launcher_bg", "--ts-btn-bg"],
                    ["launcher_text", "--ts-btn-text"],
                    ["launcher_border", "--ts-btn-border"],
                    ["launcher_hover", "--ts-btn-hover"],
                    ["launcher_hover_text", "--ts-btn-hover-text"],
                ])
                    el.style.setProperty(property, value(key));
                el.style.setProperty("--ts-btn-radius", value("launcher_radius") + "px");
            },
        );
        const radiusInput = main?.querySelector('[name="s[radius]"]');
        const radiusOutput = root.querySelector("[data-ta-radius-value]");
        if (radiusInput && radiusOutput) radiusOutput.textContent = radiusInput.value;
        const accentInput = main?.querySelector('[name="s[accent]"]');
        const accentHex = root.querySelector('[name="ta_accent_hex"]');
        if (accentInput && accentHex && document.activeElement !== accentHex)
            accentHex.value = accentInput.value;
        root.querySelectorAll("[data-ta-media-field]").forEach((field) => {
            const url = value(field.dataset.taMediaField),
                img = field.querySelector(".ta-media-thumb");
            img.hidden = !/^https?:\/\//i.test(url);
            if (!img.hidden) img.src = url;
            else img.removeAttribute("src");
        });
        if (!shell) return;
        const theme = main?.querySelector('[name="s[theme]"]:checked')?.value || "light";
        shell.className = "ts-shell ts-theme-" + theme;
        shell.style.setProperty("--ts-accent", value("accent"));
        shell.style.setProperty(
            "--ts-radius",
            Math.max(0, Math.min(40, Number(value("radius")))) + "px",
        );
        if (/^[a-zA-Z0-9 ,\-]+$/.test(value("font")))
            shell.style.setProperty(
                "--ts-font",
                value("font") === "inherit" ? "ToseeArad, Tahoma, sans-serif" : value("font"),
            );
        shell.querySelector("h2").textContent = value("title");
        shell.querySelector(".ts-subtitle").textContent = value("subtitle");
        shell.querySelector(".ts-primary").textContent = value("button");
        const logo = value("logo");
        const brand = shell.querySelector(".ts-brand");
        if (/^https?:\/\//.test(logo)) {
            let img = brand.querySelector("img");
            if (!img) {
                img = document.createElement("img");
                img.alt = "لوگو";
                brand.replaceChildren(img);
            }
            img.src = logo;
        } else {
            let img = brand.querySelector("img");
            if (!img) {
                img = document.createElement("img");
                brand.replaceChildren(img);
            }
            img.src = window.ToseeSMSAdmin?.logo || "";
            img.alt = "طوسی";
        }
        const art = shell.querySelector(".ts-art");
        if (art) {
            const url = value("image");
            art.style.backgroundImage = /^https?:\/\//.test(url)
                ? `url("${url.replace(/["\\\n\r]/g, "")}")`
                : "";
        }
        previewStep(currentPreviewStep);
    }
    main?.addEventListener("input", update);
    main?.addEventListener("change", update);
    update();
    root.querySelector("[data-ta-launcher-hover]")?.addEventListener("click", (event) => {
        const pressed = event.currentTarget.getAttribute("aria-pressed") !== "true";
        event.currentTarget.setAttribute("aria-pressed", String(pressed));
        root.querySelector(".ta-launcher-preview")?.classList.toggle("is-hover", pressed);
    });
    root.querySelectorAll("[data-ta-color]").forEach((button) =>
        button.addEventListener("click", () => {
            const input = main?.querySelector('[name="s[accent]"]');
            if (!input) return;
            input.value = button.dataset.taColor;
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
        }),
    );
    root.querySelector('[name="ta_accent_hex"]')?.addEventListener("input", (event) => {
        const value = event.currentTarget.value.trim();
        if (!/^#[a-fA-F0-9]{6}$/.test(value)) return;
        const input = main?.querySelector('[name="s[accent]"]');
        if (!input) return;
        input.value = value;
        input.dispatchEvent(new Event("input", { bubbles: true }));
    });
    const previewStage = root.querySelector(".ta-preview-canvas");
    root.querySelectorAll("[data-ta-preview-device]").forEach((button) =>
        button.addEventListener("click", () => {
            if (!previewStage) return;
            const device = button.dataset.taPreviewDevice === "mobile" ? "mobile" : "desktop";
            previewStage.dataset.device = device;
            previewStage.classList.toggle("is-mobile", device === "mobile");
            root.querySelectorAll("[data-ta-preview-device]").forEach((item) => {
                const active = item === button;
                item.classList.toggle("is-active", active);
                item.setAttribute("aria-pressed", String(active));
            });
        }),
    );
    function previewStep(step) {
        if (!shell) return;
        currentPreviewStep = ["phone", "code", "profile"].includes(step) ? step : "phone";
        shell.querySelectorAll("[data-ts-panel]").forEach((panel) => {
            panel.hidden = panel.dataset.tsPanel !== currentPreviewStep;
        });
        const code = currentPreviewStep === "code",
            profile = currentPreviewStep === "profile";
        const label = shell.querySelector("[data-ts-stage-label]"),
            number = shell.querySelector("[data-ts-step]"),
            heading = shell.querySelector("h2"),
            subtitle = shell.querySelector(".ts-subtitle");
        const max = Number(shell.querySelector(".ts-progress")?.getAttribute("aria-valuemax")) || 3;
        if (label)
            label.textContent = profile ? "تکمیل اطلاعات" : code ? "تأیید شماره" : "شماره موبایل";
        if (number) number.textContent = `مرحلهٔ ${profile ? 3 : code ? 2 : 1} از ${max}`;
        const progress = shell.querySelector(".ts-progress");
        if (progress) {
            progress.setAttribute("aria-valuenow", String(profile ? 3 : code ? 2 : 1));
            progress.style.setProperty(
                "--ts-progress",
                `${((profile ? 3 : code ? 2 : 1) / max) * 100}%`,
            );
        }
        if (heading)
            heading.textContent = profile
                ? "اطلاعات حساب را تکمیل کنید"
                : code
                  ? "کد تأیید را وارد کنید"
                  : value("title");
        if (subtitle)
            subtitle.textContent = profile
                ? "شماره تأیید شد؛ این مرحله فقط برای ساخت حساب جدید نمایش داده می‌شود."
                : code
                  ? "کد شش‌رقمی برای شمارهٔ ۰۹۱۲ *** ۱۲۳۴ فرستاده شد."
                  : value("subtitle");
        const cta = shell.querySelector(".ts-primary");
        if (cta) cta.textContent = profile ? "ساخت حساب" : code ? "تأیید و ادامه" : value("button");
        root.querySelectorAll("[data-ta-preview-step]").forEach((item) => {
            const active = item.dataset.taPreviewStep === currentPreviewStep;
            item.classList.toggle("is-active", active);
            item.setAttribute("aria-pressed", String(active));
        });
    }
    root.querySelectorAll("[data-ta-preview-step]").forEach((button) =>
        button.addEventListener("click", () => previewStep(button.dataset.taPreviewStep)),
    );
    let dirty = false,
        submitting = false;
    const submittedForms = new WeakSet();
    const saveBar = root.querySelector(".ta-save"),
        saveState = root.querySelector("[data-ta-save-state]");
    const saveButton = saveBar?.querySelector('button[type="submit"]');
    if (saved && saveButton) saveButton.textContent = "ذخیره شد";
    const markDirty = (event) => {
        if (
            event?.target?.form &&
            event.target.form !== main &&
            !event.target.closest(".ta-module")
        )
            return;
        dirty = true;
        root.dataset.taDirty = "1";
        if (saveBar) saveBar.dataset.dirty = "true";
        if (saveState) saveState.textContent = "تغییرات ذخیره نشده‌اند.";
        if (saved && saveButton)
            saveButton.textContent =
                current === "setup" ? "ذخیره اتصال و وضعیت ورود" : "ذخیره تنظیمات این بخش";
        if (current === "setup") {
            const test = root.querySelector("#ta-test-slot button");
            if (test) test.disabled = true;
            const voiceTest = root.querySelector("#ta-test_voice-slot button");
            if (voiceTest) voiceTest.disabled = true;
        }
    };
    root.querySelector(".ta-module")?.addEventListener("input", markDirty);
    root.querySelector(".ta-module")?.addEventListener("change", markDirty);
    main?.addEventListener("input", markDirty);
    main?.addEventListener("change", markDirty);
    main?.addEventListener("submit", () => {
        submitting = true;
        if (saveState) saveState.textContent = "در حال ذخیره تنظیمات…";
    });
    root.addEventListener("submit", (e) => {
        if (e.defaultPrevented) return;
        if (submittedForms.has(e.target)) {
            e.preventDefault();
            return;
        }
        submittedForms.add(e.target);
        submitting = true;
        root.dataset.taSubmitting = "1";
        const button =
            e.target.querySelector('button[type="submit"],button:not([type])') ||
            (e.target.id ? root.querySelector(`button[form="${CSS.escape(e.target.id)}"]`) : null);
        if (button) {
            button.dataset.loading = "true";
            button.setAttribute("aria-busy", "true");
            button.textContent =
                e.target === main
                    ? "در حال ذخیره…"
                    : e.target.id === "ta-test-form"
                      ? "در حال ارسال آزمایشی…"
                      : e.target.id === "ta-test_voice-form"
                        ? "در حال تماس آزمایشی…"
                        : "در حال انجام…";
            // Do not disable the submitting control before the browser includes its value.
            button.style.pointerEvents = "none";
        }
    });
    window.addEventListener("beforeunload", (e) => {
        if (dirty && !submitting) {
            e.preventDefault();
            e.returnValue = "";
        }
    });
    root.querySelectorAll(".ta-nav [data-ta-tab]").forEach((link) =>
        link.addEventListener("keydown", (e) => {
            if (!["ArrowUp", "ArrowDown", "Home", "End"].includes(e.key)) return;
            e.preventDefault();
            const links = [...root.querySelectorAll(".ta-nav [data-ta-tab]")];
            let i = links.indexOf(link);
            i =
                e.key === "Home"
                    ? 0
                    : e.key === "End"
                      ? links.length - 1
                      : (i + (e.key === "ArrowDown" ? 1 : -1) + links.length) % links.length;
            links[i].focus();
        }),
    );
    document.getElementById("ta-unlink-form")?.addEventListener("submit", (e) => {
        if (!confirm("اتصال شمارهٔ تأییدشدهٔ این کاربر حذف شود؟")) e.preventDefault();
    });
    function audience(id, focus = false) {
        if (!["customer", "admin"].includes(id)) id = "customer";
        root.querySelectorAll("[data-ta-audience-panel]").forEach(
            (el) => (el.hidden = el.dataset.taAudiencePanel !== id),
        );
        root.querySelectorAll("[data-ta-audience]").forEach((el) => {
            const active = el.dataset.taAudience === id;
            el.setAttribute("aria-selected", String(active));
            el.tabIndex = active ? 0 : -1;
            if (active && focus) el.focus();
        });
        try {
            sessionStorage.setItem("tosee-admin-audience", id);
        } catch (_) {}
    }
    root.querySelectorAll("[data-ta-audience]").forEach((el) => {
        el.addEventListener("click", () => audience(el.dataset.taAudience));
        el.addEventListener("keydown", (e) => {
            if (!["ArrowLeft", "ArrowRight", "Home", "End"].includes(e.key)) return;
            e.preventDefault();
            const next =
                e.key === "Home"
                    ? "customer"
                    : e.key === "End"
                      ? "admin"
                      : el.dataset.taAudience === "customer"
                        ? "admin"
                        : "customer";
            audience(next, true);
        });
    });
    let initialAudience = "customer";
    try {
        initialAudience = sessionStorage.getItem("tosee-admin-audience") || initialAudience;
    } catch (_) {}
    audience(initialAudience);
    root.addEventListener("change", (e) => {
        const el = e.target;
        if (el.matches("select")) {
            const old = el.querySelector("[data-ta-legacy-mapping]");
            if (old && !old.selected) old.remove();
        }
    });
    root.querySelectorAll("[data-ta-example]").forEach((example) => {
        const feedback = example.querySelector(".ta-example-feedback");
        example.querySelector("[data-ta-copy]")?.addEventListener("click", async (e) => {
            const text = document.getElementById(e.currentTarget.dataset.taCopy);
            try {
                await copyValue(text);
                feedback.textContent = "متن الگو کپی شد. آن را در حساب طوسی خود ثبت کنید.";
                notify("متن الگو کپی شد.");
            } catch (_) {
                text.focus();
                text.select();
                feedback.textContent = "متن انتخاب شد؛ آن را با گزینهٔ کپی دستگاه خود بردارید.";
            }
        });
        example.querySelector("[data-ta-apply-example]")?.addEventListener("click", () => {
            const mapping = JSON.parse(example.dataset.exampleMap);
            example
                .closest(".ta-rule")
                .querySelectorAll("select")
                .forEach((el) => {
                    const match = el.name.match(/\[map\]\[(token(?:2|3|10|20)?)\]$/);
                    if (match && Object.hasOwn(mapping, match[1])) {
                        el.value = mapping[match[1]];
                        el.querySelector("[data-ta-legacy-mapping]")?.remove();
                    }
                });
            markDirty();
            feedback.textContent =
                "نگاشت نمونه وارد شد. نام الگوی تأییدشده را تنظیم و سپس تنظیمات را ذخیره کنید.";
        });
    });
})();
