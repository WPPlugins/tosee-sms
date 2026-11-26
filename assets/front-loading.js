(() => {
    "use strict";
    if (window.ToseeLoading) return;
    const active = new Map();
    let observed = new WeakMap();
    const watched =
        ".ts-shell form,.tsq,[data-td-choice],[data-tly-product],[data-tly-redeem],[data-tsa-phone-change]";
    function begin(element, mode = "compact") {
        const el = typeof element === "string" ? document.querySelector(element) : element;
        if (!el || !el.isConnected) return () => {};
        let state = active.get(el);
        if (!state) {
            state = {
                count: 0,
                mode,
                node: null,
                previous: el.getAttribute("aria-busy"),
                owned: el.getAttribute("aria-busy") !== "true",
            };
            active.set(el, state);
            if (state.owned) el.setAttribute("aria-busy", "true");
            state.show = setTimeout(() => {
                if (!active.has(el) || !el.isConnected) return;
                const box = document.createElement(el.tagName === "UL" ? "li" : "span");
                box.className = "ts-front-skeleton ts-front-skeleton--" + mode;
                box.setAttribute("aria-hidden", "true");
                const count = mode === "page" ? 8 : mode === "rows" ? 5 : 3;
                for (let i = 0; i < count; i++) {
                    const line = document.createElement("span");
                    line.className = "ts-front-skeleton-line";
                    box.append(line);
                }
                el.classList.add("ts-front-loading");
                el.classList.toggle("ts-front-loading--cover", mode === "page" || mode === "rows");
                el.append(box);
                state.node = box;
            }, 140);
        }
        state.count++;
        let done = false;
        const finish = () => {
            if (done) return;
            done = true;
            clearTimeout(limit);
            if (active.get(el) !== state) return;
            if (--state.count > 0) return;
            clearTimeout(state.show);
            state.node?.remove();
            el.classList.remove("ts-front-loading", "ts-front-loading--cover");
            active.delete(el);
            if (state.owned && el.getAttribute("aria-busy") === "true") {
                if (state.previous === null) el.removeAttribute("aria-busy");
                else el.setAttribute("aria-busy", state.previous);
            }
        };
        // A blocked navigation or abandoned third-party request must never trap the page.
        const limit = setTimeout(finish, 15000);
        return finish;
    }
    function clear() {
        for (const [el, s] of active) {
            clearTimeout(s.show);
            s.node?.remove();
            el.classList.remove("ts-front-loading", "ts-front-loading--cover");
            if (s.owned && el.getAttribute("aria-busy") === "true") {
                if (s.previous === null) el.removeAttribute("aria-busy");
                else el.setAttribute("aria-busy", s.previous);
            }
        }
        active.clear();
        observed = new WeakMap();
    }
    window.ToseeLoading = { begin, clear };
    function sync(el) {
        if (!(el instanceof Element) || !el.matches(watched)) return;
        if (el.getAttribute("aria-busy") === "true") {
            if (!active.has(el) && !observed.has(el)) observed.set(el, begin(el));
        } else if (observed.has(el)) {
            observed.get(el)();
            observed.delete(el);
        }
    }
    function init() {
        document.querySelectorAll(watched).forEach(sync);
        new MutationObserver((records) => {
            for (const r of records) {
                if (r.type === "attributes") sync(r.target);
                else {
                    for (const n of r.addedNodes)
                        if (n instanceof Element) {
                            sync(n);
                            n.querySelectorAll(watched).forEach(sync);
                        }
                }
            }
        }).observe(document.body, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ["aria-busy"],
        });
        const dirty = new WeakSet();
        document.addEventListener("input", (e) => {
            const f = e.target.closest("form");
            if (f) dirty.add(f);
        });
        document.addEventListener("change", (e) => {
            const f = e.target.closest("form");
            if (f) dirty.add(f);
        });
        document.addEventListener("click", (e) => {
            const a = e.target.closest("a");
            if (
                !a ||
                e.defaultPrevented ||
                e.button !== 0 ||
                e.ctrlKey ||
                e.metaKey ||
                e.shiftKey ||
                e.altKey ||
                a.hasAttribute("download") ||
                (a.target && a.target !== "_self")
            )
                return;
            const nav = a.closest(".woocommerce-MyAccount-navigation");
            const content = document.querySelector(
                window.ToseeFrontLoading?.account
                    ? ".woocommerce-MyAccount-content"
                    : "body.tosee-account-ui .woocommerce-MyAccount-content",
            );
            if (
                !nav ||
                !content ||
                a.closest(".woocommerce-MyAccount-navigation-link--customer-logout")
            )
                return;
            const url = new URL(a.href, location.href);
            if (url.origin !== location.origin || url.href === location.href || url.hash) return;
            if ([...document.forms].some((f) => content.contains(f) && dirty.has(f))) return;
            begin(content, "page");
        });
        document.addEventListener("submit", (e) => {
            const form = e.target;
            if (
                !(form instanceof HTMLFormElement) ||
                !form.closest(".woocommerce-MyAccount-content,.tc-customer,.tly-app") ||
                form.matches(".checkout") ||
                !form.checkValidity()
            )
                return;
            setTimeout(() => {
                if (!e.defaultPrevented) begin(form);
            }, 0);
        });
        if (window.jQuery) {
            const $ = window.jQuery;
            let checkoutDone = [],
                cartDone = [];
            const stop = (list) => {
                list.splice(0).forEach((fn) => fn());
            };
            $(document.body)
                .on("update_checkout.toseeSkeleton", () => {
                    stop(checkoutDone);
                    if (
                        !window.ToseeFrontLoading?.commerce &&
                        !window.ToseeFrontLoading?.account &&
                        !document.body.matches(".tosee-commerce-ui,.tosee-account-ui") &&
                        !document.querySelector(
                            "[data-tsc-checkout],[data-td-choice],.tsc-checkout-editor",
                        )
                    )
                        return;
                    document
                        .querySelectorAll(".woocommerce-checkout-review-order")
                        .forEach((el) => checkoutDone.push(begin(el, "compact")));
                })
                .on("updated_checkout.toseeSkeleton checkout_error.toseeSkeleton", () =>
                    stop(checkoutDone),
                );
            $(document.body)
                .on("tosee_cart_loading.toseeSkeleton", () => {
                    stop(cartDone);
                    document
                        .querySelectorAll("[data-ts-live-cart],.tsc-mini-cart,.tsc-cart-totals")
                        .forEach((el) => cartDone.push(begin(el, "compact")));
                })
                .on("tosee_cart_updated.toseeSkeleton tosee_cart_idle.toseeSkeleton", () =>
                    stop(cartDone),
                );
        }
    }
    if (document.readyState === "loading")
        document.addEventListener("DOMContentLoaded", init, { once: true });
    else init();
    window.addEventListener("pageshow", (e) => {
        if (e.persisted) clear();
    });
    window.addEventListener("pagehide", clear);
})();
