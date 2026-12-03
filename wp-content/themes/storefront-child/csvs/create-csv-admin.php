<?php

/**
 * create-csv-admin.php
 *
 * Versiunea ADMIN a scriptului de generare CSV/PDF si trimitere emailuri.
 * Diferente fata de createcsv.php (versiunea dealer):
 *   - Nu are protectie anti-spam (mail_send) — adminul poate retrimite oricand
 *   - Subiectul emailului contine sufixul "Resent" pentru a distinge retrimiterea
 *   - Internul (order@, accounts@) primeste CSV + PDF + imagini (nu doar CSV)
 *   - Emailul de confirmare catre dealer/client NU se trimite din aceasta versiune
 *   - Trimiterea catre Anyhoo este comentata (dezactivata intentionat)
 *
 * Apelat manual de admin din interfata de administrare a comenzilor.
 */

$path = preg_replace('/wp-content(?!.*wp-content).*/', '', __DIR__);
include($path . 'wp-load.php');
include('simple_html_domv2.php');

require_once WP_CONTENT_DIR . '/themes/storefront-child/csvs/mpdf/vendor/autoload.php';

/**
 * Removes the admin action column from the items table HTML sent to the PDF.
 *
 * The admin "Send Mail" button posts the HTML of #items-info, rendered by
 * views/table/items.php with admin="true": the header ends with an empty <th>
 * and every full-width row ends with an extra cell (the "Edit" link on product
 * rows, empty on POS, other colour and totals rows). Section rows 2+ of an
 * Individual Bay product have no such cell. For each table whose header ends
 * with an empty <th>, that <th> and the trailing cell of every full-width row
 * are removed, so all rows keep the same column count. A table is left as it
 * is if a full-width row ends with a cell holding anything other than links
 * or buttons, or if a row is wider than the header.
 *
 * @param string $html Items table HTML.
 * @return string The HTML without the admin column, or the original HTML when nothing was removed.
 */
function matrix_pdf_strip_admin_column($html)
{
	if (trim($html) === '' || !class_exists('DOMDocument')) {
		return $html;
	}

	// libxml truncates the output when a <script> contains "</"; mPDF ignores scripts anyway
	$parse_html = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $html);
	if ($parse_html === null) {
		$parse_html = $html;
	}

	$doc = new DOMDocument();
	$libxml_errors = libxml_use_internal_errors(true);
	$loaded = $doc->loadHTML('<?xml encoding="UTF-8"><div id="matrix-pdf-items">' . $parse_html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
	libxml_clear_errors();
	libxml_use_internal_errors($libxml_errors);
	if (!$loaded) {
		return $html;
	}

	$xpath = new DOMXPath($doc);
	$wrapper = $xpath->query('//div[@id="matrix-pdf-items"]')->item(0);
	if (!$wrapper) {
		return $html;
	}

	$removed = false;
	foreach ($xpath->query('.//table', $wrapper) as $table) {
		// Rows of this table only, not of a nested table
		$rows = array();
		foreach ($xpath->query('.//tr', $table) as $tr) {
			$parent = $tr->parentNode;
			while ($parent && $parent->nodeName !== 'table') {
				$parent = $parent->parentNode;
			}
			if ($parent === $table) {
				$rows[] = $tr;
			}
		}

		$header = null;
		$header_cells = array();
		$header_span = 0;
		$to_remove = array();
		$valid = true;
		foreach ($rows as $tr) {
			$cells = array();
			$span = 0;
			foreach ($tr->childNodes as $cell) {
				if ($cell->nodeType === XML_ELEMENT_NODE && ($cell->nodeName === 'td' || $cell->nodeName === 'th')) {
					$cells[] = $cell;
					$span += max(1, (int) $cell->getAttribute('colspan'));
				}
			}
			if (empty($cells)) {
				continue;
			}

			// The header is the first row with a <th>; its last cell must be an empty <th>
			if ($header === null) {
				$last = end($cells);
				if ($last->nodeName !== 'th' || $cells[0]->nodeName !== 'th' || preg_replace('/[\s\x{00A0}]+/u', '', $last->textContent) !== '') {
					$valid = false;
					break;
				}
				$header = $tr;
				$header_span = $span;
				$to_remove[] = $last;
				continue;
			}

			if ($span < $header_span) {
				// Row without the admin cell (Individual Bay sections 2+)
				continue;
			}
			if ($span > $header_span) {
				$valid = false;
				break;
			}

			$last = end($cells);
			if ($last->nodeName !== 'td') {
				$valid = false;
				break;
			}
			// Action cell: nothing left once links and buttons are taken out
			$check = $last->cloneNode(true);
			foreach (array('a', 'button', 'buttton', 'br') as $tag) {
				$nodes = array();
				foreach ($check->getElementsByTagName($tag) as $node) {
					$nodes[] = $node;
				}
				foreach ($nodes as $node) {
					$node->parentNode->removeChild($node);
				}
			}
			if (preg_replace('/[\s\x{00A0}]+/u', '', $check->textContent) !== '' || $check->getElementsByTagName('img')->length > 0) {
				$valid = false;
				break;
			}
			$to_remove[] = $last;
		}

		if (!$valid || $header === null) {
			continue;
		}
		foreach ($to_remove as $cell) {
			$cell->parentNode->removeChild($cell);
		}
		$removed = true;
	}

	if (!$removed) {
		return $html;
	}

	$out = '';
	foreach ($wrapper->childNodes as $child) {
		$out .= $doc->saveHTML($child);
	}
	return $out;
}

