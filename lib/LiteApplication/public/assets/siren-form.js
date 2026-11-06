/**
 * Siren Collaborator Registration Form Handler
 *
 * Intercepts form submissions from the collaborator-registration-form block
 * and submits them via the REST API.
 *
 * @see \Siren\Collaborators\Rest\Service\SubmitCollaboratorRequest
 * @see \Siren\WordPress\Integration\Listeners\EnqueueSubmitFormScripts
 */
(function () {
  'use strict';

  var forms = document.querySelectorAll('[data-siren-form]');

  forms.forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();

      var submitButton = form.querySelector('button[type="submit"], button:not([type])');
      var originalText = submitButton ? submitButton.textContent : '';

      // Disable form during submission
      if (submitButton) {
        submitButton.disabled = true;
        submitButton.textContent = 'Submitting...';
      }

      // Clear previous messages
      var existingMessage = form.querySelector('.siren-form-message');
      if (existingMessage) {
        existingMessage.remove();
      }

      var formData = {
        fullName: form.querySelector('[name="fullName"]')?.value || '',
        nickname: form.querySelector('[name="nickname"]')?.value || '',
        email: form.querySelector('[name="email"]')?.value || '',
        jwt: form.querySelector('[name="jwt"]')?.value || '',
      };

      var endpoint = (window.sirenFormHandler?.root || '/wp-json/') + 'siren/v1/collaborators/submit-request';

      fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify(formData),
      })
        .then(function (response) {
          return response.json().then(function (data) {
            return { ok: response.ok, status: response.status, data: data };
          });
        })
        .then(function (result) {
          var messageEl = document.createElement('div');
          messageEl.className = 'siren-form-message';

          if (result.ok) {
            var successMessage = form.getAttribute('data-siren-response-message') || 'Your request has been submitted successfully.';
            messageEl.style.cssText = 'padding: 12px; margin-top: 10px; background: #d6efc7; color: #1e4620; border: 1px solid #a4d494; border-radius: 4px;';
            messageEl.textContent = successMessage;
            form.reset();
          } else {
            var errorMessage = 'Something went wrong. Please try again.';
            if (result.data?.error?.context?.failedValidations) {
              var validations = result.data.error.context.failedValidations;
              var emailInvalid = validations.some(function (validation) {
                return validation.field === 'email';
              });

              errorMessage = emailInvalid
                ? 'Please enter a valid email address.'
                : 'Please check your details and try again.';
            }
            messageEl.style.cssText = 'padding: 12px; margin-top: 10px; background: #facfd2; color: #8a0f0f; border: 1px solid #d63638; border-radius: 4px;';
            messageEl.textContent = errorMessage;
          }

          form.appendChild(messageEl);
        })
        .catch(function () {
          var messageEl = document.createElement('div');
          messageEl.className = 'siren-form-message';
          messageEl.style.cssText = 'padding: 12px; margin-top: 10px; background: #facfd2; color: #8a0f0f; border: 1px solid #d63638; border-radius: 4px;';
          messageEl.textContent = 'A network error occurred. Please check your connection and try again.';
          form.appendChild(messageEl);
        })
        .finally(function () {
          if (submitButton) {
            submitButton.disabled = false;
            submitButton.textContent = originalText;
          }
        });
    });
  });
})();
