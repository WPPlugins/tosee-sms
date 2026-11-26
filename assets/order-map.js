(() => {
    "use strict";
    const maps = new WeakMap();
    function open(box) {
        if (!box.open) return;
        const existing = maps.get(box);
        if (existing) {
            requestAnimationFrame(() => existing.invalidateSize());
            return;
        }
        const status = box.querySelector("[role=status]");
        try {
            const geo = JSON.parse(box.dataset.location),
                lat = Number(geo.latitude),
                lng = Number(geo.longitude);
            if (
                !Number.isFinite(lat) ||
                !Number.isFinite(lng) ||
                Math.abs(lat) > 90 ||
                Math.abs(lng) > 180
            )
                throw Error("coordinates");
            if (!window.L) throw Error("leaflet");
            const map = L.map(box.querySelector(".tosee-order-map-canvas"), {
                scrollWheelZoom: false,
            }).setView([lat, lng], 17);
            maps.set(box, map);
            L.circleMarker([lat, lng], {
                radius: 9,
                color: "#fff",
                weight: 3,
                fillColor: "#c9360b",
                fillOpacity: 1,
            })
                .addTo(map)
                .bindTooltip("محل تحویل سفارش", { permanent: true, direction: "top" });
            let failures = 0;
            const layer = L.tileLayer(box.dataset.tiles, {
                maxZoom: 19,
                attribution:
                    '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap contributors</a>',
            });
            layer.on("tileerror", () => {
                failures++;
                status.textContent =
                    "تصاویر نقشه بارگذاری نشد؛ اتصال اینترنت را بررسی کنید. مختصات سفارش در پایین موجود است.";
            });
            layer.on("load", () => {
                if (!failures) status.textContent = "";
            });
            layer.addTo(map);
            requestAnimationFrame(() => map.invalidateSize());
        } catch (_) {
            status.textContent = "نمایش نقشه ممکن نشد. مختصات ذخیره‌شده سفارش در پایین موجود است.";
        }
    }
    document.querySelectorAll(".tosee-order-map").forEach((box) => {
        box.addEventListener("toggle", () => open(box));
        if (box.open) open(box);
    });
})();