$order_id = $_POST['id_ord_original'];

// mail_send este citit dar NU blocheaza trimiterea — adminul poate retrimite oricand
$mail_send = get_post_meta($order_id, 'mail_send', true);
$customer_id = get_post_meta($order_id, '_customer_user', true);

// favorite_user = 'yes' inseamna client Anyhoo (han@, july@)
// In aceasta versiune admin, trimiterea catre Anyhoo este dezactivata (vezi mai jos)
$favorite = get_user_meta($customer_id, 'favorite_user', true);

// Adrese de test — folosite in dezvoltare in loc de destinatarii reali
$multiple_test_mails = array(
	'teopro@gmail.com', 'marian93nes@gmail.com',
);

// Marcheaza comanda ca avand emailul trimis (chiar daca era deja marcat)
update_post_meta($order_id, 'mail_send', 1);

$billing_company = get_user_meta($customer_id, 'shipping_company', true);

$pos = isset($_POST['pos']) ? intval($_POST['pos']) : 0;
$name = $_POST['name'];
//$vowels = array(" ", ".", "#");
$vowels = array(" ", ".", "#", "'", "\"", "`", "/", "\\", ":", ";", "|", "?", "*", "<", ">");
$rename = str_replace($vowels, "", $name);
$rebilling_company = str_replace($vowels, "", $billing_company);

$html = str_get_html($_POST['table']);

// Check if HTML is successfully parsed
if (!$html) {
    die('Failed to load HTML content');
}

$items_table = stripslashes($_POST['items_table']);

// The admin table (admin="true") has an extra column with the "Edit" link; it must not reach the PDF
$items_table = matrix_pdf_strip_admin_column($items_table);

// Butonul "Send Mail" din admin trimite doar #items-info (tabelul de produse),
// fara tabelul #info-user cu datele clientului pe care il trimit thankyou.php
// si template-orderedit.php. Il construim aici, cu acelasi markup, ca PDF-ul
// retrimis sa arate la fel ca cel de la comanda noua.
$order_pdf = wc_get_order($order_id);
if ($order_pdf && strpos($items_table, 'id="info-user"') === false) {
	$order_pdf_data = $order_pdf->get_data();
	$order_pdf_date = $order_pdf->get_date_created();
	$items_table = '<table id="info-user" border="1" style="width:100%" class="table table-striped">
                        <thead>
                        <tr>
                            <th>Customer:</th>
                            <th>' . esc_html($order_pdf_data['billing']['company']) . '</th>
                            <th>Client details:</th>
                            <th>' . esc_html(get_post_meta($order_id, 'cart_name', true)) . '</th>
                            <th>Order date:</th>
                            <th>' . ($order_pdf_date ? $order_pdf_date->date('Y-m-d H:i:s') : '') . '</th>
                        </tr>
                        <tr>
                            <th>Reference no:</th>
                            <th>LF0' . esc_html($order_pdf->get_order_number()) . '</th>
                            <th>Clients address:</th>
                            <th>' . esc_html($order_pdf_data['billing']['address_1']) . '</th>
                            <th>Clients contact:</th>
                            <th>' . esc_html($order_pdf_data['billing']['phone'] . ' ' . $order_pdf_data['billing']['email']) . '</th>
                        </tr>
                    </table>' . $items_table;
}

$pdf_content = '<html>
        <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <meta charset="UTF-8"/>
        <title></title>
        <style>

        table th, table td {
            font-size: 8pt !important;
        }
        table tbody td {
            padding: 5px 10px !important;
            height: 38px;
        }
        table
        {
            font-size: 8pt;
        }
        .table>tbody>tr>td, .table>tbody>tr>th, .table>tfoot>tr>td, .table>tfoot>tr>th, .table>thead>tr>td, .table>thead>tr>th {
            padding: 0 !important;
        }
        </style>
        </head>
        ';
