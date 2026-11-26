(() => {
    "use strict";
    const cfg = window.ToseeAddresses || {};
    let leafletPromise;
    function loadLeaflet() {
        if (leafletPromise) return leafletPromise;
        if (!cfg.leaflet) return Promise.reject(Error("leaflet"));
        leafletPromise = new Promise((resolve, reject) => {
            const script = document.createElement("script");
            script.src = cfg.leaflet;
            script.onload = () => {
                if (window.L?.noConflict) resolve(window.L.noConflict());
                else reject(Error("leaflet"));
            };
            script.onerror = () => reject(Error("leaflet"));
            document.head.append(script);
        }).catch((error) => {
            leafletPromise = undefined;
            throw error;
        });
        return leafletPromise;
    }
    function mount(box) {
        const editor = box.querySelector("[data-editor]"),
            form = editor?.querySelector("form[data-address-details]");
        const mapPanel = editor?.querySelector("[data-address-map]"),
            title = editor?.querySelector("[data-address-title]"),
            status = editor?.querySelector("[data-map-status]"),
            add = box.querySelector("[data-address-add]");
        if (!form || !mapPanel || !title || !status || !add) return;
        const close = editor.querySelector("[data-address-close]"),
            summary = editor.querySelector("[data-location-summary]");
        const field = (k) => form.elements.namedItem("tsa_" + k);
        const put = (k, v) => {
            const input = field(k);
            if (input) input.value = v;
        };
        const norm = (s) =>
            String(s || "")
                .replace(/^.*\(([^)]*[\u0600-\u06ff][^)]*)\).*$/, "$1")
                .replace(/ي/g, "ی")
                .replace(/ك/g, "ک")
                .replace(/[\s‌ـ]/g, "")
                .replace(/^استان/, "");
        let dialog,
            opener,
            map,
            tiles,
            cityPromise,
            locateGeneration = 0,
            cityVersion = 0;
        let initialTitle = title.textContent;
        function countries() {
            const country = field("country")?.value || form.dataset.defaultCountry,
                old = field("state"),
                states = cfg.allStates?.[country];
            if (!old) {
                cityOptions();
                return;
            }
            const select = !!(states && Object.keys(states).length);
            const next = document.createElement(select ? "select" : "input");
            if (select) {
                next.add(new Option("انتخاب استان", ""));
                for (const [id, name] of Object.entries(states)) next.add(new Option(name, id));
            } else next.type = "text";
            next.name = old.name;
            next.id = old.id;
            next.className = old.className;
            next.required = select;
            next.value = old.value;
            if (select && next.selectedIndex < 0) next.selectedIndex = 0;
            old.replaceWith(next);
            cityOptions();
        }
        async function cities() {
            if (!cityPromise)
                cityPromise = fetch(cfg.cities, { credentials: "same-origin" })
                    .then((r) => {
                        if (!r.ok) throw Error();
                        return r.json();
                    })
                    .catch((error) => {
                        cityPromise = undefined;
                        throw error;
                    });
            return cityPromise;
        }
        function cityOptions() {
            const city = field("city"),
                state = field("state"),
                version = ++cityVersion;
            if (!city) return;
            const id = form.id + "-cities";
            let list = document.getElementById(id);
            if (!list) {
                list = document.createElement("datalist");
                list.id = id;
                form.append(list);
                city.setAttribute("list", id);
            }
            list.replaceChildren();
            if ((field("country")?.value || form.dataset.defaultCountry) !== "IR" || !state) return;
            const name =
                state.tagName === "SELECT" ? state.selectedOptions[0]?.textContent : state.value;
            if (!name || !state.value) return;
            cities()
                .then((rows) => {
                    if (version !== cityVersion) return;
                    const p = rows.find((p) => norm(p.province) === norm(name));
                    if (p) for (const c of p.cities) list.append(new Option(c.name, c.name));
                })
                .catch(() => {});
        }
        field("country")?.addEventListener("change", countries);
        form.addEventListener("change", (e) => {
            if (e.target === field("state")) cityOptions();
        });
        cityOptions();
        function step(which) {
            mapPanel.hidden = which !== "map";
            form.hidden = which === "map";
            title.textContent = which === "map" ? "انتخاب موقعیت مکانی" : initialTitle;
            if (which === "map") initMap();
        }
        function show(which) {
            if (dialog) {
                if (!dialog.open) dialog.showModal();
            } else editor.hidden = false;
            step(which);
        }
        // The checkout dialog moves to body; retain the CSS scope on the dialog itself.
        if (typeof HTMLDialogElement !== "undefined" && HTMLDialogElement.prototype.showModal) {
            dialog = document.createElement("dialog");
            dialog.className = "tsa-address-dialog tsa-addresses";
            dialog.dir = "rtl";
            dialog.setAttribute("aria-label", "ثبت و ویرایش آدرس");
            box.append(dialog);
            dialog.append(editor);
            if (close) {
                close.hidden = false;
                close.addEventListener("click", () => dialog.close());
            }
            dialog.addEventListener("close", () => {
                locateGeneration++;
                opener?.focus();
            });
            dialog.addEventListener("click", (e) => {
                if (e.target === dialog) {
                    const r = dialog.getBoundingClientRect();
                    if (
                        e.clientX < r.left ||
                        e.clientX > r.right ||
                        e.clientY < r.top ||
                        e.clientY > r.bottom
                    )
                        dialog.close();
                }
            });
        }
        add.addEventListener("click", (e) => {
            e.preventDefault();
            opener = e.currentTarget;
            initialTitle = "افزودن آدرس جدید";
            form.reset();
            const record = form.elements.namedItem("record_id");
            if (record) record.value = "";
            if (form.dataset.defaultCountry) put("country", form.dataset.defaultCountry);
            for (const k of [
                "latitude",
                "longitude",
                "label",
                "city",
                "address_1",
                "address_2",
                "building",
                "unit",
                "postcode",
                "first_name",
                "last_name",
                "phone",
            ])
                put(k, "");
            if (summary) summary.textContent = "موقعیت مکانی انتخاب نشده؛ ثبت دستی امکان‌پذیر است.";
            countries();
            put("state", form.dataset.defaultState || "");
            put("city", form.dataset.defaultCity || "");
            cityOptions();
            show(cfg.map ? "map" : "details");
        });
        editor.querySelector("[data-map-manual]")?.addEventListener("click", () => {
            put("latitude", "");
            put("longitude", "");
            if (summary) summary.textContent = "ثبت دستی؛ موقعیت نقشه ذخیره نمی‌شود.";
            step("details");
        });
        editor.querySelector("[data-map-confirm]")?.addEventListener("click", () => {
            if (map) {
                const p = map.getCenter();
                put("latitude", p.lat.toFixed(6));
                put("longitude", p.lng.toFixed(6));
                if (summary)
                    summary.textContent =
                        "موقعیت مکانی انتخاب شد؛ نشانی پستی را تکمیل و بررسی کنید.";
            }
            step("details");
        });
        const reopen = editor.querySelector("[data-map-reopen]");
        if (reopen) {
            reopen.hidden = !cfg.map;
            reopen.addEventListener("click", () => step("map"));
        }
        async function initMap() {
            status.textContent = "در حال آماده‌سازی نقشه…";
            try {
                const L = await loadLeaflet();
                if (mapPanel.hidden || (dialog && !dialog.open)) return;
                if (!map) {
                    map = L.map(editor.querySelector("[data-map]"), {
                        zoomControl: true,
                        scrollWheelZoom: true,
                    }).setView([35.6892, 51.389], 13);
                    if (cfg.tiles) {
                        tiles = L.tileLayer(cfg.tiles, {
                            maxZoom: 19,
                            attribution:
                                '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
                            referrerPolicy: "strict-origin-when-cross-origin",
                            updateWhenIdle: true,
                            keepBuffer: 0,
                        });
                        tiles.on("tileerror", () => {
                            status.textContent =
                                "تصاویر نقشه دریافت نشد؛ می‌توانید نشانی را دستی ثبت کنید.";
                        });
                        tiles.on("tileload", () => {
                            status.textContent = "نشانه وسط نقشه، موقعیت انتخابی شماست.";
                        });
                        tiles.addTo(map);
                    } else
                        status.textContent =
                            "آدرس سرویس تصویر نقشه تنظیم نشده است؛ ثبت دستی در دسترس است.";
                } else if (tiles) status.textContent = "نشانه وسط نقشه، موقعیت انتخابی شماست.";
                const lat = field("latitude")?.value,
                    lng = field("longitude")?.value;
                if (lat && lng && Number.isFinite(+lat) && Number.isFinite(+lng))
                    map.setView([+lat, +lng], 16);
                requestAnimationFrame(() => map.invalidateSize());
            } catch {
                status.textContent = "نقشه بارگذاری نشد؛ ثبت دستی آدرس در دسترس است.";
            }
        }
        editor.querySelector("[data-address-locate]")?.addEventListener("click", () => {
            if (!navigator.geolocation) {
                status.textContent = "مرورگر امکان دریافت موقعیت را ندارد.";
                return;
            }
            const generation = ++locateGeneration;
            status.textContent = "در انتظار دریافت موقعیت…";
            navigator.geolocation.getCurrentPosition(
                (p) => {
                    if (generation !== locateGeneration) return;
                    map?.setView([p.coords.latitude, p.coords.longitude], 17);
                    status.textContent =
                        "موقعیت تقریبی دستگاه نمایش داده شد؛ نقطه تحویل را بررسی کنید.";
                },
                () => {
                    if (generation === locateGeneration)
                        status.textContent = "موقعیت دستگاه دریافت نشد؛ نقشه را دستی جابه‌جا کنید.";
                },
                { timeout: 10000, maximumAge: 60000, enableHighAccuracy: true },
            );
        });
        const search = editor.querySelector("[data-address-city-search]"),
            results = editor.querySelector("[data-city-results]");
        let searchVersion = 0;
        if (search && results)
            search.addEventListener("input", async () => {
                const version = ++searchVersion,
                    q = norm(search.value);
                results.replaceChildren();
                if (q.length < 2) return;
                try {
                    const rows = await cities();
                    if (version !== searchVersion) return;
                    const found = [];
                    for (const p of rows)
                        for (const c of p.cities)
                            if (norm(c.name).includes(q) || norm(p.province).includes(q)) {
                                found.push({ p, c });
                            }
                    const rank = (x) =>
                        norm(x.c.name) === q
                            ? 0
                            : norm(x.c.name).startsWith(q)
                              ? 1
                              : norm(x.c.name).includes(q)
                                ? 2
                                : 3;
                    found.sort((a, b) => rank(a) - rank(b));
                    for (const { p, c } of found.slice(0, 15)) {
                        const b = document.createElement("button");
                        b.type = "button";
                        b.textContent = c.name + "، " + p.province;
                        b.addEventListener("click", () => {
                            map?.setView([+c.latitude, +c.longitude], 13);
                            if (field("country")?.querySelector('option[value="IR"]')) {
                                field("country").value = "IR";
                                countries();
                                const state = field("state"),
                                    match = Object.entries(cfg.states || {}).find(
                                        ([, v]) => norm(v) === norm(p.province),
                                    );
                                if (match && state) state.value = match[0];
                                put("city", c.name);
                                cityOptions();
                            }
                            results.replaceChildren();
                            search.value = c.name;
                        });
                        results.append(b);
                    }
                    if (!found.length)
                        results.textContent =
                            "شهری در فهرست محلی پیدا نشد؛ روی نقشه جابه‌جا شوید یا آدرس را دستی بنویسید.";
                } catch {
                    results.textContent =
                        "فهرست شهرها دریافت نشد؛ انتخاب دستی روی نقشه در دسترس است.";
                }
            });
        box.querySelectorAll('button[value="delete_address"]').forEach((b) =>
            b.addEventListener("click", (e) => {
                if (!window.confirm("این آدرس حذف شود؟")) e.preventDefault();
            }),
        );

        if (box.dataset.checkoutEditor === "1") {
            if (dialog) document.body.append(dialog); // Modal stays outside the native checkout form and hidden footer container.
            document.addEventListener("tosee:address-open", (e) => {
                const a = e.detail?.address;
                add.click();
                if (a) {
                    initialTitle = "ویرایش آدرس";
                    for (const k of Object.keys(a)) if (field(k)) field(k).value = a[k];
                    countries();
                    if (field("state")) field("state").value = a.state || "";
                    const record = form.elements.namedItem("record_id");
                    if (record) record.value = e.detail.id || "";
                    step("details");
                }
                if (!dialog) {
                    const container = box.closest(".tsc-checkout-editor");
                    if (container) container.hidden = false;
                    editor.scrollIntoView({ block: "start" });
                    if (!mapPanel.hidden && map) map.invalidateSize();
                }
            });
            form.addEventListener("submit", async (e) => {
                e.preventDefault();
                if (form.dataset.busy) return;
                const note = form.querySelector("[data-address-save-status]"),
                    button = form.querySelector('button[type="submit"]');
                form.dataset.busy = "1";
                button.disabled = true;
                note.textContent = "در حال ثبت آدرس…";
                const finish = window.ToseeLoading?.begin(form);
                try {
                    const body = new FormData(form);
                    body.set("action", "tosee_commerce_address");
                    const r = await fetch(window.ToseeCommerce.ajax, {
                            method: "POST",
                            credentials: "same-origin",
                            body,
                        }),
                        json = await r.json();
                    if (!r.ok || !json.success)
                        throw Error(json.data?.message || "آدرس ذخیره نشد.");
                    document.dispatchEvent(
                        new CustomEvent("tosee:address-saved", { detail: json.data }),
                    );
                    note.textContent = "آدرس اعمال شد.";
                    if (dialog) dialog.close();
                    else box.closest(".tsc-checkout-editor").hidden = true;
                } catch (error) {
                    note.textContent = error.message;
                } finally {
                    finish?.();
                    delete form.dataset.busy;
                    button.disabled = false;
                }
            });
        }

        if (editor.dataset.open === "1") show("details");
    }
    document.querySelectorAll(".tsa-address-book.tsa-addresses").forEach(mount);
})();
