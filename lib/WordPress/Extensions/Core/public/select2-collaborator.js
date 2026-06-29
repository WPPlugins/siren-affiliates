jQuery(document).ready(function($) {
    const restUrl = sirenAffiliatesSelect2Collaborator.rest_url
    const restNonce = sirenAffiliatesSelect2Collaborator.rest_nonce
    const pageSize = 20
    $('[data-siren-collaborator-select2]').select2({
        placeholder: 'Search for collaborators...',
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
    });
});