$pdf_content .= '<body>
               <table width="100%">
                    <tr>
                        <td width="50%"><p><strong>Lifetime Shutters LTD</strong></p>
                                        <p>Unit 1 Mill Farm Business Park, Millfield Road, Hounslow, TW4 5PY</p>
                                        <p>Phone: 02089401418</p>
                                        <p>Email: accounts@lifetimeshutters.com</p>
                                        <p>VAT Registration No.: 986 2325 89</p>
                                        <p>Company Registration No. 07113670</p>
                                        <p>Sort Code: 20-46-73</p>
                                        <p>Account Number: 13074145</p>
                        </td>
                        <td width="50%" style="text-align: right;"><img class="logo-img site-logo-img" style="text-align: center; margin: 0 auto;" src="https://matrix.lifetimeshutters.com/wp-content/uploads/Logos/lifetime-shutters-logo.png" alt="Plantation Shutters &amp; Windows" title=""></td>
                    </tr>
                </table>
                 <h3 style="text-align: center;"><strong>Order Summary - Proforma Invoice</strong></h3>
                 <br>' . $items_table . '</body>';
$pdf_content .= '</html>';

//MAKE PDF ORDER

//OLD VERSION
//require_once($_SERVER['DOCUMENT_ROOT'] . '/wp-content/themes/storefront-child/html2fpdf/html2fpdf.php');
//        exit($content);
//        $pdf = new HTML2FPDF('P', 'mm', 'Letter');
//        $pdf->AddPage();
//        $pdf->WriteHTML($html);
//        $pdf->Output('LF0' .$_POST['id']. '.pdf', 'D');
//
$pdfName = 'LF0' . $_POST['id'] . '.pdf';
$fileName = 'Order-id-LF0' . $_POST['id'] . '-' . $rename . '-' . $rebilling_company . '.csv';

// END - MAKE PDF ORDER

// header('Content-type: application/ms-excel');
// header("Content-Disposition: attachment; filename=$fileName");

$fp = fopen(WP_CONTENT_DIR . '/uploads/csv-pdf/' . $fileName, "w");

foreach ($html->find('tr') as $element) {
	$td = array();
	foreach ($element->find('th') as $row) {
		$td [] = $row->plaintext;
	}

	foreach ($element->find('td') as $row) {
		$td [] = $row->plaintext;
	}
	fputcsv($fp, $td);
}

fclose($fp);

$user_id = get_current_user_id();

$user_info = get_userdata($user_id);
$user_mail = $user_info->user_email;

// ----------------- MDPF -----------------

