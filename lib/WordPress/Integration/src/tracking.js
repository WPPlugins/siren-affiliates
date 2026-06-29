document.addEventListener('DOMContentLoaded', function() {
    function setCookie(name, value, options = {}) {
        let expires = "";
        if (options.expires) {
            let date = new Date(options.expires * 1000); // Convert from seconds to milliseconds
            expires = "; expires=" + date.toUTCString();
        }

        const path = options.path ? "; path=" + options.path : "; path=/";
        const sameSite = options.sameSite ? "; SameSite=" + options.sameSite : "; SameSite=Strict";

        document.cookie = name + "=" + (value || "") + expires + path + sameSite;
    }

    // Iterate over all cookies in the localized data and set them
    if (typeof sirenAffiliatesCookieData === 'object' && sirenAffiliatesCookieData !== null) {
        Object.keys(sirenAffiliatesCookieData).forEach(function(name) {
            const cookie = sirenAffiliatesCookieData[name];
            setCookie(name, cookie.value, cookie.options);
        });
    }
});
