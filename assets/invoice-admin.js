(() => {
    "use strict";
    const studio = document.querySelector(".ti-studio");
    if (!studio) return;
    const form = studio.querySelector(".ti-settings");
    const fields = form.elements;
    const buttons = [...studio.querySelectorAll("[data-ti-switch]")];
    const panels = [...studio.querySelectorAll("[data-ti-preview]")];
    const get = (name) => fields.namedItem(name)?.value.trim() ?? "";
    const imageURL = (value) => {
        if (!value) return "";
        try {
            const url = new URL(value);
            return ["https:", "http:"].includes(url.protocol) ? url.href : "";
        } catch {
            return "";
        }
    };
    const images = {};
    for (const key of ["stamp", "signature"])
        images[key] = imageURL(
            studio.querySelector('[data-ti-image="' + key + '"]')?.getAttribute("src"),
        );
    for (const field of studio.querySelectorAll("[data-ti-upload]")) {
        const img = field.querySelector("img");
        images[field.dataset.tiUpload] = imageURL(img.getAttribute("src"));
    }
    function setImage(img, url) {
        if (url) {
            if (img.getAttribute("src") !== url) img.src = url;
        } else img.removeAttribute("src");
        img.hidden = !url;
    }
    function sync() {
        for (const panel of panels) {
            panel.querySelector(".ti-document").dataset.tiTheme = get(
                panel.dataset.tiPreview === "label" ? "label_theme" : "invoice_theme",
            );
        }
        studio.querySelectorAll("[data-ti-value]").forEach((el) => {
            const key = el.dataset.tiValue;
            const value = get(key) || (key === "seller" ? "فروشگاه نمونه" : "");
            el.textContent = value;
            const row = el.closest("[data-ti-row]");
            if (row) row.hidden = !value;
        });
        images.logo = imageURL(get("logo"));
        studio
            .querySelectorAll("[data-ti-image]")
            .forEach((img) => setImage(img, images[img.dataset.tiImage] || ""));
        studio.querySelectorAll("[data-ti-optional-signatures]").forEach((el) => {
            el.hidden = !images.stamp && !images.signature;
        });
    }
    function show(kind) {
        buttons.forEach((button) =>
            button.setAttribute("aria-pressed", String(button.dataset.tiSwitch === kind)),
        );
        panels.forEach((panel) => {
            panel.hidden = panel.dataset.tiPreview !== kind;
        });
    }
    buttons.forEach((button) =>
        button.addEventListener("click", () => show(button.dataset.tiSwitch)),
    );
    form.addEventListener("input", sync);
    form.addEventListener("change", (event) => {
        const name = event.target.name;
        if (name === "label_theme") show("label");
        if (
            name === "invoice_theme" &&
            panels.some((panel) => panel.dataset.tiPreview === "label" && !panel.hidden)
        )
            show(get("mode") === "complete" ? "complete" : "simple");
        if (name === "mode") show(get("mode") === "complete" ? "complete" : "simple");
        sync();
    });
    const status = studio.querySelector("[data-ti-upload-status]");
    studio.querySelectorAll("[data-ti-upload]").forEach((field) => {
        const key = field.dataset.tiUpload;
        const img = field.querySelector("img");
        const clear = field.querySelector("[data-ti-clear]");
        const pick = field.querySelector("[data-ti-pick]");
        const input = field.querySelector("input");
        let frame;
        function apply(id, url) {
            input.value = String(id);
            images[key] = url;
            setImage(img, url);
            clear.hidden = !url;
            input.dispatchEvent(new Event("change", { bubbles: true }));
            sync();
        }
        clear.addEventListener("click", () => {
            apply(0, "");
            status.textContent = "تصویر از تنظیمات فعلی حذف شد؛ تغییر را ذخیره کنید.";
            pick.focus();
        });
        pick.addEventListener("click", () => {
            if (typeof window.wp?.media !== "function") {
                status.textContent = "کتابخانهٔ رسانه بارگذاری نشده است.";
                return;
            }
            if (!frame) {
                frame = window.wp.media({
                    title: "انتخاب تصویر مهر یا امضا",
                    button: { text: "استفاده از تصویر" },
                    library: { type: "image" },
                    multiple: false,
                });
                frame.on("select", () => {
                    const item = frame.state().get("selection").first()?.toJSON();
                    const url = imageURL(item?.sizes?.medium?.url ?? item?.url);
                    if (
                        !item?.id ||
                        !url ||
                        !["image/png", "image/jpeg", "image/webp"].includes(item.mime)
                    ) {
                        status.textContent = "یک تصویر PNG، JPG یا WebP انتخاب کنید.";
                        return;
                    }
                    apply(item.id, url);
                    status.textContent = "تصویر در پیش‌نمایش قرار گرفت؛ تغییر را ذخیره کنید.";
                });
            }
            frame.open();
        });
    });
    sync();
})();
