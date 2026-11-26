(() => {
    "use strict";
    const samples = {
        title: "تحویل زمان‌بندی‌شده",
        date: "۱۴۰۵/۰۸/۲۰",
        time: "۹ تا ۱۲",
        summary: "۱۴۰۵/۰۸/۲۰ ساعت ۹ تا ۱۲",
        pickup_address: "تهران، خیابان نمونه، پلاک ۱",
        status: "در حال آماده‌سازی",
    };
    function sms(s) {
        const widget = s.querySelector("[data-tsp-pattern]");
        if (!widget) return;
        const text = widget.querySelector("[data-tsp-text]");
        widget.dataset.tdBrand = widget.dataset.tdBrand || text.value.split("\n")[0];
        let body =
            widget.dataset.tdBrand +
            "\n" +
            (s.dataset.tdSms === "admin" ? "سفارش جدید" : "سفارش") +
            " %token\n";
        s.querySelectorAll("[data-td-map]").forEach((e) => {
            body += e.selectedOptions[0].textContent + ": %" + e.dataset.tdMap + "\n";
            const label = widget.querySelector('[data-tsp-label="' + e.dataset.tdMap + '"]');
            if (label) label.textContent = e.selectedOptions[0].textContent;
            const input = widget.querySelector('[data-tsp-token="' + e.dataset.tdMap + '"]');
            if (input) input.value = samples[e.value] || "";
        });
        text.value = body.trim();
        widget
            .querySelector("[data-tsp-token]")
            ?.dispatchEvent(new Event("input", { bubbles: true }));
    }
    document.addEventListener("change", (e) => {
        if (e.target.hasAttribute("data-td-map")) {
            const section = e.target.closest("[data-td-sms]");
            if (section) sms(section);
        }
    });
    function scan() {
        document.querySelectorAll("[data-td-sms]").forEach(sms);
    }
    scan();
    new MutationObserver((records) => {
        if (
            records.some((r) =>
                [...r.addedNodes].some(
                    (n) =>
                        n.nodeType === 1 &&
                        (n.matches?.(".td-admin") || n.querySelector?.(".td-admin")),
                ),
            )
        )
            scan();
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
