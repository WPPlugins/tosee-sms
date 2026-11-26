(() => {
    "use strict";
    function init() {
        const root = document.querySelector(".ta-app");
        if (!root) return;
        const config = window.ToseeSMSAdmin || {};
        const filters = ["sms_status", "sms_event", "sms_days", "sms_page"];
        const states = new Map();
        let suspended = false;

        function directURL(region) {
            const url = new URL(region.dataset.taFallback, location.href);
            if (region.dataset.taAsync === "reports") {
                const current = new URL(location.href);
                filters.forEach((key) => {
                    if (current.searchParams.has(key))
                        url.searchParams.set(key, current.searchParams.get(key));
                    else url.searchParams.delete(key);
                });
            }
            return url.href;
        }

        function failure(region, message) {
            const box = document.createElement("div");
            box.className = "ta-card ta-load-error";
            const text = document.createElement("p");
            text.setAttribute("role", "alert");
            text.textContent = message;
            const actions = document.createElement("div");
            actions.className = "ta-load-actions";
            const retry = document.createElement("button");
            retry.type = "button";
            retry.className = "button";
            retry.dataset.taRetry = "";
            retry.textContent = "تلاش دوباره";
            const fallback = document.createElement("a");
            fallback.className = "button";
            fallback.href = directURL(region);
            fallback.textContent = "نمایش مستقیم اطلاعات";
            actions.append(retry, fallback);
            box.append(text, actions);
            region.replaceChildren(box);
            region.dataset.taState = "error";
        }

        async function load(region, focus = false) {
            const state = states.get(region);
            if (!state || suspended) return;
            state.controller?.abort();
            const request = ++state.request;
            const controller = new AbortController();
            state.controller = controller;
            region.setAttribute("aria-busy", "true");
            region.dataset.taState = "loading";
            region.replaceChildren(state.placeholder.cloneNode(true));
            const timeout = window.setTimeout(() => controller.abort(), 15000);
            try {
                if (!config.ajax || !config.panelNonce)
                    throw new Error("اطلاعات این صفحه کامل نیست؛ صفحه را تازه کنید.");
                const url = new URL(config.ajax, location.href);
                if (region.dataset.taAsync === "reports") {
                    const query = new URLSearchParams(location.search);
                    filters.forEach((key) => {
                        if (query.has(key)) url.searchParams.set(key, query.get(key));
                    });
                }
                const response = await fetch(url.href, {
                    method: "POST",
                    credentials: "same-origin",
                    cache: "no-store",
                    signal: controller.signal,
                    body: new URLSearchParams({
                        action: "tosee_sms_admin_panel",
                        nonce: config.panelNonce,
                        panel: region.dataset.taAsync,
                    }),
                });
                let result;
                try {
                    result = await response.json();
                } catch (_) {
                    throw new Error("پاسخ اطلاعات خوانده نشد. دوباره تلاش کنید.");
                }
                if (!result || typeof result !== "object")
                    throw new Error("پاسخ اطلاعات خوانده نشد. صفحه را تازه کنید.");
                if (!response.ok || !result.success || typeof result.data?.html !== "string") {
                    throw new Error(
                        result.data?.message || "دریافت اطلاعات انجام نشد. دوباره تلاش کنید.",
                    );
                }
                if (suspended || request !== state.request) return;
                const template = document.createElement("template");
                template.innerHTML = result.data.html;
                region.replaceChildren(template.content);
                region.dataset.taState = "ready";
                region.setAttribute("aria-busy", "false");
                root.dispatchEvent(
                    new CustomEvent("tosee:panel-loaded", {
                        detail: { panel: region.dataset.taAsync },
                    }),
                );
                if (focus) {
                    const heading = region.querySelector("#ta-send-report h3, h2, h3");
                    if (heading) {
                        heading.tabIndex = -1;
                        heading.focus();
                    }
                }
            } catch (error) {
                if (suspended || request !== state.request) return;
                region.setAttribute("aria-busy", "false");
                failure(
                    region,
                    error.name === "AbortError"
                        ? "دریافت اطلاعات بیش از حد طول کشید. دوباره تلاش کنید."
                        : error.message,
                );
                if (focus) region.querySelector("[data-ta-retry]")?.focus();
            } finally {
                window.clearTimeout(timeout);
                if (request === state.request) {
                    state.controller = null;
                    region.setAttribute("aria-busy", "false");
                }
            }
        }

        function scanPanels() {
            root.querySelectorAll("[data-ta-async]").forEach((region) => {
                if (states.has(region)) return;
                const placeholder = region.querySelector(".ta-skeleton");
                if (!placeholder) return;
                states.set(region, {
                    placeholder: placeholder.cloneNode(true),
                    request: 0,
                    controller: null,
                });
                load(region);
            });
        }
        scanPanels();
        new MutationObserver((records) => {
            if (
                records.some((r) =>
                    [...r.addedNodes].some(
                        (n) =>
                            n.nodeType === 1 &&
                            (n.matches("[data-ta-async]") || n.querySelector("[data-ta-async]")),
                    ),
                )
            )
                scanPanels();
        }).observe(root, { childList: true, subtree: true });

        const reports = root.querySelector('[data-ta-async="reports"]');
        function showReports(url) {
            history.pushState({ ...history.state, toseeReports: true }, "", url.href);
            load(reports, true);
        }
        root.addEventListener("click", (event) => {
            const retry = event.target.closest("[data-ta-retry]");
            if (retry) {
                const region = retry.closest("[data-ta-async]");
                if (region && states.has(region)) load(region, true);
                return;
            }
            if (
                !reports ||
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            )
                return;
            const link = event.target.closest(".ta-pagination a");
            if (
                !link ||
                !reports.contains(link) ||
                link.hasAttribute("download") ||
                (link.target && link.target !== "_self")
            )
                return;
            const url = new URL(link.href, location.href);
            if (
                url.origin !== location.origin ||
                url.pathname !== location.pathname ||
                url.searchParams.get("page") !== "tosee-sms" ||
                url.searchParams.get("tab") !== "logs"
            )
                return;
            event.preventDefault();
            showReports(url);
        });
        root.addEventListener("submit", (event) => {
            if (!reports || event.defaultPrevented || event.target.id !== "ta-report-filter")
                return;
            event.preventDefault();
            const url = new URL(location.href);
            const values = new FormData(event.target);
            filters.forEach((key) => {
                if (values.has(key)) url.searchParams.set(key, String(values.get(key)));
                else url.searchParams.delete(key);
            });
            url.searchParams.set("sms_page", "1");
            showReports(url);
        });
        window.addEventListener("popstate", () => {
            if (reports) load(reports);
        });
        window.addEventListener("pagehide", () => {
            suspended = true;
            states.forEach((state) => state.controller?.abort());
        });
        window.addEventListener("pageshow", (event) => {
            hideNavigation();
            suspended = false;
            if (event.persisted)
                states.forEach((state, region) => {
                    if (region.dataset.taState !== "ready") load(region);
                });
        });
        // Full server-rendered sections also need feedback while navigating. Preserve DOM and forms.
        const main = root.querySelector(".ta-layout > main") || root.querySelector("main");
        let navigation, timer;
        function hideNavigation() {
            if (timer) clearTimeout(timer);
            navigation?.remove();
            navigation = null;
            if (main) {
                main.removeAttribute("data-ta-navigation-loading");
                main.setAttribute("aria-busy", "false");
            }
        }
        function targetURL(value) {
            try {
                const u = new URL(value, location.href);
                return u.origin === location.origin &&
                    u.pathname === location.pathname &&
                    u.searchParams.get("page") === "tosee-sms" &&
                    u.href !== location.href
                    ? u
                    : null;
            } catch (_) {
                return null;
            }
        }
        function showNavigation(label) {
            if (!main || (root.dataset.taDirty === "1" && root.dataset.taSubmitting !== "1"))
                return;
            hideNavigation();
            navigation = document.createElement("section");
            navigation.className = "ta-navigation-placeholder";
            navigation.setAttribute("role", "status");
            navigation.setAttribute("aria-live", "polite");
            const text = document.createElement("p");
            text.textContent = "در حال بارگذاری " + (label?.trim() || "بخش انتخاب‌شده") + "…";
            navigation.append(text);
            const template = root.querySelector("[data-ta-page-skeleton]");
            if (template) navigation.append(template.content.cloneNode(true));
            main.append(navigation);
            main.dataset.taNavigationLoading = "1";
            main.setAttribute("aria-busy", "true");
            timer = setTimeout(() => {
                if (!navigation) return;
                const warning = document.createElement("p");
                warning.textContent =
                    "بارگذاری طول کشیده است. می‌توانید به محتوای همین صفحه برگردید.";
                const restore = document.createElement("button");
                restore.type = "button";
                restore.className = "button";
                restore.textContent = "نمایش همین صفحه";
                restore.addEventListener("click", hideNavigation);
                navigation.append(warning, restore);
            }, 20000);
        }
        root.addEventListener("click", (event) => {
            if (
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            )
                return;
            const link = event.target.closest("a");
            if (
                !link ||
                link.hasAttribute("download") ||
                (link.target && link.target !== "_self") ||
                !targetURL(link.href)
            )
                return;
            showNavigation(link.textContent);
        });
        root.addEventListener("change", (event) => {
            const el = event.target;
            if (el.matches("[data-ta-mobile-nav]") && targetURL(el.value))
                showNavigation(el.selectedOptions[0]?.textContent);
        });
        root.addEventListener("submit", (event) => {
            const f = event.target;
            if (event.defaultPrevented || f.method.toLowerCase() !== "get" || !main?.contains(f))
                return;
            const u = new URL(f.action || location.href, location.href);
            u.search = new URLSearchParams(new FormData(f));
            if (targetURL(u.href)) showNavigation("بخش انتخاب‌شده");
        });
        window.addEventListener("focus", () => {
            if (root.dataset.taDirty === "1" && root.dataset.taSubmitting !== "1") hideNavigation();
        });
    }
    if (document.readyState === "loading")
        document.addEventListener("DOMContentLoaded", init, { once: true });
    else init();
})();
