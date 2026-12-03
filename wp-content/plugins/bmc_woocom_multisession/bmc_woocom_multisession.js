/**
 * @package BurningMoth \ WooCommerce \ Multisession
 * @since 1.3
 */
"use strict";

/**
 * Send formatted AJAX command / receive results.
 *
 * @param object $data
 * @param function $callback
 * @return void
 */
BMCWcMs.ajax = function (data, callback) {

    jQuery.post(
        this.ajaxurl,
        jQuery.extend(data, {
            'action': 'bmc_woocom_multisession',
            'nonce': this.nonce
        }),
        function (data, status, http) {
            if (data && data.success) callback(data);

            // Matrix: unsuccessful response ? say so ...
            else BMCWcMs.fail(data && data.message);
        },
        'json'
    ).fail(function (http, status) {

        // Matrix: request failed or response isn't JSON ? say so, unless aborted or leaving the page ...
        if (status == 'abort' || (BMCWcMs.leaving && !http.status)) return;
        BMCWcMs.fail();

    });

}


/**
 * Matrix: show a failed command and clear the busy state.
 *
 * @param string message (optional)
 */
BMCWcMs.fail = function (message) {
    this.idle();
    this.notice(message || this.localize.error);
}


/**
 * Matrix: non-blocking message, hides itself or on click.
 *
 * @param string message
 */
BMCWcMs.notice = function (message) {
    var n = jQuery('#bmc-woocom-multisession-notice');

    // no message ? never show an empty notice ...
    message = message || this.localize.error || 'The request could not be completed. Please reload the page and try again.';

    if (!n.length) {
        n = jQuery('<div id="bmc-woocom-multisession-notice" role="alert"></div>')
            .on('click', function () {
                jQuery(this).stop(true, true).fadeOut(200);
            })
            .appendTo('body');
    }

    n.stop(true, true).text(message).fadeIn(200);

    clearTimeout(this.notice_timer);
    this.notice_timer = setTimeout(function () {
        n.fadeOut(400);
    }, 8000);
}


/**
 * Matrix: mark a link busy while its cart is being selected / select clicks are ignored until the page changes.
 *
 * @param object element
 */
BMCWcMs.busy = function (element) {
    this.selecting = true;
    jQuery(element).addClass('bmc-woocom-multisession-busy').attr('aria-busy', 'true');

    // safety net: navigation cancelled ( stop / Esc ) ? clear the busy state after a while ...
    clearTimeout(this.busy_timer);
    this.busy_timer = setTimeout(function () {
        BMCWcMs.leaving = false;
        BMCWcMs.idle();
    }, 20000);
}


/**
 * Matrix: clear the busy state.
 */
BMCWcMs.idle = function () {
    clearTimeout(this.busy_timer);
    this.selecting = false;
    jQuery('.bmc-woocom-multisession-busy').removeClass('bmc-woocom-multisession-busy').removeAttr('aria-busy');
}


/**
 * Matrix: remove the select parameters from a query string (without the leading ?).
 *
 * @param string query
 * @return string
 */
BMCWcMs.remove_select_params = function (query) {
    return jQuery.grep(query.split('&'), function (pair) {
        var name = pair.split('=')[0];
        return pair !== '' && name != 'bmc_select' && name != 'bmc_select_nonce';
    }).join('&');
}


/**
 * Matrix: current page url (query and hash kept) that selects a cart when loaded.
 * @see action_select_cart_request()
 *
 * @param string id
 * @return string
 */
BMCWcMs.select_url = function (id) {
    var url = location.href.toString().split('#')[0],
        i = url.indexOf('?'),
        query = '';

    if (i != -1) {
        query = this.remove_select_params(url.substring(i + 1));
        url = url.substring(0, i);
    }

    return url + '?' + (query ? query + '&' : '')
        + 'bmc_select=' + encodeURIComponent(id)
        + '&bmc_select_nonce=' + encodeURIComponent(this.select_nonce)
        + location.hash;
}


/**
 * Matrix: page loaded with the select parameters ? remove them from the address bar so refresh / bookmark doesn't carry them.
 */
