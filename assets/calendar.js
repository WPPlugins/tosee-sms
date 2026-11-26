/* Scoped Jalali picker. Owned fields always active; external fields require explicit adapter flags. */
(() => {
    "use strict";
    const cfg = window.ToseeCalendar || {},
        months = [
            "فروردین",
            "اردیبهشت",
            "خرداد",
            "تیر",
            "مرداد",
            "شهریور",
            "مهر",
            "آبان",
            "آذر",
            "دی",
            "بهمن",
            "اسفند",
        ];
    let intl;
    try {
        intl = new Intl.DateTimeFormat("en-US-u-ca-persian", {
            year: "numeric",
            month: "numeric",
            day: "numeric",
            timeZone: "UTC",
        });
        if (intl.resolvedOptions().calendar !== "persian") return;
    } catch {
        return;
    }
    const latin = (s) =>
        String(s).replace(/[۰-۹٠-٩]/g, (c) =>
            String("۰۱۲۳۴۵۶۷۸۹".includes(c) ? "۰۱۲۳۴۵۶۷۸۹".indexOf(c) : "٠١٢٣٤٥٦٧٨٩".indexOf(c)),
        );
    const parts = (day) => {
        const p = Object.fromEntries(
            intl.formatToParts(new Date(day * 86400000)).map((x) => [x.type, x.value]),
        );
        return [+p.year, +p.month, +p.day];
    };
    const key = (p) => p[0] * 10000 + p[1] * 100 + p[2],
        pad = (n) => String(n).padStart(2, "0");
    function toGregorian(s) {
        const m = latin(s)
            .trim()
            .match(/^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$/);
        if (!m || +m[1] < 1200 || +m[1] > 1499) return null;
        const target = key(m.slice(1).map(Number));
        let lo = Math.floor(Date.UTC(+m[1] + 621, 0, 1) / 86400000),
            hi = lo + 730;
        while (lo <= hi) {
            const mid = Math.floor((lo + hi) / 2),
                n = key(parts(mid));
            if (n === target) return new Date(mid * 86400000).toISOString().slice(0, 10);
            if (n < target) lo = mid + 1;
            else hi = mid - 1;
        }
        return null;
    }
    function toJalali(iso) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return "";
        const n = Date.parse(iso + "T00:00:00Z");
        if (!Number.isFinite(n) || new Date(n).toISOString().slice(0, 10) !== iso) return "";
        const p = parts(n / 86400000);
        if (p[0] < 1200 || p[0] > 1499) return "";
        return p[0] + "/" + pad(p[1]) + "/" + pad(p[2]);
    }
    const pairs = new Map();
    let serial = 0,
        queued = false,
        openPair = null;
    function externalSelector() {
        let s = "";
        if (cfg.cf7) s += ",.wpcf7 input[type=date]";
        if (cfg.jet)
            s +=
                ",.jet-engine input[type=date],.jet-form input[type=date],.jet-form-builder input[type=date]";
        if (cfg.woo)
            s += ",.woocommerce input[type=date],form.woocommerce-checkout input[type=date]";
        if (cfg.manual) s += ",input.tosee-jalali[type=date]";
        return s;
    }
    function close(pair, focus = false) {
        if (!pair) return;
        if (pair.popup.hasAttribute("popover") && pair.popup.matches(":popover-open"))
            pair.popup.hidePopover();
        pair.popup.hidden = true;
        pair.button.setAttribute("aria-expanded", "false");
        if (openPair === pair) openPair = null;
        if (focus) pair.button.focus();
    }
    function check(pair) {
        const { input, text, type } = pair;
        const raw = latin(text.value.trim()),
            datetime = type === "datetime-local";
        let iso = "";
        let error = "";
        if (raw) {
            const m = raw.match(
                datetime
                    ? /^(\d{4}[/-]\d{1,2}[/-]\d{1,2})[ T](\d{2}:\d{2}(?::\d{2})?)$/
                    : /^(\d{4}[/-]\d{1,2}[/-]\d{1,2})$/,
            );
            const day = m && toGregorian(m[1]);
            if (!day || (pair.owned && datetime && m[2].length !== 5))
                error = "تاریخ شمسی معتبر بین سال ۱۲۰۰ و ۱۴۹۹ وارد کنید.";
            else {
                iso = day + (datetime ? "T" + m[2] : "");
                const probe = input.cloneNode(false);
                probe.type = type;
                probe.value = iso;
                if (!probe.value || !probe.validity.valid) {
                    error = "تاریخ یا ساعت با محدودهٔ مجاز این فیلد هماهنگ نیست.";
                    iso = "";
                }
            }
        }
        text.setCustomValidity(error);
        pair.error.textContent = error;
        return { iso, error };
    }
    function commit(pair) {
        if (pair.input.disabled || pair.input.readOnly) return;
        const { iso } = check(pair);
        pair.changing = true;
        pair.input.value = iso;
        pair.last = iso;
        pair.input.dispatchEvent(new Event("input", { bubbles: true }));
        pair.input.dispatchEvent(new Event("change", { bubbles: true }));
        pair.changing = false;
    }
    function sync(pair) {
        const { input, text, type } = pair;
        text.disabled = input.disabled;
        text.readOnly = input.readOnly;
        text.required = input.required;
        pair.button.disabled = input.disabled || input.readOnly;
        const [date, time] = input.value.split("T"),
            j = toJalali(date);
        text.value = j + (j && type === "datetime-local" ? " " + (time || "00:00") : "");
        pair.last = input.value;
        text.setCustomValidity("");
        pair.error.textContent = "";
    }
    function draw(pair, year, month) {
        year = Math.max(1200, Math.min(1499, year));
        month = Math.max(1, Math.min(12, month));
        pair.year = year;
        pair.month = month;
        const popup = pair.popup;
        popup.replaceChildren();
        const header = document.createElement("div");
        header.className = "tscal-head";
        const prev = document.createElement("button"),
            next = document.createElement("button"),
            ys = document.createElement("select"),
            ms = document.createElement("select");
        for (const b of [prev, next]) b.type = "button";
        prev.textContent = "ماه قبل";
        next.textContent = "ماه بعد";
        prev.disabled = year === 1200 && month === 1;
        next.disabled = year === 1499 && month === 12;
        ys.setAttribute("aria-label", "سال شمسی");
        ms.setAttribute("aria-label", "ماه شمسی");
        for (let y = 1499; y >= 1200; y--) {
            const o = document.createElement("option");
            o.value = y;
            o.textContent = y;
            ys.append(o);
        }
        months.forEach((m, i) => {
            const o = document.createElement("option");
            o.value = i + 1;
            o.textContent = m;
            ms.append(o);
        });
        ys.value = year;
        ms.value = month;
        function move(d) {
            let m = month + d,
                y = year;
            if (m < 1) {
                m = 12;
                y--;
            }
            if (m > 12) {
                m = 1;
                y++;
            }
            draw(pair, y, m);
        }
        prev.addEventListener("click", () => move(-1));
        next.addEventListener("click", () => move(1));
        ys.addEventListener("change", () => draw(pair, +ys.value, month));
        ms.addEventListener("change", () => draw(pair, year, +ms.value));
        header.append(prev, ms, ys, next);
        popup.append(header);
        const grid = document.createElement("div");
        grid.className = "tscal-grid";
        grid.setAttribute("role", "group");
        grid.setAttribute("aria-label", months[month - 1] + " " + year);
        for (const day of ["ش", "ی", "د", "س", "چ", "پ", "ج"]) {
            const cell = document.createElement("span");
            cell.textContent = day;
            grid.append(cell);
        }
        const first = toGregorian(year + "/" + month + "/1"),
            offset = (new Date(first + "T00:00:00Z").getUTCDay() + 1) % 7;
        for (let i = 0; i < offset; i++) grid.append(document.createElement("span"));
        const current = latin(pair.text.value).split(" ")[0];
        for (let d = 1; d <= 31; d++) {
            const iso = toGregorian(year + "/" + month + "/" + d);
            if (!iso) break;
            const b = document.createElement("button");
            b.type = "button";
            b.textContent = d;
            b.dataset.day = d;
            b.setAttribute("aria-label", d + " " + months[month - 1] + " " + year);
            if (current === year + "/" + pad(month) + "/" + pad(d))
                b.setAttribute("aria-current", "date");
            const probe = pair.input.cloneNode(false);
            probe.type = pair.type;
            probe.value =
                iso +
                (pair.type === "datetime-local"
                    ? "T" + (pair.input.value.split("T")[1] || "00:00")
                    : "");
            if (probe.validity.rangeUnderflow || probe.validity.rangeOverflow) b.disabled = true;
            b.addEventListener("click", () => {
                const time =
                    popup.querySelector("[data-tscal-time]")?.value ||
                    pair.input.value.split("T")[1] ||
                    "00:00";
                pair.text.value =
                    year +
                    "/" +
                    pad(month) +
                    "/" +
                    pad(d) +
                    (pair.type === "datetime-local" ? " " + time : "");
                commit(pair);
                close(pair);
                pair.text.focus();
            });
            b.addEventListener("keydown", (e) => {
                const delta = { ArrowLeft: 1, ArrowRight: -1, ArrowDown: 7, ArrowUp: -7 }[e.key];
                if (delta) {
                    const target = grid.querySelector('[data-day="' + (d + delta) + '"]');
                    if (target && !target.disabled) {
                        e.preventDefault();
                        target.focus();
                    }
                }
            });
            grid.append(b);
        }
        popup.append(grid);
        if (pair.type === "datetime-local") {
            const label = document.createElement("label");
            label.textContent = "ساعت (زمان سایت) ";
            const t = document.createElement("input");
            t.type = "time";
            t.dataset.tscalTime = "";
            t.value = pair.input.value.split("T")[1] || "00:00";
            t.step = pair.input.step || "60";
            t.addEventListener("change", () => {
                const date = pair.text.value.split(/[ T]/)[0];
                if (toGregorian(date)) {
                    pair.text.value = date + " " + t.value;
                    commit(pair);
                }
            });
            label.append(t);
            popup.append(label);
        }
        const footer = document.createElement("div");
        footer.className = "tscal-foot";
        for (const [label, action] of [
            [
                "پاک‌کردن",
                () => {
                    pair.text.value = "";
                    commit(pair);
                    close(pair, true);
                },
            ],
            ["بستن", () => close(pair, true)],
        ]) {
            const b = document.createElement("button");
            b.type = "button";
            b.textContent = label;
            b.addEventListener("click", action);
            footer.append(b);
        }
        popup.append(footer);
    }
    function attach(input) {
        if (pairs.has(input) || input.dataset.toseeCalendar === "off") return;
        const owned = input.dataset.toseeDate === "1";
        if (
            input._flatpickr ||
            input.hasAttribute("data-jdp") ||
            input.hasAttribute("data-jdp-only-date") ||
            input.classList.contains("hasDatepicker") ||
            input.closest(".flatpickr-wrapper")
        )
            return;
        const type = input.type;
        if (!["date", "datetime-local"].includes(type)) return;
        const wrap = document.createElement("span"),
            text = document.createElement("input"),
            button = document.createElement("button"),
            popup = document.createElement("div"),
            error = document.createElement("small");
        const id = "tscal-" + ++serial;
        wrap.className = "tscal";
        text.type = "text";
        text.dir = "ltr";
        text.autocomplete = "off";
        text.placeholder = type === "date" ? "۱۴۰۵/۰۸/۱۵" : "۱۴۰۵/۰۸/۱۵ ۱۴:۳۰";
        text.id = id;
        const label = input.id
            ? document.querySelector('label[for="' + CSS.escape(input.id) + '"]')
            : null;
        text.setAttribute(
            "aria-label",
            (label?.textContent?.trim() ||
                input.closest("label")?.querySelector("span")?.textContent?.trim() ||
                input.getAttribute("aria-label") ||
                "تاریخ") + "، شمسی",
        );
        if (owned && input.name)
            text.name = input.name.endsWith("]")
                ? input.name.replace(/\[([^\]]+)\]$/, "[$1_tosee_jalali]")
                : input.name + "_tosee_jalali";
        if (input.getAttribute("form")) text.setAttribute("form", input.getAttribute("form"));
        error.id = id + "-error";
        error.className = "tscal-error";
        error.setAttribute("aria-live", "polite");
        text.setAttribute(
            "aria-describedby",
            [input.getAttribute("aria-describedby"), error.id].filter(Boolean).join(" "),
        );
        button.type = "button";
        button.textContent = "انتخاب تاریخ";
        button.setAttribute("aria-expanded", "false");
        button.setAttribute("aria-controls", id + "-popup");
        button.setAttribute("aria-haspopup", "dialog");
        popup.id = id + "-popup";
        popup.className = "tscal-popup";
        if (typeof popup.showPopover === "function") popup.setAttribute("popover", "manual");
        popup.hidden = true;
        popup.setAttribute("role", "dialog");
        popup.setAttribute("aria-label", "انتخاب تاریخ شمسی");
        wrap.append(text, button, error, popup);
        input.insertAdjacentElement("afterend", wrap);
        const pair = {
            input,
            text,
            button,
            popup,
            error,
            wrap,
            type,
            owned,
            initialValue: input.value,
            changing: false,
            last: "",
        };
        pairs.set(input, pair);
        input.type = "hidden";
        input.dataset.toseeCalendarBound = "1";
        if (label)
            label.addEventListener("click", (e) => {
                e.preventDefault();
                text.focus();
            });
        text.addEventListener("input", () => commit(pair));
        input.addEventListener("input", () => {
            if (!pair.changing) sync(pair);
        });
        input.addEventListener("change", () => {
            if (!pair.changing) sync(pair);
        });
        button.addEventListener("click", () => {
            if (!popup.hidden) {
                close(pair, true);
                return;
            }
            close(openPair);
            const j = latin(text.value).match(/^(\d{4})[/-](\d{1,2})/),
                today = parts(
                    Date.parse(
                        (cfg.today || new Date().toISOString().slice(0, 10)) + "T00:00:00Z",
                    ) / 86400000,
                );
            draw(pair, j ? +j[1] : today[0], j ? +j[2] : today[1]);
            popup.hidden = false;
            if (popup.hasAttribute("popover")) {
                popup.showPopover();
                const r = button.getBoundingClientRect(),
                    w = popup.getBoundingClientRect().width,
                    h = popup.getBoundingClientRect().height;
                popup.style.left = Math.max(16, Math.min(r.right - w, innerWidth - w - 16)) + "px";
                popup.style.top =
                    Math.max(
                        16,
                        r.bottom + h + 6 < innerHeight
                            ? r.bottom + 6
                            : Math.min(r.top - h - 6, innerHeight - h - 16),
                    ) + "px";
            }
            button.setAttribute("aria-expanded", "true");
            openPair = pair;
            popup.querySelector("select")?.focus();
        });
        wrap.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && !popup.hidden) {
                e.preventDefault();
                close(pair, true);
            }
        });
        if (input.form)
            input.form.addEventListener("reset", () =>
                setTimeout(() => {
                    pair.input.value = pair.initialValue;
                    sync(pair);
                    close(pair);
                }, 0),
            );
        sync(pair);
    }
    function scan() {
        queued = false;
        for (const [input, pair] of pairs) {
            if (!input.isConnected) {
                pair.wrap.remove();
                pairs.delete(input);
            } else {
                if (pair.text.disabled !== input.disabled) pair.text.disabled = input.disabled;
                if (pair.text.readOnly !== input.readOnly) pair.text.readOnly = input.readOnly;
                if (pair.text.required !== input.required) pair.text.required = input.required;
                const disabled = input.disabled || input.readOnly;
                if (pair.button.disabled !== disabled) pair.button.disabled = disabled;
                if (!pair.changing && input.value !== pair.last) sync(pair);
            }
        }
        document
            .querySelectorAll(
                'input[data-tosee-date="1"]:is([type=date],[type=datetime-local])' +
                    externalSelector(),
            )
            .forEach(attach);
    }
    function schedule() {
        if (!queued) {
            queued = true;
            requestAnimationFrame(scan);
        }
    }
    document.addEventListener(
        "submit",
        (e) => {
            for (const pair of pairs.values())
                if (
                    pair.input.form === e.target &&
                    !pair.input.disabled &&
                    !pair.text.disabled &&
                    !pair.text.closest("[hidden]")
                ) {
                    check(pair);
                    if (!pair.text.checkValidity()) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        pair.text.reportValidity();
                        pair.text.focus();
                        break;
                    }
                }
        },
        true,
    );
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && openPair) {
            e.preventDefault();
            close(openPair, true);
        }
    });
    window.addEventListener("resize", () => close(openPair));
    document.addEventListener("pointerdown", (e) => {
        if (openPair && !openPair.wrap.contains(e.target)) close(openPair);
    });
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", scan);
    else scan();
    new MutationObserver(schedule).observe(document.documentElement, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: ["disabled", "readonly", "required", "min", "max", "step", "value"],
    });
})();
