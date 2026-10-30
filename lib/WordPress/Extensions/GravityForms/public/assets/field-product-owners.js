/**
 * The product owners field in a Gravity Forms product field's settings.
 *
 * The form editor shows one owners field and fills it in for whichever
 * product field is chosen, from the owners listed as the page loaded and the
 * choices made since. Choosing owners writes them, with the field's nonce,
 * into the product field's settings, which Siren saves with the form. A
 * product field nobody touched sends nothing. A field whose owners could not
 * be read shows a notice instead, and sends nothing either.
 */
(function ($) {
    'use strict';

    $(function () {
        if (typeof fieldSettings === 'undefined') {
            return;
        }

        var $setting = $('.siren_product_owners_setting');
        var $select = $('#siren-product-owners');

        if (!$setting.length || !$select.length) {
            return;
        }

        fieldSettings.product += ', .siren_product_owners_setting';

        var listed = {};
        try {
            listed = JSON.parse($setting.attr('data-siren-product-owners') || '{}') || {};
        } catch (e) {
            listed = {};
        }

        var nonce = $setting.find('[name="siren_product_owners_nonce"]').val() || '';
        var $field = $setting.find('.siren-product-owners__field, .siren-product-owners__help');
        var $unreadable = $setting.find('.siren-product-owners__unreadable');
        var owners = {};
        var current = null;
        var filling = false;

        // Choices from before this page loaded are never sent again, nor
        // is the one owner older forms kept beside the link.
        if (window.form && Array.isArray(window.form.fields)) {
            window.form.fields.forEach(function (field) {
                delete field.sirenProductOwners;
                delete field.sirenProductOwnersNonce;
                delete field.sirenCollaborator;
            });
        }

        function ownersOf(fieldId) {
            if (Object.prototype.hasOwnProperty.call(owners, fieldId)) {
                return owners[fieldId];
            }

            // A field added since the page loaded has no owners yet.
            return Object.prototype.hasOwnProperty.call(listed, fieldId) ? listed[fieldId] : [];
        }

        function fill(list) {
            filling = true;
            $select.empty();
            (list || []).forEach(function (owner) {
                $select.append(new Option(owner.label, String(owner.id), true, true));
            });
            $select.trigger('change');
            filling = false;
        }

        $(document).on('gform_load_field_settings', function (event, field) {
            if (!field || field.type !== 'product') {
                current = null;
                return;
            }

            current = String(field.id);
            var list = ownersOf(current);

            if (list === null) {
                $field.hide();
                $unreadable.show();
                fill([]);
                return;
            }

            $unreadable.hide();
            $field.show();
            fill(list);
        });

        $select.on('change', function () {
            if (filling || current === null || ownersOf(current) === null) {
                return;
            }

            var chosen = $select.find('option:selected').map(function () {
                return {id: parseInt(this.value, 10), label: $(this).text()};
            }).get();

            owners[current] = chosen;
            SetFieldProperty('sirenProductOwners', chosen.map(function (owner) {
                return owner.id;
            }).join(','));
            SetFieldProperty('sirenProductOwnersNonce', nonce);
        });
    });
})(jQuery);
