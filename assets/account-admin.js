(() => {
    "use strict";
    const root = document.querySelector(".tsa-settings");
    if (!root) return;
    root.addEventListener("click", async (e) => {
        if (e.target.closest("[data-tsa-copy]")) {
            const status = root.querySelector("[data-tsa-status]");
            try {
                await navigator.clipboard.writeText("[tosee_account]");
                status.textContent = "شورتکد کپی شد";
            } catch {
                status.textContent = "کپی خودکار ممکن نیست؛ متن شورتکد را انتخاب و کپی کنید.";
            }
        }
        if (e.target.closest("[data-tsa-add]")) {
            const row = root.querySelector(".tsa-tab.hide-if-js");
            if (row) {
                row.classList.remove("hide-if-js");
                row.open = true;
                row.querySelector("input[type=checkbox]").checked = true;
                row.querySelector("input[type=text]").focus();
            }
            root.querySelector("[data-tsa-limit]").textContent = root.querySelector(
                ".tsa-tab.hide-if-js",
            )
                ? ""
                : "هر ۸ جایگاه استفاده شده‌اند.";
        }
        if (e.target.closest("[data-tsa-remove]")) {
            const row = e.target.closest(".tsa-tab");
            row.querySelector("input[type=checkbox]").checked = false;
            row.classList.add("hide-if-js");
            row.open = false;
            root.querySelector("[data-tsa-add]").focus();
            root.querySelector("[data-tsa-limit]").textContent = "حذف پس از ذخیره اعمال می‌شود.";
        }
    });
    root.addEventListener("input", (e) => {
        if (e.target.matches(".tsa-tab input[type=text]"))
            e.target.closest(".tsa-tab").querySelector("summary").textContent =
                e.target.value || "آیتم جدید";
    });
})();