$mpdf = new \Mpdf\Mpdf();
$mpdf->SetHTMLFooter('
                <table width="100%" style="vertical-align: bottom; font-family: serif;
                    font-size: 8pt; color: #000000; font-weight: bold; font-style: italic;">
                    <tr>
                        <td width="33%">{DATE j-m-Y}</td>
                        <td width="33%" align="center">www.lifetimeshutters.com</td>
                        <td width="33%" style="text-align: right;">{PAGENO}/{nbpg}</td>
                    </tr>
                </table>');
$mpdf->WriteHTML($pdf_content);
$mpdf->Output(WP_CONTENT_DIR . '/uploads/csv-pdf/' . 'LF0' . $_POST['id'] . '.pdf');

// CSV-ul se genereaza doar daca pos == 0 (nu e comanda POS)
$csv_file = '';
if ($pos == 0) {
	$csv_file = WP_CONTENT_DIR . '/uploads/csv-pdf/' . $fileName;
}
$pdf_file = WP_CONTENT_DIR . '/uploads/csv-pdf/' . $pdfName;

$order = wc_get_order($order_id);
$items = $order->get_items();

// Colecteaza caile locale ale imaginilor produselor din comanda
// (attachment = imagine produs, attachmentDraw = desen tehnic)
$product_images = array();
foreach ($items as $item_id => $item_data) {
	$product_id = $item_data['product_id'];
	$attachment_img = get_post_meta($product_id, 'attachment', true);
	$attachmentDraw = get_post_meta($product_id, 'attachmentDraw', true);

	if (!empty($attachment_img)) {
		$pieces = explode(get_home_url() . '/wp-content', $attachment_img);
		if (!empty($pieces[1])) {
			$product_images[] = WP_CONTENT_DIR . $pieces[1];
		}
	}
	if (!empty($attachmentDraw)) {
		$piecesDraw = explode(get_home_url() . '/wp-content', $attachmentDraw);
		if (!empty($piecesDraw[1])) {
			$product_images[] = WP_CONTENT_DIR . $piecesDraw[1];
		}
	}
}

// Tipuri de atasamente folosite in emailuri:
//   $attach_csv_pdf_images — CSV + PDF + imagini (pentru intern: order@, accounts@)
//   $attach_pdf_images     — PDF + imagini (pentru Mike)
//   $attach_csv_only       — doar CSV (pentru Anyhoo — dezactivat momentan)
//   $attach_csv_images     — CSV + imagini fara PDF (pentru ramura China)
$attach_csv_pdf_images = array();
if (!empty($csv_file)) {
	$attach_csv_pdf_images[] = $csv_file;
}
$attach_csv_pdf_images[] = $pdf_file;
$attach_csv_pdf_images = array_merge($attach_csv_pdf_images, $product_images);

$attach_pdf_images = array();
$attach_pdf_images[] = $pdf_file;
$attach_pdf_images = array_merge($attach_pdf_images, $product_images);

$attach_csv_only = array();
if (!empty($csv_file)) {
	$attach_csv_only[] = $csv_file;
}

$attach_csv_images = array();
if (!empty($csv_file)) {
	$attach_csv_images[] = $csv_file;
}
$attach_csv_images = array_merge($attach_csv_images, $product_images);

// -------------------------------------------------------------------------
// RAMURA CHINA: comanda marcata ca "china" → trimite CSV+imagini la Tudor
// Subiectul contine "Resent" pentru a distinge retrimiterea admin de trimiterea initiala
// -------------------------------------------------------------------------
if (!empty($_POST['china']) && $_POST['table']) {

	$multiple_recipients = array(
		'tudor@fiqs.ro', 'tudor@lifetimeshutters.com',
	);
	$subject = 'LF0' . $_POST['id'] . ' - ' . $name . ' - Matrix Order Attached - Resent';
	$body = 'Hi July, Han<br><br>New order. See Order Attached <br>';
	foreach ($items as $item_id => $item_data) {

		$product_id = $item_data['product_id'];
		$attachment_img = get_post_meta($product_id, 'attachment', true);
		if (!empty($attachment_img)) {
			$body .= get_the_title($product_id) . ': <a href="' . $attachment_img . '">' . $attachment_img . '</a> <br>';
		}
		$attachmentDraw = get_post_meta($product_id, 'attachmentDraw', true);
		if (!empty($attachmentDraw)) {
			$body .= get_the_title($product_id) . ': <a href="' . $attachmentDraw . '">' . $attachmentDraw . '</a> <br>';
		}
	}
	$headers = array('Content-Type: text/html; charset=UTF-8', 'From: Matrix-LifetimeShutters <order@lifetimeshutters.com>');

	wp_mail($multiple_recipients, $subject, $body, $headers, $attach_csv_images);
	// wp_mail($multiple_test_mails, $subject, $body, $headers, $attach_csv_images); // linie de test

} else {

	// -------------------------------------------------------------------------
	// RAMURA NORMALA (admin resend)
	//
	// Email 1: Intern (order@, accounts@) → CSV + PDF + imagini
	//   Diferenta fata de versiunea dealer: internul primeste si PDF-ul, nu doar CSV
	//
	// Email 2: Mike (mike@) → PDF + imagini
	//
	// Email 3: Anyhoo → DEZACTIVAT intentionat in versiunea admin
	//   Motivul: adminul retrimite doar intern, nu vrea sa spam-uiasca Anyhoo
	//   Daca trebuie reactivat, decomentati blocul de mai jos
	// -------------------------------------------------------------------------

	$subject = 'LF0' . $_POST['id'] . ' - ' . $name . ' - Matrix Order Attached - Resent';
	$body = 'Hi,<br><br>New order. See Order Attached <br>';
	foreach ($items as $item_id => $item_data) {

		$product_id = $item_data['product_id'];
		$attachment_img = get_post_meta($product_id, 'attachment', true);
		if (!empty($attachment_img)) {
			$body .= get_the_title($product_id) . ': <a href="' . $attachment_img . '">' . $attachment_img . '</a> <br>';
		}
		$attachmentDraw = get_post_meta($product_id, 'attachmentDraw', true);
		if (!empty($attachmentDraw)) {
			$body .= get_the_title($product_id) . ': <a href="' . $attachmentDraw . '">' . $attachmentDraw . '</a> <br>';
		}
	}
	$headers = array('Content-Type: text/html; charset=UTF-8', 'From: Matrix-LifetimeShutters <order@lifetimeshutters.com>');

	// Email 1: Intern primeste CSV + PDF + imagini (in versiunea dealer primeste doar CSV)
	$internal_recipients = array('order@lifetimeshutters.com', 'accounts@lifetimeshutters.com');
	wp_mail($internal_recipients, $subject, $body, $headers, $attach_csv_pdf_images);

	// Email 2: Mike primeste PDF + imagini
	wp_mail('mike@lifetimeshutters.com', $subject, $body, $headers, $attach_pdf_images);

	// Email 3: Anyhoo — dezactivat in versiunea admin (decomentati daca e necesar)
	// $anyhoo_recipients = array('kevin@anyhooshutter.com', 'july@anyhooshutter.com');
	// wp_mail($anyhoo_recipients, $subject, $body, $headers, $attach_csv_only);
}

