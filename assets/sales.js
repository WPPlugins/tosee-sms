(() => {
    "use strict";
    const cfg = window.ToseeSales;
    if (!cfg) return;
    const event = cfg.product ? "viewed" : cfg.checkout ? "checkout" : "session";
    const send = (action, body = {}) =>
        fetch(cfg.ajax, {
            method: "POST",
            credentials: "same-origin",
            body: new URLSearchParams({ action, ...body }),
        });
    const track = (nonce) =>
        send("tosee_sales_event", { event, product: String(cfg.product || 0), nonce });
    async function run() {
        const response = cfg.nonce ? await track(cfg.nonce) : null;
        if (response && response.status !== 403) return;
        // Cached product pages can outlive a WordPress nonce.
        const refresh = await send("tosee_sales_nonce");
        if (!refresh.ok) return;
        const data = await refresh.json();
        if (data.success && data.data?.nonce) await track(data.data.nonce);
    }
    run().catch(() => {});
})();
