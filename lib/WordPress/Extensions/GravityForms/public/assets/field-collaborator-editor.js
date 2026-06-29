/**
 * Collaborator assignment UI for the Gravity Forms field editor.
 *
 * Extends fieldSettings.product so the "Assign To Collaborator" selector appears
 * on product fields, hydrates the value when a product field is selected, and
 * upgrades the native select to Select2 when available.
 */
(function ($) {
    'use strict';

    $(function () {
        if (typeof fieldSettings === 'undefined') {
            return;
        }

        fieldSettings.product += ', .siren_collaborator_setting';

        $(document).on('gform_load_field_settings', function (event, field) {
            if (field && field.type === 'product') {
                var collaborator = field.sirenCollaborator || '';
                $('#field_siren_collaborator').val(collaborator).trigger('change');
            }
        });

        if ($.fn.select2) {
            $('#field_siren_collaborator').select2({
                width: '100%',
                placeholder: 'Select Collaborator...',
                allowClear: true
            });
        }
    });
})(jQuery);
