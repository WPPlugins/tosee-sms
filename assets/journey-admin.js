(function () {
    "use strict";
    function init() {
        var box = document.getElementById("tosee-live-journeys");
        if (!box) return;
        var busy = false;
        var status = box.querySelector(".tosee-live-sync");
        var feed = box.querySelector(".tosee-live-feed");
        var loaded = feed.dataset.loaded === "1";
        var placeholder = feed.querySelector(".ta-skeleton");
        if (placeholder) placeholder = placeholder.cloneNode(true);
        var activeController;
        var suspended = false;
        var generation = 0;
        var attempted = false;
        function failed() {
            var message = loaded
                ? "به‌روزرسانی انجام نشد؛ اطلاعات زیر مربوط به دریافت قبلی است."
                : "دریافت مسیر خرید انجام نشد. دوباره تلاش کنید.";
            status.textContent = message;
            if (loaded) return;
            var error = document.createElement("div");
            error.className = "ta-load-error";
            var text = document.createElement("p");
            text.setAttribute("role", "alert");
            text.textContent = message;
            var actions = document.createElement("div");
            actions.className = "ta-load-actions";
            var retry = document.createElement("button");
            retry.type = "button";
            retry.className = "button";
            retry.textContent = "تلاش دوباره";
            retry.addEventListener("click", refresh);
            var fallback = document.createElement("a");
            fallback.className = "button";
            fallback.href = feed.dataset.fallback;
            fallback.textContent = "نمایش مستقیم اطلاعات";
            actions.append(retry, fallback);
            error.append(text, actions);
            feed.replaceChildren(error);
        }
        function refresh() {
            if (busy || document.hidden || suspended) return;
            busy = true;
            attempted = true;
            var request = ++generation;
            var controller = new AbortController();
            activeController = controller;
            feed.setAttribute("aria-busy", "true");
            if (!loaded && placeholder) feed.replaceChildren(placeholder.cloneNode(true));
            var timeout = window.setTimeout(function () {
                controller.abort();
            }, 12000);
            var data = new FormData();
            data.append("action", "tosee_journey_live_feed");
            data.append("nonce", box.dataset.nonce);
            fetch(box.dataset.url, {
                method: "POST",
                credentials: "same-origin",
                body: data,
                signal: controller.signal,
            })
                .then(function (response) {
                    if (!response.ok) throw new Error("http");
                    return response.json();
                })
                .then(function (result) {
                    if (suspended || request !== generation) return;
                    if (
                        !result ||
                        !result.success ||
                        !result.data ||
                        typeof result.data.html !== "string"
                    )
                        throw new Error("feed");
                    if (!loaded || !feed.contains(document.activeElement)) {
                        var hadFocus = feed.contains(document.activeElement);
                        feed.innerHTML = result.data.html;
                        if (hadFocus) {
                            feed.tabIndex = -1;
                            feed.focus({ preventScroll: true });
                        }
                        loaded = true;
                        feed.dataset.loaded = "1";
                    }
                    status.textContent =
                        "آخرین دریافت: " + new Date().toLocaleTimeString("fa-IR") + " · هر ۸ ثانیه";
                })
                .catch(function () {
                    if (!suspended && request === generation) failed();
                })
                .finally(function () {
                    window.clearTimeout(timeout);
                    if (request === generation) {
                        busy = false;
                        activeController = null;
                        feed.setAttribute("aria-busy", "false");
                    }
                });
        }
        window.setInterval(function () {
            if (loaded) refresh();
        }, 8000);
        document.addEventListener("visibilitychange", function () {
            if (!document.hidden && (loaded || !attempted)) refresh();
        });
        window.addEventListener("pagehide", function () {
            suspended = true;
            generation++;
            busy = false;
            if (activeController) activeController.abort();
        });
        window.addEventListener("pageshow", function (event) {
            suspended = false;
            if (event.persisted) refresh();
        });
        if (!loaded) refresh();
    }
    if (document.readyState === "loading")
        document.addEventListener("DOMContentLoaded", init, { once: true });
    else init();
})();
