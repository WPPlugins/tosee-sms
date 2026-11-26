(() => {
    "use strict";
    function init() {
        const root = document.querySelector(".ta-app"),
            config = window.ToseeSMSAdmin || {},
            guide = config.guide;
        if (
            !root ||
            !guide ||
            !Array.isArray(guide.steps) ||
            !guide.steps.length ||
            !window.HTMLDialogElement
        )
            return;
        const launchers = [...root.querySelectorAll("[data-ta-tour-start]")];
        let local = false;
        try {
            local = localStorage.getItem(guide.key) === "1";
        } catch (_) {}
        for (const el of launchers) {
            el.textContent = guide.title;
            el.dataset.guideUnseen = guide.seen || local ? "0" : "1";
        }
        const dialog = document.createElement("dialog");
        dialog.className = "ta-tour";
        dialog.dir = "rtl";
        dialog.setAttribute("aria-labelledby", "ta-tour-title");
        dialog.setAttribute("aria-describedby", "ta-tour-text");
        const accent = getComputedStyle(root).getPropertyValue("--ta-guide-accent");
        if (accent) dialog.style.setProperty("--ta-guide-accent", accent);
        dialog.innerHTML =
            '<div class="ta-tour-focus" aria-hidden="true"></div><section class="ta-tour-card"><header><span class="ta-tour-eyebrow"></span><button type="button" class="ta-tour-close" aria-label="بستن راهنما">×</button></header><p class="ta-tour-progress" aria-live="polite"></p><h2 id="ta-tour-title"></h2><p id="ta-tour-text"></p><div class="ta-tour-dots" aria-hidden="true"></div><footer><button type="button" class="ta-tour-skip">بستن راهنما</button><div><button type="button" class="ta-tour-prev">قبلی</button><button type="button" class="ta-tour-next">بعدی</button></div></footer></section>';
        dialog.querySelector(".ta-tour-eyebrow").textContent = guide.title;
        document.body.append(dialog);
        const card = dialog.querySelector(".ta-tour-card"),
            focus = dialog.querySelector(".ta-tour-focus"),
            next = dialog.querySelector(".ta-tour-next"),
            prev = dialog.querySelector(".ta-tour-prev");
        let index = 0,
            target,
            launcher,
            frame;
        function persist(state) {
            for (const el of launchers) el.dataset.guideUnseen = "0";
            try {
                localStorage.setItem(guide.key, "1");
            } catch (_) {}
            if (config.ajax && config.nonce)
                fetch(config.ajax, {
                    method: "POST",
                    credentials: "same-origin",
                    body: new URLSearchParams({
                        action: "tosee_sms_tour",
                        nonce: config.nonce,
                        section: guide.section,
                        state,
                    }),
                }).catch(() => {});
        }
        function position() {
            if (!dialog.open) return;
            const r = (target || root).getBoundingClientRect(),
                vw = innerWidth,
                vh = innerHeight;
            const left = Math.max(8, r.left - 7),
                top = Math.max(8, Math.min(vh - 40, r.top - 7)),
                right = Math.min(vw - 8, r.right + 7),
                bottom = Math.max(top + 20, Math.min(vh - 8, r.bottom + 7));
            focus.style.cssText = `left:${left}px;top:${top}px;width:${Math.max(0, right - left)}px;height:${Math.max(0, bottom - top)}px`;
            const width = Math.min(400, vw - 24);
            card.style.width = width + "px";
            const height = card.offsetHeight;
            card.style.left = Math.max(12, Math.min(vw - width - 12, right - width)) + "px";
            let y = bottom + 16;
            if (y + height > vh - 12) y = top - height - 16;
            if (y < 12) y = Math.max(12, (vh - height) / 2);
            card.style.top = y + "px";
        }
        function show() {
            const s = guide.steps[index];
            target = root.querySelector(s.target) || root.querySelector("main") || root;
            dialog.querySelector("#ta-tour-title").textContent = s.title;
            dialog.querySelector("#ta-tour-text").textContent = s.text;
            dialog.querySelector(".ta-tour-progress").textContent =
                `گام ${index + 1} از ${guide.steps.length}`;
            const dots = dialog.querySelector(".ta-tour-dots");
            dots.replaceChildren();
            guide.steps.forEach((_, i) => {
                const d = document.createElement("span");
                if (i === index) d.className = "active";
                dots.append(d);
            });
            prev.disabled = index === 0;
            next.textContent = index === guide.steps.length - 1 ? "پایان راهنما" : "بعدی";
            if (target !== root.querySelector("main"))
                target.scrollIntoView({ block: "center", behavior: "instant" });
            position();
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                position();
                next.focus({ preventScroll: true });
            });
        }
        function close(state = "dismissed") {
            if (!dialog.open) return;
            dialog.close();
            persist(state);
            launcher?.focus({ preventScroll: true });
        }
        for (const el of launchers)
            el.addEventListener("click", () => {
                if (dialog.open) return;
                launcher = el;
                index = 0;
                persist("opened");
                dialog.showModal();
                show();
            });
        next.addEventListener("click", () => {
            if (index === guide.steps.length - 1) close("done");
            else {
                index++;
                show();
            }
        });
        prev.addEventListener("click", () => {
            if (index > 0) {
                index--;
                show();
            }
        });
        dialog.querySelector(".ta-tour-close").addEventListener("click", () => close());
        dialog.querySelector(".ta-tour-skip").addEventListener("click", () => close());
        dialog.addEventListener("cancel", (e) => {
            e.preventDefault();
            close();
        });
        dialog.addEventListener("keydown", (e) => {
            if (e.key === "ArrowLeft") {
                e.preventDefault();
                next.click();
            }
            if (e.key === "ArrowRight" && !prev.disabled) {
                e.preventDefault();
                prev.click();
            }
        });
        const reposition = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(position);
        };
        window.addEventListener("resize", reposition);
        window.addEventListener("scroll", reposition, { passive: true });
        root.addEventListener("tosee:panel-loaded", () => {
            if (dialog.open) show();
        });
    }
    if (document.readyState === "loading")
        document.addEventListener("DOMContentLoaded", init, { once: true });
    else init();
})();
