(() => {
    "use strict";
    const ascii = (text) =>
        String(text ?? "").replace(/[۰-۹٠-٩]/g, (ch) => {
            const code = ch.charCodeAt(0);
            return String(code >= 0x06f0 ? code - 0x06f0 : code - 0x0660);
        });
    window.ToseeIranPhone = (value) => {
        let phone = ascii(value).replace(
            /[\s\u00a0\u202f\u061c\u200b-\u200f\u202a-\u202e\u2066-\u2069\ufeff().\-]/g,
            "",
        );
        if (/^(?:\+98|0098|98)0?9[0-9]{9}$/.test(phone))
            phone = phone.replace(/^(?:\+98|0098|98)/, "");
        return /^0?9[0-9]{9}$/.test(phone) ? "0" + phone.slice(-10) : "";
    };
})();