if (
    window.history
    && history.replaceState
    && /[?&]bmc_select(_nonce)?=/.test(location.search)
) {
    (function () {
        var selected = null,
            query;

        // cart id the page was asked to select, read before the parameters are removed ( last one wins, as in PHP ) ...
        jQuery.each(location.search.substring(1).split('&'), function (i, pair) {
            if (pair.split('=')[0] == 'bmc_select') selected = pair.substring('bmc_select='.length);
        });

        query = BMCWcMs.remove_select_params(location.search.substring(1));
        history.replaceState(history.state, '', location.pathname + (query ? '?' + query : '') + location.hash);

        // select rejected ( expired nonce, cart deleted ) ? the page shows the old cart, say so ...
        if (
            selected !== null
            && typeof BMCWcMs.customer_id != 'undefined'
            && selected !== String(BMCWcMs.customer_id)
        ) {
            jQuery(function () {
                BMCWcMs.notice(BMCWcMs.localize.select_error || 'The order could not be selected. Please try again.');
            });
        }
    })();
}


/**
 * Matrix: leaving the page ? pending requests fail silently / back to the page from the bfcache ? clear the busy state.
 */
jQuery(window).on('beforeunload pagehide', function () {
    BMCWcMs.leaving = true;
}).on('pageshow', function (event) {
    if (!event.originalEvent || !event.originalEvent.persisted) return;
    BMCWcMs.leaving = false;
    BMCWcMs.idle();
});


/**
 * Reload the current document.
 * Resolves an issue whereby location.replace will not goto the address if it contains a hash #.
 * @since 1.11
 *
 * @param string url (optional)
 *    - url to load (current url by default)
 */
BMCWcMs.reload = function () {

    // current url has a hash # value and not redirecting ? reload the document ...
    if (
        location.href.toString().search('#') != -1
        && arguments.length == 0
    ) location.reload();

    // replace the current url with itself w/o adding another history record ...
    else location.replace(arguments.length ? arguments[0] : location.href.toString());

}


/**
 * Execute command from an onclick event.
 * @since 1.6
 *
 * @param string $command
 * @return bool
 */
