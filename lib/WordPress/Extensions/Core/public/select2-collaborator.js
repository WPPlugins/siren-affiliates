jQuery(document).ready(function($) {
    const restUrl = sirenAffiliatesSelect2Collaborator.rest_url
    const restNonce = sirenAffiliatesSelect2Collaborator.rest_nonce
    const pageSize = 20
    $('[data-siren-collaborator-select2]').each(function() {
        const $select = $(this)
        const options = {
            placeholder: $select.data('placeholder') || 'Search for collaborators...',
            minimumInputLength: 0,
            ajax: {
                url: restUrl,
                dataType: 'json',
                delay: 250,
                beforeSend: function(xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', restNonce);
                },
                data: function (params) {
                    var query = {
                        fields: 'id,fullName',
                        status: 'active',
                        number: pageSize,
                        offset: ((params.page || 1) - 1) * pageSize
                    };
                    if (params.term) {
                        query.s = params.term;
                    }
                    return query;
                },
                processResults: function (data) {
                    // Siren list endpoints return {items, total, page, perPage, totalPages}
                    // via ListResponseWrapperInterceptor; older deployments may return a bare array.
                    var items = Array.isArray(data) ? data : (data && data.items) || [];
                    return {
                        results: items.map(function (item) {
                            return {id: item.id, text: `${item.fullName} (${item.id})`};
                        }),
                        pagination: {
                            // A full page means there may be another; a short page is the end.
                            more: items.length >= pageSize
                        }
                    };
                },
                cache: true
            }
        }

        // A picker that offers only some of the organization's collaborators
        // says why when a search finds no one.
        const emptyNote = $select.data('siren-empty-note')
        if (emptyNote) {
            options.language = {
                noResults: function() {
                    return String(emptyNote)
                }
            }
        }

        // A field that takes several collaborators, such as a product's
        // owners, says how many it takes at most.
        const max = parseInt($select.data('siren-max-selections'), 10)
        if (max > 0) {
            options.maximumSelectionLength = max
        }

        $select.select2(options)

        // The chosen ids go in a hidden field as text split by commas, so an
        // empty choice is sent too, and a form that sends each field once
        // still sends every id.
        const fieldId = $select.data('siren-owners-field')
        if (fieldId) {
            const field = document.getElementById(fieldId)
            $select.on('change', function() {
                if (field) {
                    field.value = ($select.val() || []).join(',')
                }
            })
        }
    });
});
