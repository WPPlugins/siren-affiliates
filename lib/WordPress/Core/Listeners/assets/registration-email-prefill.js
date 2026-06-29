/**
 * Prefills the Registration form's user_email field with the email embedded
 * in the collaborator invitation JWT, and locks the field so the invited user
 * cannot change it before submitting. The email is passed in via
 * wp_localize_script() as `sirenRegistrationEmailPrefill.email`.
 */
(function () {
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof window.sirenRegistrationEmailPrefill === 'undefined') {
            return;
        }

        var email = window.sirenRegistrationEmailPrefill.email;

        if (!email) {
            return;
        }

        var field = document.getElementById('user_email');

        if (!field) {
            return;
        }

        field.value = email;
        field.readOnly = true;
        field.setAttribute('autocomplete', 'email');
    });
})();
