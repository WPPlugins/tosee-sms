(function () {
    "use strict";
    if (!window.ToseeJourney) return;
    var lastPhone = "",
        timer = 0;
    function send(stage, phone) {
        var body = new FormData();
        body.append("action", "tosee_journey_event");
        body.append("nonce", ToseeJourney.nonce);
        body.append("stage", stage);
        if (typeof phone !== "undefined") body.append("phone", phone);
        return fetch(ToseeJourney.url, {
            method: "POST",
            credentials: "same-origin",
            body: body,
            keepalive: stage === "submit",
        }).catch(function () {});
    }
    function phoneField() {
        return document.querySelector(
            '#billing_phone,input[name="billing_phone"],input[name="billing-phone"]',
        );
    }
    function watchPhone() {
        var field = phoneField();
        if (!field) return;
        var value = (field.value || "").trim();
        if (value === lastPhone) return;
        lastPhone = value;
        if (timer) window.clearTimeout(timer);
        timer = window.setTimeout(function () {
            send("phone", value);
        }, 450);
    }
    if (ToseeJourney.checkout) {
        send("checkout");
        document.addEventListener(
            "input",
            function (e) {
                if (
                    e.target &&
                    (/billing_phone|billing-phone/.test(e.target.name || "") ||
                        e.target.id === "billing_phone")
                )
                    watchPhone();
            },
            true,
        );
        document.addEventListener(
            "change",
            function (e) {
                if (e.target && e.target.matches('input[name="payment_method"]')) send("payment");
                if (
                    e.target &&
                    e.target.closest &&
                    e.target.closest(".wc-block-components-radio-control")
                )
                    send("payment");
                if (
                    e.target &&
                    (/billing_phone|billing-phone/.test(e.target.name || "") ||
                        e.target.id === "billing_phone")
                )
                    watchPhone();
            },
            true,
        );
        document.addEventListener(
            "submit",
            function (e) {
                if (e.target && e.target.matches("form.checkout,form.wc-block-checkout__form"))
                    send("submit", (phoneField() || {}).value || "");
            },
            true,
        );
        if (window.jQuery) window.jQuery(document.body).on("updated_checkout", watchPhone);
        if (document.readyState === "loading")
            document.addEventListener("DOMContentLoaded", watchPhone, { once: true });
        else watchPhone();
    } else if (document.body.classList.contains("single-product")) send("product");
})();
