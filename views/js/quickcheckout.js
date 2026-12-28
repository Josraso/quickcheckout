/**
 * QuickCheckout: envío del pedido. La dirección se elige con enlaces normales, que recargan la
 * página con el envío y el total de esa dirección.
 */
(function ($) {
    'use strict';

    function showError(message) {
        var $box = $('#qc-ajax-error');
        $('#qc-ajax-error-msg').text(message);
        $box.show();
        $('html, body').animate({ scrollTop: $box.offset().top - 80 }, 300);
    }

    function submitOrder($btn) {
        function release() {
            $btn.removeClass('qc-btn--loading').prop('disabled', false);
        }

        $('#qc-ajax-error').hide();
        $btn.addClass('qc-btn--loading').prop('disabled', true);

        $.ajax({
            url: $btn.data('process-url'),
            method: 'POST',
            dataType: 'json',
            data: {
                ajax: 1,
                // attr y no data: jQuery convertiría en número lo que lo parezca
                token: $btn.attr('data-token'),
                id_address_delivery: $btn.attr('data-address'),
                total: $btn.attr('data-total')
            }
        }).done(function (response) {
            if (response && response.success) {
                window.location.href = response.redirectUrl;
                return;
            }
            showError(response && response.error ? response.error : $btn.attr('data-connection-error'));
            if (response && response.reload) {
                // Tiempo para leer el motivo antes de recargar
                window.setTimeout(function () { window.location.reload(); }, 3500);
                return;
            }
            release();
        }).fail(function () {
            showError($btn.attr('data-connection-error'));
            release();
        });
    }

    $(function () {
        $(document).on('click', '#qc-confirm-btn', function (e) {
            e.preventDefault();
            if (!$(this).prop('disabled')) {
                submitOrder($(this));
            }
        });
    });
})(jQuery);
