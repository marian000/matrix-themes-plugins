<?php
defined('ABSPATH') or die();

/**
 * Frame Type Statistics Admin Page
 * Displays usage statistics for all frame types across different time periods.
 * Data comes from the get_frametype_statistics AJAX action (ajax/frametype-stats-ajax.php).
 * DataTables and Highcharts are not loaded in wp-admin, so sorting, CSV export and the
 * top 10 bars are plain JS/CSS.
 */

$mx_ft_periods = array(
    '1_month'      => 'Last month',
    '3_months'     => 'Last 3 months',
    '6_months'     => 'Last 6 months',
    '12_months'    => 'Last 12 months',
    'current_year' => 'Current year',
);
$mx_ft_categories = array('Basswood', 'PVC', 'Aluminium', 'Track', 'Special');
// frame types missing from the map in the AJAX handler; the row is shown only when there are any
$mx_ft_unknown = 'Unknown';
?>

<?php include __DIR__ . '/mx-report-styles.php'; ?>

<div class="wrap mx-gp" id="mx-ft">
    <div class="mx-gp-head">
        <h1 class="mx-gp-title">Frame Type Statistics</h1>
        <p class="mx-gp-subtitle">How many order items used each frame type in a period (cancelled, failed and trashed orders are left out).</p>
    </div>
    <hr class="wp-header-end">

    <section class="mx-gp-card">
        <div class="mx-gp-card-body mx-gp-toolbar">
            <div class="mx-gp-presets" role="group" aria-label="Time period">
                <?php
                $mx_ft_first = true;
                foreach ($mx_ft_periods as $mx_ft_value => $mx_ft_label) { ?>
                    <button type="button" class="mx-gp-preset mx-ft-period<?php echo $mx_ft_first ? ' is-active' : ''; ?>" data-period="<?php echo esc_attr($mx_ft_value); ?>" aria-pressed="<?php echo $mx_ft_first ? 'true' : 'false'; ?>"><?php echo esc_html($mx_ft_label); ?></button>
                <?php
                    $mx_ft_first = false;
                } ?>
            </div>
            <button type="button" id="refresh-stats" class="mx-gp-ghost"><span class="dashicons dashicons-update" aria-hidden="true"></span>Refresh</button>
        </div>
    </section>

    <div class="mx-gp-summary">
        <section class="mx-gp-card">
            <header class="mx-gp-card-head">
                <h2>Summary</h2>
                <span id="period-display">-</span>
            </header>
            <div class="mx-gp-kpis">
                <div class="mx-gp-kpi is-key">
                    <div class="mx-gp-kpi-label">Items with a frame type</div>
                    <div class="mx-gp-kpi-value" id="total-count">-</div>
                </div>
                <div class="mx-gp-kpi">
                    <div class="mx-gp-kpi-label">Frame types used</div>
                    <div class="mx-gp-kpi-value" id="distinct-count">-</div>
                </div>
                <div class="mx-gp-kpi">
                    <div class="mx-gp-kpi-label">Most used</div>
                    <div class="mx-gp-kpi-value is-text" id="top-frametype">-</div>
                </div>
                <div class="mx-gp-kpi">
                    <div class="mx-gp-kpi-label">From date</div>
                    <div class="mx-gp-kpi-value is-text" id="date-start">-</div>
                </div>
            </div>
        </section>

        <section class="mx-gp-card">
            <header class="mx-gp-card-head">
                <h2>By category</h2>
                <span>Share of items</span>
            </header>
            <div class="mx-gp-stack" id="category-stack" aria-hidden="true"></div>
            <ul class="mx-gp-mix is-wide" id="category-breakdown">
                <?php foreach ($mx_ft_categories as $mx_ft_cat) { ?>
                    <li data-cat="<?php echo esc_attr($mx_ft_cat); ?>" class="is-zero">
                        <span class="mx-gp-cat"><?php echo esc_html($mx_ft_cat); ?></span>
                        <span class="mx-gp-mix-bar"><span style="width: 0%"></span></span>
                        <span class="mx-gp-mix-value" id="cat-<?php echo esc_attr(strtolower($mx_ft_cat)); ?>">0</span>
                        <span class="mx-gp-mix-share">0%</span>
                    </li>
                <?php } ?>
                <li data-cat="<?php echo esc_attr($mx_ft_unknown); ?>" class="is-zero" hidden>
                    <span class="mx-gp-cat">Not in the list</span>
                    <span class="mx-gp-mix-bar"><span style="width: 0%"></span></span>
                    <span class="mx-gp-mix-value">0</span>
                    <span class="mx-gp-mix-share">0%</span>
                </li>
            </ul>
        </section>
    </div>

    <div class="mx-gp-two">
        <section class="mx-gp-card">
            <header class="mx-gp-card-head">
                <h2>Top 10 frame types</h2>
                <span>By number of items</span>
            </header>
            <ul class="mx-gp-mix is-wide" id="frametype-top"></ul>
            <div class="mx-gp-state" id="top-state"><span class="spinner is-active"></span>Loading statistics…</div>
        </section>

        <section class="mx-gp-card">
            <header class="mx-gp-card-head">
                <h2>All frame types</h2>
                <span>Click a column to sort</span>
                <button type="button" id="export-csv" class="mx-gp-ghost" disabled><span class="dashicons dashicons-download" aria-hidden="true"></span>CSV</button>
            </header>
            <div class="mx-gp-state" id="loading-indicator"><span class="spinner is-active"></span>Loading statistics…</div>
            <div class="mx-gp-table-wrap" id="statistics-table-container" hidden>
                <table id="frametype-statistics-table" class="mx-gp-table">
                    <thead>
                        <tr>
                            <th class="is-sortable" data-key="name" tabindex="0" data-type="text">Frame type</th>
                            <th class="is-sortable mx-gp-num" data-key="id" tabindex="0" data-type="number">ID</th>
                            <th class="is-sortable" data-key="category" tabindex="0" data-type="text">Category</th>
                            <th class="is-sortable mx-gp-num" data-key="usage_count" tabindex="0" data-type="number" aria-sort="descending">Items</th>
                            <th class="mx-gp-num">Share</th>
                        </tr>
                    </thead>
                    <tbody id="statistics-tbody"></tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td></td>
                            <td></td>
                            <td class="mx-gp-num" id="table-total">0</td>
                            <td class="mx-gp-num">100%</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    var periods = <?php echo wp_json_encode($mx_ft_periods); ?>;
    var categories = <?php echo wp_json_encode($mx_ft_categories); ?>;
    var currentPeriod = $('.mx-ft-period.is-active').data('period') || '1_month';
    var rows = [];
    var total = 0;
    var sortKey = 'usage_count';
    var sortDir = -1;
    var request = null;

    function esc(value) {
        return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
    }

    function fmt(n) {
        return Number(n || 0).toLocaleString('en-GB');
    }

    function share(n) {
        return total > 0 ? Math.round(n / total * 1000) / 10 : 0;
    }

    function setState($el, text, isError) {
        $el.toggleClass('is-error', !!isError)
            .html(isError ? esc(text) : '<span class="spinner is-active"></span>' + esc(text))
            .prop('hidden', false);
    }

    function renderSummary(response) {
        var top = rows.length ? rows.slice().sort(function(a, b) { return b.usage_count - a.usage_count; })[0] : null;
        $('#total-count').text(fmt(total));
        $('#distinct-count').text(fmt(rows.length));
        $('#top-frametype').html(top ? esc(top.name) + ' <small>' + fmt(top.usage_count) + '</small>' : '-');
        $('#date-start').text(response.date_start || '-');
        $('#period-display').text(periods[currentPeriod] || currentPeriod);

        var totals = $.extend({}, response.category_totals || {});
        var known = 0;
        $.each(categories, function(i, cat) { known += Number(totals[cat] || 0); });
        // frame types the handler does not know count in the total but in no category
        totals.Unknown = Math.max(0, total - known);
        $('#category-breakdown li[data-cat="Unknown"]').prop('hidden', totals.Unknown === 0);

        var allCats = categories.concat(['Unknown']);
        var max = 0;
        $.each(allCats, function(i, cat) { max = Math.max(max, Number(totals[cat] || 0)); });

        var stack = '';
        $.each(allCats, function(i, cat) {
            var n = Number(totals[cat] || 0);
            var $li = $('#category-breakdown li[data-cat="' + cat + '"]');
            $li.toggleClass('is-zero', n === 0);
            $li.find('.mx-gp-mix-bar span').css('width', (max > 0 ? n / max * 100 : 0) + '%');
            $li.find('.mx-gp-mix-value').text(fmt(n));
            $li.find('.mx-gp-mix-share').text(Math.round(share(n)) + '%');
            if (n > 0) {
                stack += '<span data-cat="' + cat + '" style="width:' + share(n) + '%" title="' + cat + ' ' + share(n) + '%"></span>';
            }
        });
        $('#category-stack').html(stack);
    }

    function renderTop() {
        var top = rows.slice().sort(function(a, b) { return b.usage_count - a.usage_count; }).slice(0, 10);
        var max = top.length ? top[0].usage_count : 0;
        var html = '';
        $.each(top, function(i, item) {
            html += '<li data-cat="' + esc(item.category) + '">' +
                '<span><strong>' + esc(item.name) + '</strong></span>' +
                '<span class="mx-gp-mix-bar"><span style="width:' + (max > 0 ? item.usage_count / max * 100 : 0) + '%"></span></span>' +
                '<span class="mx-gp-mix-value">' + fmt(item.usage_count) + '</span>' +
                '<span class="mx-gp-mix-share">' + Math.round(share(item.usage_count)) + '%</span>' +
                '</li>';
        });
        $('#frametype-top').html(html);
        if (top.length) {
            $('#top-state').prop('hidden', true);
        } else {
            $('#top-state').removeClass('is-error').text('No frame types in this period.').prop('hidden', false);
        }
    }

    function renderTable() {
        var sorted = rows.slice().sort(function(a, b) {
            var x = a[sortKey], y = b[sortKey];
            if (sortKey === 'usage_count') {
                return (x - y) * sortDir || (b.usage_count - a.usage_count);
            }
            return String(x).localeCompare(String(y), 'en', { numeric: true }) * sortDir || (b.usage_count - a.usage_count);
        });

        var html = '';
        $.each(sorted, function(i, item) {
            var pct = share(item.usage_count);
            html += '<tr>' +
                '<td><strong>' + esc(item.name) + '</strong></td>' +
                '<td class="mx-gp-num mx-gp-muted">' + esc(item.id) + '</td>' +
                '<td><span class="mx-gp-cat" data-cat="' + esc(item.category) + '">' + esc(item.category) + '</span></td>' +
                '<td class="mx-gp-num mx-gp-total">' + fmt(item.usage_count) + '</td>' +
                '<td class="mx-gp-num mx-gp-muted">' + pct + '%</td>' +
                '</tr>';
        });
        $('#statistics-tbody').html(html);
        $('#table-total').text(fmt(total));

        $('#frametype-statistics-table th.is-sortable').each(function() {
            var $th = $(this);
            if ($th.data('key') === sortKey) {
                $th.attr('aria-sort', sortDir === 1 ? 'ascending' : 'descending');
            } else {
                $th.removeAttr('aria-sort');
            }
        });
    }

    function loadStatistics() {
        if (request) {
            request.abort();
        }
        $('#mx-ft').addClass('is-loading');
        $('#export-csv').prop('disabled', true);
        $('#statistics-table-container').prop('hidden', true);
        setState($('#loading-indicator'), 'Loading statistics…');
        if (!rows.length) {
            $('#frametype-top').empty();
            setState($('#top-state'), 'Loading statistics…');
        }

        request = $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'get_frametype_statistics',
                period: currentPeriod
            }
        }).done(function(response) {
            if (!response || !response.success) {
                showError('Could not load the statistics.');
                return;
            }
            rows = $.map(response.statistics || [], function(item) {
                return {
                    id: item.id,
                    name: item.name,
                    category: item.category,
                    usage_count: Number(item.usage_count) || 0
                };
            });
            total = Number(response.total_count) || 0;

            renderSummary(response);
            renderTop();

            if (rows.length) {
                renderTable();
                $('#loading-indicator').prop('hidden', true);
                $('#statistics-table-container').prop('hidden', false);
                $('#export-csv').prop('disabled', false);
            } else {
                $('#loading-indicator').removeClass('is-error').text('No frame types in this period.').prop('hidden', false);
            }
        }).fail(function(xhr, status) {
            if (status !== 'abort') {
                showError('Could not load the statistics. Please try again.');
            }
        }).always(function(xhr, status) {
            if (status !== 'abort') {
                $('#mx-ft').removeClass('is-loading');
                request = null;
            }
        });
    }

    function showError(text) {
        // fara cifrele perioadei anterioare langa chip-ul nou selectat
        rows = [];
        total = 0;
        $('#total-count, #distinct-count, #top-frametype, #date-start').text('-');
        $('#period-display').text(periods[currentPeriod] || currentPeriod);
        $('#category-stack').empty();
        $('#category-breakdown li').addClass('is-zero').find('.mx-gp-mix-bar span').css('width', '0%');
        $('#category-breakdown .mx-gp-mix-value').text('-');
        $('#category-breakdown .mx-gp-mix-share').text('');
        $('#statistics-tbody').empty();
        setState($('#loading-indicator'), text, true);
        setState($('#top-state'), text, true);
        $('#frametype-top').empty();
    }

    function exportCsv() {
        var lines = [['Frame type', 'ID', 'Category', 'Items', 'Share %']];
        $.each(rows.slice().sort(function(a, b) { return b.usage_count - a.usage_count; }), function(i, item) {
            lines.push([item.name, item.id, item.category, item.usage_count, share(item.usage_count)]);
        });
        var csv = $.map(lines, function(line) {
            return $.map(line, function(cell) {
                cell = String(cell);
                // Excel ar rula ca formula o celula care incepe cu = + - @
                if (/^[=+\-@\t\r]/.test(cell)) {
                    cell = "'" + cell;
                }
                return '"' + cell.replace(/"/g, '""') + '"';
            }).join(',');
        }).join('\r\n');
        var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'frame-type-statistics-' + currentPeriod + '-' + ($('#date-start').text() || 'export') + '.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(function() { URL.revokeObjectURL(link.href); }, 1000);
    }

    $('.mx-ft-period').on('click', function() {
        var $btn = $(this);
        currentPeriod = $btn.data('period');
        $('.mx-ft-period').removeClass('is-active').attr('aria-pressed', 'false');
        $btn.addClass('is-active').attr('aria-pressed', 'true');
        loadStatistics();
    });

    $('#refresh-stats').on('click', loadStatistics);
    $('#export-csv').on('click', exportCsv);

    $('#frametype-statistics-table').on('keydown', 'th.is-sortable', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    $('#frametype-statistics-table').on('click', 'th.is-sortable', function() {
        var key = $(this).data('key');
        if (key === sortKey) {
            sortDir = -sortDir;
        } else {
            sortKey = key;
            sortDir = $(this).data('type') === 'number' ? -1 : 1;
        }
        renderTable();
    });

    loadStatistics();
});
</script>
