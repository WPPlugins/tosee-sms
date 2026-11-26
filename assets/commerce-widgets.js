(() => {
    "use strict";
    document.querySelectorAll(".tsc-product-search").forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = "1";
        const input = form.querySelector("[type=search]"),
            box = form.querySelector(".tsc-popover"),
            list = box.querySelector("ul"),
            status = box.querySelector("[role=status]");
        let timer,
            controller,
            version = 0;
        input.addEventListener("input", () => {
            clearTimeout(timer);
            controller?.abort();
            const run = ++version,
                q = input.value.trim();
            if (q.length < 2) {
                box.hidden = true;
                return;
            }
            timer = setTimeout(async () => {
                controller = new AbortController();
                box.hidden = false;
                status.textContent = "در حال جستجو…";
                list.replaceChildren();
                const finish = window.ToseeLoading?.begin(list, "rows");
                try {
                    const url = new URL(ToseeWidgets.ajax);
                    url.searchParams.set("action", "tosee_product_search");
                    url.searchParams.set("q", q);
                    const r = await fetch(url, { signal: controller.signal }),
                        json = await r.json();
                    if (run !== version) return;
                    if (!json.success) throw Error();
                    for (const p of json.data) {
                        const li = document.createElement("li"),
                            a = document.createElement("a"),
                            img = document.createElement("img"),
                            span = document.createElement("span");
                        a.href = p.url;
                        img.src = p.image;
                        img.alt = "";
                        span.textContent = p.name + " · " + p.price;
                        a.append(img, span);
                        li.append(a);
                        list.append(li);
                    }
                    status.textContent = json.data.length ? "نتایج جستجو" : "محصولی پیدا نشد.";
                } catch (e) {
                    if (e.name !== "AbortError" && run === version)
                        status.textContent = "جستجوی سریع در دسترس نیست؛ دکمه جستجو را بزنید.";
                } finally {
                    finish?.();
                }
            }, 300);
        });
        form.addEventListener("keydown", (e) => {
            if (e.key === "Escape") box.hidden = true;
        });
        document.addEventListener("click", (e) => {
            if (!form.contains(e.target)) box.hidden = true;
        });
    });
})();
