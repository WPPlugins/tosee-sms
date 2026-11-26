(($) => {
    "use strict";
    let pending = false;
    function refresh() {
        if (pending || !document.querySelector(".tsh-host")) return;
        pending = true;
        const loading = [...document.querySelectorAll(".tsh-cart-panel[open]")].map((el) =>
            window.ToseeLoading?.begin(el),
        );
        $.get(window.ToseeHeader.ajax, { action: "tosee_shop_header" })
            .done((r) => {
                if (r.success)
                    document.querySelectorAll(".tsh-host").forEach((h) => {
                        const open = !!h.querySelector(".tsh-cart-panel[open]");
                        h.innerHTML = r.data.html;
                        if (open) h.querySelector(".tsh-cart-panel")?.setAttribute("open", "");
                    });
            })
            .always(() => {
                loading.forEach((done) => done?.());
                pending = false;
            });
    }
    $(refresh);
    $(document.body).on(
        "added_to_cart removed_from_cart wc_fragments_refreshed updated_wc_div updated_checkout tosee_cart_updated",
        refresh,
    );
    window.addEventListener("pageshow", refresh);
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) refresh();
    });
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape")
            document.querySelectorAll(".tsh details[open]").forEach((d) => (d.open = false));
    });
    document.addEventListener("click", (e) =>
        document.querySelectorAll(".tsh details[open]").forEach((d) => {
            if (!d.contains(e.target)) d.open = false;
        }),
    );
    const editor = document.querySelector(".tsh-editor");
    if (editor) {
        const preview = editor.querySelector(".tsh-preview .tsh");
        function update() {
            editor.querySelectorAll("[data-tsh-control]").forEach((i) => {
                const k = i.dataset.tshControl;
                if (["cart", "notifications", "address"].includes(k))
                    preview.querySelector(".tsh-" + k).hidden = !i.checked;
                else if (k !== "shop_mode")
                    preview.style.setProperty(
                        "--tsh-" + (k === "background" ? "bg" : k),
                        i.value + (["size", "gap", "radius"].includes(k) ? "px" : ""),
                    );
            });
            const empty = editor.querySelector("[data-tsh-empty]").checked,
                a = preview.querySelector(".tsh-address");
            a.classList.toggle("is-warning", empty);
            a.querySelector("span").textContent = empty ? "ثبت آدرس تحویل" : "تحویل به خانه";
        }
        editor.addEventListener("input", update);
        editor.addEventListener("change", update);
    }
})(jQuery);
