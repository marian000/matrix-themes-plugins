<?php

$container_orders = get_post_meta($meta_id->ID, 'container_orders_status', true);

//print_r($container_orders);

$outline = '';
$outline .= '<label class="matrix-side-label" for="lf-list-status">Orders</label>';
$outline .= '<textarea name="listStatusLF" id="lf-list-status" class="widefat" rows="3" placeholder="LF026210, LF026239 ... (comma, space or one per line)"></textarea>';

// statuses  Processing; In Production; Completed;
$outline .= '<div class="matrix-side-inline"><label class="screen-reader-text" for="lf-list-status-selected">New status</label><select name="statusSelected" id="lf-list-status-selected">
															<option value="processing">Processing</option>
															<option value="inproduction">In Production</option>
															<option value="completed">Completed</option>	
</select>';

$outline .= '<button type="button" id="conteiner-load-lf-status" class="button button-primary" data-id="'.$meta_id->ID.'">Change status</button></div>';
$outline .= '<p class="description">Changes the status of the orders listed, whichever container they are in.</p>';
$outline .= '<div id="wait-sync-lfs-status" style="display: none;">Waiting to Load...</div>';
$outline .= '<div id="wait-sync-done-lfs-status" style="display: none;">Loading Done</div>';
$outline .= '<div id="result-sync-lfs-status" style="display: none;"></div>';

$outline .= "<script>
                jQuery('button#conteiner-load-lf-status').click(function(){
                    var refs = jQuery.trim(jQuery('#lf-list-status').val()).split(/[\\s,]+/).filter(function (ref) { return ref !== ''; });
                    if (!refs.length) {
                        jQuery('#result-sync-lfs-status').css('color', '#b32d2e').text('Enter at least one order number.').show();
                        return;
                    }
                    if (!window.confirm('Change ' + refs.length + ' order(s) to \\u201c' + jQuery('#lf-list-status-selected option:selected').text() + '\\u201d?')) {
                        return;
                    }
                    console.log('sync start');
                    jQuery('#wait-sync-done-lfs-status').hide();
                    jQuery('#result-sync-lfs-status').hide().css('color', '').text('');
                    jQuery('#wait-sync-lfs-status').show();
                    var elem = document.getElementById('conteiner-load-lf-status');
                    var contId = elem.getAttribute('data-id');
                    var list = jQuery('#lf-list-status').val();
                    var status = jQuery('#lf-list-status-selected').val();

                    var data = {
                        'action': 'container_insert_list_status',
                        'list': list,
                        'containerId': contId,
                        'status': status,
                        'nonce': '" . wp_create_nonce('container_insert_list_status') . "',
                    };
                     var ajaxurl = '" . admin_url('admin-ajax.php') . "';
                    // We can also pass the url value separately from ajaxurl for front end AJAX implementations
                    jQuery.post(ajaxurl, data, function(response) {
                        console.log('response ajax ', response);
                       jQuery('#wait-sync-lfs-status').hide();
                       if (!response || !response.success) {
                           var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unexpected response from the server.';
                           jQuery('#result-sync-lfs-status').css('color', '#b32d2e').text('Error: ' + errMsg).show();
                           return;
                       }
                       jQuery('#wait-sync-done-lfs-status').show();
                       var msg = response.data.updated + ' order(s) changed to the selected status.';
                       if (response.data.not_found && response.data.not_found.length) {
                           msg += ' Not found: ' + response.data.not_found.join(', ') + '.';
                       }
                       if (response.data.not_updated && response.data.not_updated.length) {
                           msg += ' Not WooCommerce orders, status not changed: ' + response.data.not_updated.join(', ') + '.';
                       }
                       jQuery('#result-sync-lfs-status').text(msg).show();
                    }).fail(function(xhr) {
                       jQuery('#wait-sync-lfs-status').hide();
                       var errMsg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ? xhr.responseJSON.data.message : 'Request failed (HTTP ' + xhr.status + '). Reload the orders list to check which statuses were changed.';
                       jQuery('#result-sync-lfs-status').css('color', '#b32d2e').text('Error: ' + errMsg).show();
                    });
                });
            </script>";

echo $outline;