BMCWcMs.command = function (command, element) {
    var id = element.target;

    switch (command) {

        // select a different cart ...
        case 'select':
            // Matrix: already selecting a cart ? ignore until the page changes ...
            if (this.selecting) break;

            // current cart ? go to link ( cart page ) ...
            if (jQuery(element).parent('li').hasClass('cart-current')) {
                location = element.href;
            }

            // Matrix: load the current page with the selected cart, one request ...
            else if (this.select_nonce) {
                this.busy(element);
                this.leaving = true;
                location.replace(this.select_url(id));
            }

            // issue select command ( no select nonce ) ...
            else {
                this.busy(element);
                this.ajax({
                    'id': id,
                    'command': command
                }, function (data) {
                    BMCWcMs.reload();
                });
            }
            break;


        // update cart name ...
        case 'update':
            if (name = prompt(this.localize.insert_prompt, jQuery('li.cart-select > a[target=' + id + ']').first().text())) {

                this.ajax({
                    'id': id,
                    'name': name,
                    'command': command
                }, function (data) {
                    if (data.cart_name) {
                        jQuery('li.cart-select > a[target=' + data.cart_id + ']').text(data.cart_name);
                    }
                });

            }
            break;



        // add new cart ...
        case 'insert':
            if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {

                this.ajax({
                    'name': name,
                    'command': command
                }, function (data) {
                    // BMCWcMs.reload();
                    setTimeout(function () {
                        //window.location.reload();
                        window.location.replace("/checkout");
                    }, 500);
                });

            }
            break;



        // add new express cart ...
        case 'insertExpress':
            if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {

                this.ajax({
                    'name': name,
                    'command': command
                }, function (data) {
                    setTimeout(function () {
                        window.location.replace("/express-order");
                    }, 500);
                });

            }
            break;



        // add new cart ...
        case 'insertAwning':
            if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {

                this.ajax({
                    'name': 'Awning-'+name,
                    'command': command,
                    'type': 'Awning',
                }, function (data) {
                    // BMCWcMs.reload();
                    setTimeout(function () {
                        //window.location.reload();
                        window.location.replace("/checkout");
                    }, 500);
                });

            }
            break;



        // add new cart ...
        case 'insertAppOrder':

            // Afișează datele din buton
            console.log('Element:', element);

            // Exemplu: Extrage alte informații din element
            console.log('Class:', element.className); // Afișează clasele butonului
            console.log('Inner Text:', element.innerText); // Afișează textul butonului

            console.log('Post ID:', element.dataset.postId); // Accesează atributul data-post-id
            console.log('Post Title:', element.dataset.title); // Accesează atributul data-post-id
            console.log('Post prods:', element.dataset.prods); // Accesează atributul data-post-id
            var prods = element.dataset.prods;
            var cartID = element.dataset.postId;

            // if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {
                name = element.dataset.title;
                console.log('insertAppOrder', this);

                this.ajax({
                    'name': 'App-'+name,
                    'type': 'AppOrder',
                    'command': 'insertAppOrder'
                }, function (data) {

                    console.log(BMCWcMs.ajaxurl);
                    jQuery.ajax({
                        url: BMCWcMs.ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'addToCartAppOrder',
                            product_ids: prods, // String-ul de ID-uri separate prin virgulă
                            cartID: cartID, // String-ul de ID-uri separate prin virgulă
                            quantity: 1 // Cantitatea pentru fiecare produs
                        },
                        success: function (response) {
                            if (response.success) {
                                console.log('Produsele au fost adăugate în coș:', response.message);
                            } else {
                                console.error('Eroare:', response.data.message);
                            }

                            // BMCWcMs.reload();
                            setTimeout(function () {
                                window.location.reload();
                                // window.location.replace("/checkout");
                            }, 500);
                        },
                        error: function (xhr, status, error) {
                            console.error('Eroare AJAX:', error);
                        }
                    });

                });

            // }
            break;

        // add new cart ...
        case 'insertpos':
            if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {

                this.ajax({
                    'name': name,
                    'command': command
                }, function (data) {
                    console.log("BMCWcMs.reload");
                    // BMCWcMs.reload();
                    setTimeout(function () {
                        //window.location.reload();
                        window.location.replace("/order-pos");
                    }, 500);
                });

            }
            break;

        // add new cart ...
        case 'insertcomponent':
            if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {

                this.ajax({
                    'name': name,
                    'command': command
                }, function (data) {
                    // BMCWcMs.reload();
                    setTimeout(function () {
                        //window.location.reload();
                        // window.location.replace("/order-components");
                        window.location.replace("/cart");
                    }, 500);
                });

            }
            break;


        // delete cart ...
        case 'delete':
            //if ( confirm( this.localize.delete_confirm.replace(/%cart-name/g, jQuery('li.cart-select > a[target='+id+']').first().text()) ) ) {

            this.ajax({
                'id': id,
                'command': command
            }, function (data) {
                jQuery('li.cart-select > a[target=' + data.cart_id + ']').parent().remove();
            });

            // }
            break;


        // delete cart ...
        case 'delete_after_order':


            this.ajax({
                'id': id,
                'command': command
            }, function (data) {
                jQuery('li.cart-select > a[target=' + data.cart_id + ']').parent().remove();
            });

            break;


        /**
         * Copy cart on click. Reload to take effect.
         * @since 1.4
         */
        case 'copy':
            this.ajax({
                'id': id,
                'command': command
            }, function (data) {
                BMCWcMs.reload();
            });
            break;


        /**
         * Clone cart items, addresses.
         * @since 1.7
         */
        case 'clone':
            if (name = prompt(this.localize.insert_prompt, this.localize.insert_prompt_value)) {

                this.ajax({
                    'name': name,
                    'cart_id': id,
                    'command': command
                }, function (data) {
                    BMCWcMs.reload();
                });

            }
            break;


        /**
         * Sync cart session.
         * @since 1.6
         */
        case 'sync':
            // prompt for session key ...
            var key = jQuery.trim(prompt(this.localize.sync_prompt, this.session_key));

            // key not empty and isn't current key ? continue ...
            if (key && key != this.session_key) {

                this.ajax({
                    'command': command,
                    'key': key,
                    'confirmed': 0
                }, function (data) {

                    // session exists, confirm ...
                    if (data.confirm) {
                        if (confirm(BMCWcMs.localize.sync_confirm.replace(/%session-name/g, key))) {

                            BMCWcMs.ajax({
                                'command': command,
                                'key': key,
                                'confirmed': 1
                            }, function (data) {
                                BMCWcMs.reload();
                            });

                        }
                    }

                    // session created, no need to confirm ...
                    else {
                        BMCWcMs.reload();
                    }

                });

            }
            break;

        /**
         * Unsync cart session.
         * @since 1.6
         */
        case 'unsync':

            if (confirm(this.localize.unsync_confirm.replace(/%session-name/g, this.session_key))) {

                this.ajax({
                    'command': 'sync',
                    'key': ''
                }, function (data) {
                    BMCWcMs.reload();
                });

            }

            break;


        /**
         * Update order cart id and return to account orders list.
         * @since 1.7
         */
        case 'order_cart_update':

            this.ajax({
                'command': 'order_cart_update',
                'order_id': jQuery(element).data('order-id'),
                'cart_id': jQuery(element).val()
            }, function (data) {
                BMCWcMs.reload(data.url);
            });

            break;


        /**
         * Switch cart mode.
         * @since 1.8
         */
        case 'mode':

            this.ajax({
                'command': 'mode',
                'cart_id': id,
                'mode': (jQuery(element).parent().hasClass('cart-mode-bin') ? 'bin' : 'cart')
            }, function (data) {

                jQuery('li.cart-select > a[target=' + data.cart_id + ']')
                    .parent()
                    .removeClass('cart-mode-' + (data.mode == 'bin' ? 'cart' : 'bin'))
                    .addClass('cart-mode-' + data.mode);

            });

            break;

    }

    // suppress default ...
    return false;
}


