<?php

$container_orders = get_post_meta($meta_id->ID, 'container_orders', true);

echo 'orders: ';
//print_r($container_orders);

// Orders already allocated to this container: LF numbers from _order_number, LFR numbers for repairs
$container_orders_ids = is_array($container_orders) ? array_values(array_unique(array_filter(array_map('absint', $container_orders)))) : array();
if (!empty($container_orders_ids)) {
	global $wpdb;
	$placeholders = implode(',', array_fill(0, count($container_orders_ids), '%d'));
	$container_orders_rows = $wpdb->get_results($wpdb->prepare(
		"SELECT p.ID, p.post_type, onum.meta_value AS order_number, scv.meta_value AS repair_number
		FROM $wpdb->posts p
		LEFT JOIN $wpdb->postmeta onum ON onum.post_id = p.ID AND onum.meta_key = '_order_number'
		LEFT JOIN $wpdb->postmeta scv ON scv.post_id = p.ID AND scv.meta_key = 'order-id-scv'
		WHERE p.ID IN ($placeholders)",
		$container_orders_ids
	), OBJECT_K);

	$container_orders_labels = array();
	foreach ($container_orders_ids as $container_order_id) {
		if (!isset($container_orders_rows[$container_order_id])) {
			$container_orders_labels[] = '#' . $container_order_id . ' (deleted)';
		} elseif ($container_orders_rows[$container_order_id]->post_type === 'order_repair') {
			$container_orders_labels[] = $container_orders_rows[$container_order_id]->repair_number !== null && $container_orders_rows[$container_order_id]->repair_number !== '' ? 'LFR' . $container_orders_rows[$container_order_id]->repair_number : 'Repair #' . $container_order_id;
		} elseif ($container_orders_rows[$container_order_id]->order_number !== null && $container_orders_rows[$container_order_id]->order_number !== '') {
			$container_orders_labels[] = 'LF0' . $container_orders_rows[$container_order_id]->order_number;
		} else {
			$container_orders_labels[] = '#' . $container_order_id;
		}
	}
	echo '<strong>' . count($container_orders_labels) . '</strong>';
	echo '<div id="container-lf-allocated" style="max-height: 150px; overflow-y: auto;">' . esc_html(implode(', ', $container_orders_labels)) . '</div>';
} else {
	echo '<strong>0</strong>';
}

$outline = '';
$outline .= '<br/><textarea name="listLF" id="lf-list"></textarea>';

$outline .= '<div id="wait-sync-lfs" style="display: none;">Waiting to Load...</div>';
$outline .= '<div id="wait-sync-done-lfs" style="display: none;">Loading Done</div>';
$outline .= '<div id="result-sync-lfs" style="display: none;"></div>';
$outline .= '<br/><br/><button type="button" id="conteiner-load-lf" class="btn btn-primary" data-id="'.$meta_id->ID.'">Load LF-s list</button>';

$outline .= "<script>
                jQuery('button#conteiner-load-lf').click(function(){
                    console.log('sync start');
                    jQuery('#wait-sync-done-lfs').hide();
                    jQuery('#result-sync-lfs').hide().css('color', '').text('');
                    jQuery('#wait-sync-lfs').show();
                    var elem = document.getElementById('conteiner-load-lf');
                    var contId = elem.getAttribute('data-id');
                    var list = jQuery('#lf-list').val();

                    var data = {
                        'action': 'container_insert_list',
                        'list': list,
                        'containerId': contId,
                        'nonce': '" . wp_create_nonce('container_insert_list') . "',
                    };
                     var ajaxurl = '" . admin_url('admin-ajax.php') . "';
                    // We can also pass the url value separately from ajaxurl for front end AJAX implementations
                    jQuery.post(ajaxurl, data, function(response) {
                        console.log('response ajax ', response);
                       jQuery('#wait-sync-lfs').hide();
                       if (!response || !response.success) {
                           var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Unexpected response from the server.';
                           jQuery('#result-sync-lfs').css('color', '#b32d2e').text('Error: ' + errMsg).show();
                           return;
                       }
                       jQuery('#wait-sync-done-lfs').show();
                       var msg = response.data.added + ' order(s) added to this container';
                       if (response.data.already > 0) {
                           msg += ', ' + response.data.already + ' already in it';
                       }
                       msg += '.';
                       if (response.data.not_found && response.data.not_found.length) {
                           msg += ' Not found: ' + response.data.not_found.join(', ') + '.';
                       }
                       msg += ' Reload the page to see the updated list.';
                       jQuery('#result-sync-lfs').text(msg).show();
                    }).fail(function(xhr) {
                       jQuery('#wait-sync-lfs').hide();
                       var errMsg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ? xhr.responseJSON.data.message : 'Request failed (HTTP ' + xhr.status + '). Reload the page to check which orders were saved.';
                       jQuery('#result-sync-lfs').css('color', '#b32d2e').text('Error: ' + errMsg).show();
                    });
                });
            </script>";

echo $outline;