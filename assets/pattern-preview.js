(() => {
    "use strict";
    const ready = new WeakSet();
    function init(widget) {
        if (ready.has(widget)) return;
        ready.add(widget);
        const text = widget.querySelector("[data-tsp-text]"),
            name = widget.querySelector("[data-tsp-name]"),
            preview = widget.querySelector("[data-tsp-preview]"),
            validation = widget.querySelector("[data-tsp-validation]"),
            feedback = widget.querySelector("[data-tsp-feedback]");
        function render() {
            const values = {},
                errors = [];
            widget.querySelectorAll("[data-tsp-token]").forEach((input) => {
                const token = input.dataset.tspToken,
                    value = input.value;
                values[token] = value;
                const spaces = (value.match(/ /g) || []).length,
                    limit = token === "token10" ? 5 : token === "token20" ? 8 : 0;
                if (
                    !value.trim() ||
                    Array.from(value).length > 100 ||
                    /[\r\n\t_]/u.test(value) ||
                    spaces > limit
                )
                    errors.push(
                        "%" +
                            token +
                            " (" +
                            (limit ? "حداکثر " + limit + " فاصله" : "بدون فاصله") +
                            ")",
                    );
            });
            preview.textContent = text.value.replace(
                /%token(?:20|10|3|2)?(?![A-Za-z0-9_])/g,
                (match) => values[match.slice(1)] || "«مقدار نمونه وارد نشده»",
            );
            validation.textContent = errors.length
                ? "مقدار نمونهٔ " +
                  errors.join("، ") +
                  " با ضوابط متغیر سازگار نیست: مقدار را خالی نگذارید؛ حداکثر ۱۰۰ نویسه، بدون زیرخط، تب یا خط جدید."
                : "";
        }
        // Preview values are not persistent controls and must not mark the order/settings dirty.
        for (const type of ["input", "change"])
            widget.addEventListener(type, (event) => {
                if (event.target.matches("[data-tsp-token]")) {
                    event.stopPropagation();
                    render();
                }
            });
        widget.addEventListener("click", async (event) => {
            const button = event.target.closest("[data-tsp-copy]");
            if (!button) return;
            event.preventDefault();
            const field = button.dataset.tspCopy === "name" ? name : text;
            try {
                let copied = false;
                if (navigator.clipboard?.writeText) {
                    try {
                        await navigator.clipboard.writeText(field.value);
                        copied = true;
                    } catch {}
                }
                if (!copied) {
                    field.hidden = false;
                    field.focus();
                    field.select();
                    copied = document.execCommand("copy");
                    if (copied && field === name) field.hidden = true;
                }
                if (!copied) throw new Error("copy");
                feedback.textContent =
                    button.dataset.tspCopy === "name"
                        ? "نام الگو کپی شد."
                        : "متن الگو کپی شد؛ آن را در پنل طوسی ثبت کنید.";
                button.focus();
            } catch {
                field.hidden = false;
                field.focus();
                field.select();
                feedback.textContent =
                    "کپی خودکار ممکن نیست؛ متن انتخاب شد، از فرمان کپی دستگاه استفاده کنید.";
            }
        });
        render();
    }
    function scan(node) {
        if (!(node instanceof Element) && node !== document) return;
        if (node.matches?.("[data-tsp-pattern]")) init(node);
        node.querySelectorAll("[data-tsp-pattern]").forEach(init);
    }
    scan(document);
    new MutationObserver((records) => {
        for (const record of records)
            for (const node of record.addedNodes) if (node.nodeType === 1) scan(node);
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