/**
 * Bind UI events.
 */
jQuery(function ($) {

    /**
     * Replace item loading indicators with items on event.
     * @since 1.6
     * @since 1.7
     *    - Remove event on mouseover so it only fires once.
     */
    $('.cart-items-loading').each(function (i) {

        var c = $(this).closest('li.cart-select'),
            id = $('> a[target]', c).attr('target');

        c.mouseover(function (event) {

            var l = c.find('.cart-items-loading');

            // replace loader with items html ...
            if (l.length) {

                BMCWcMs.ajax({
                    'command': 'load',
                    'id': id
                }, function (data) {
                    l.replaceWith(data.html);
                });

            }

            // remove this event so it doesn't fire again ...
            c.off(event);

        });

    });


    /**
     * Expand cart on click.
     * @since 1.4
     */
    $('.bmc-woocom-multisession-widget a.cart-expand').click(function (event) {

        event.preventDefault();

        var c = $(this).parent('li'),
            m = $('ul', c);

        if (c.hasClass('expanded')) {
            c.removeClass('expanded');
            m.slideUp(200);
        } else {
            c.addClass('expanded');
            m.slideDown(200, function () {
                $(this).css('height', 'auto');
            });
        }

    });


    /**
     * Add global AJAX handler to augment WooCommerce Multiple Addresses ajax handler with additional fields made present in cart addresses.
     *
     * @note Trigger change() events on required fields to validate them in the WooCom UI.
     *
     * @since 1.7
     */
    if (BMCWcMs.woocom_multiaddr) {
        $(document).ajaxSuccess(function (event, http, opts, data) {

            if (
                opts.data
                && opts.data.indexOf('action=alt_change') != -1
            ) {

                // update email ...
                if (data.email) {
                    $('#billing_email').val(data.email).change();
                }

                // update phone number ...
                if (data.phone) {
                    $('#billing_phone').val(data.phone).change();
                }
            }

        });
    }


    /**
     * Intercept WooCommerce cart ajax to update open multicarts.
     * @since 1.11
     */
    $(document).ajaxSend(function (event, http, opts) {

        /**
         * Remove cart item by button.
         */
        if (
            opts.url
            && typeof opts.url == 'string'
            && (
                // removing from cart page ...
                (
                    opts.type == 'GET'
                    && /remove_item=(\w+)/.exec(opts.url)
                )
                // removing from cart widget ...
                || (
                    opts.type == 'POST'
                    && opts.url.indexOf('wc-ajax=remove_from_cart')
                    && opts.data
                    && typeof opts.data == 'string'
                    && /cart_item_key=(\w+)/.exec(opts.data)
                )
            )
        ) $('.cart-current .cart-items tr.cart-item-' + RegExp.$1).remove();


        /**
         * Updating or removing cart items on cart page update.
         */
        if (
            opts.data
            && typeof opts.data == 'string'
            && opts.type == 'POST'
        ) {

            var rex = /cart\[(\w+)\]\[qty\]=(\d+)/g,
                str = decodeURI(opts.data),
                qty, $item;

            while (rex.exec(str)) {

                qty = parseInt(RegExp.$2);
                $item = $('.cart-current .cart-items tr.cart-item-' + RegExp.$1);

                if (qty == 0) $item.remove();
                else $item.each(function (i) {
                    $(this).children('td').last().text(qty)
                });

            }

        }

    });


    /**
     * Update links generated by filter_order_actions() to lists of carts to move the order to.
     *
     * @since 1.7
     * @since 1.10
     *    - Updated cart link classes/selectors to address WooCom's ongoing changes.
     */
    var cartSwitches = $('.bmc-woocom-multisession-cart-switch');
    if (cartSwitches.length) {

        BMCWcMs.ajax({'command': 'order_cart_update_html'}, function (data, status, http) {

            // carts to switch to, replace elements with lists ...
            if (data.html) {

                cartSwitches.each(function (i) {

                    var order_id = $(this).text();
                    $(this).replaceWith(data.html.replace(/%order-id/, order_id));

                });

            }

            // no carts to switch to ... remove elements ...
            else cartSwitches.remove();

        });

    }

});
