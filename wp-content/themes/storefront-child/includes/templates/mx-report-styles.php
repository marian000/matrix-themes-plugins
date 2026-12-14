<?php
/**
 * Shared styles of the report pages in wp-admin (Groups Portfolio, Groups Portfolio SQM, Frame Type Statistics).
 * Everything is scoped to .mx-gp; the dealer notes modal stays on Bootstrap. Printed once per request.
 */
defined('ABSPATH') or die();

if (!empty($GLOBALS['mx_report_styles_printed'])) {
    return;
}
$GLOBALS['mx_report_styles_printed'] = true;
?>
<style>
    .mx-gp {
        --mx-border: #dcdcde;
        --mx-line: #f0f0f1;
        --mx-text: #1d2327;
        --mx-muted: #646970;
        --mx-faint: #a7aaad;
        --mx-accent: #2271b1;
        --mx-accent-soft: #f0f6fc;
        color: var(--mx-text);
        max-width: 100%;
    }

    .mx-gp .mx-gp-title {
        font-size: 23px;
        font-weight: 600;
        line-height: 1.3;
        margin: 0;
        padding: 0;
    }

    .mx-gp-subtitle {
        margin: 4px 0 0;
        color: var(--mx-muted);
        font-size: 13px;
    }

    .mx-gp-head {
        margin: 8px 0 20px;
    }

    .mx-gp-card {
        background: #fff;
        border: 1px solid var(--mx-border);
        border-radius: 10px;
        box-shadow: 0 1px 2px rgba(0, 0, 0, .04);
        margin-bottom: 20px;
    }

    .mx-gp-card-head {
        display: flex;
        align-items: baseline;
        flex-wrap: wrap;
        gap: 4px 12px;
        padding: 14px 20px;
        border-bottom: 1px solid var(--mx-line);
    }

    .mx-gp .mx-gp-card-head h2 {
        margin: 0;
        padding: 0;
        font-size: 15px;
        font-weight: 600;
        color: var(--mx-text);
    }

    .mx-gp-card-head > span {
        color: var(--mx-muted);
        font-size: 13px;
    }

    .mx-gp-card-body {
        padding: 16px 20px 20px;
    }

    /* filtre */
    .mx-gp-presets {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 16px;
    }

    .mx-gp-preset {
        padding: 4px 12px;
        border: 1px solid var(--mx-border);
        border-radius: 999px;
        background: #fff;
        color: var(--mx-muted);
        font-size: 12px;
        font-weight: 500;
        line-height: 1.6;
        cursor: pointer;
    }

    .mx-gp-preset:hover {
        border-color: var(--mx-accent);
        color: var(--mx-accent);
    }

    .mx-gp-preset.is-active {
        background: var(--mx-accent);
        border-color: var(--mx-accent);
        color: #fff;
    }

    .mx-gp .form-label {
        font-size: 11px;
        font-weight: 600;
        color: var(--mx-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
        margin-bottom: 4px;
    }

    .mx-gp .form-select {
        font-size: 13px;
        border-color: var(--mx-border);
        border-radius: 6px;
        min-height: 36px;
        max-width: none;
    }

    /* campurile filtrului: grila proprie, ca anii si butonul sa nu se inghesuie */
    .mx-gp .mx-gp-fields {
        display: grid;
        grid-template-columns: minmax(180px, 2fr) repeat(4, minmax(110px, 1fr)) minmax(140px, auto);
        align-items: end;
        gap: 12px;
        margin: 0;
    }

    .mx-gp .mx-gp-fields > * {
        width: auto;
        max-width: none;
        margin: 0;
        padding: 0;
    }

    @media (max-width: 1100px) {
        .mx-gp .mx-gp-fields {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .mx-gp .mx-gp-fields > :first-child {
            grid-column: 1 / -1;
        }
    }

    .mx-gp-button {
        width: 100%;
        min-height: 36px;
        border: 0;
        border-radius: 6px;
        background: var(--mx-accent);
        color: #fff;
        font-weight: 600;
        cursor: pointer;
    }

    .mx-gp-button:hover,
    .mx-gp-button:focus {
        background: #135e96;
    }

    /* rezumat */
    .mx-gp-summary {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr);
        align-items: start;
        gap: 20px;
        margin-bottom: 20px;
    }

    .mx-gp-summary .mx-gp-card {
        margin-bottom: 0;
    }

    .mx-gp-kpis {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        margin: 0;
    }

    .mx-gp-kpi {
        padding: 16px 20px;
        border-left: 1px solid var(--mx-line);
        border-top: 1px solid var(--mx-line);
    }

    .mx-gp-kpi:nth-child(odd) {
        border-left: 0;
    }

    .mx-gp-kpi:nth-child(-n+2) {
        border-top: 0;
    }

    .mx-gp-kpi-label {
        font-size: 11px;
        font-weight: 600;
        color: var(--mx-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
        margin-bottom: 6px;
    }

    .mx-gp-kpi-value {
        font-size: 22px;
        font-weight: 600;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    .mx-gp-kpi-value small {
        font-size: 13px;
        font-weight: 500;
        color: var(--mx-muted);
    }

    .mx-gp-kpi.is-key .mx-gp-kpi-value {
        color: var(--mx-accent);
    }

    .mx-gp-mix {
        list-style: none;
        margin: 0;
        padding: 12px 20px 16px;
    }

    .mx-gp-mix li {
        display: grid;
        grid-template-columns: 110px minmax(0, 1fr) 90px 48px;
        align-items: center;
        gap: 12px;
        padding: 4px 0;
        font-size: 13px;
    }

    .mx-gp-mix-bar {
        height: 8px;
        border-radius: 4px;
        background: var(--mx-line);
        overflow: hidden;
    }

    .mx-gp-mix-bar span {
        display: block;
        height: 100%;
        border-radius: 4px;
        background: var(--mx-accent);
    }

    .mx-gp-mix-value,
    .mx-gp-mix-share {
        text-align: right;
        font-variant-numeric: tabular-nums;
    }

    .mx-gp-mix-share {
        color: var(--mx-muted);
    }

    .mx-gp-mix li.is-zero {
        color: var(--mx-faint);
    }

    /* tabel */
    .mx-gp-table-wrap {
        overflow: auto;
        max-height: calc(100vh - 140px);
        border-radius: 0 0 10px 10px;
    }

    .mx-gp-table {
        border-collapse: separate;
        border-spacing: 0;
        width: max-content;
        min-width: 100%;
        margin: 0;
        font-size: 13px;
    }

    .mx-gp-table th,
    .mx-gp-table td {
        padding: 7px 12px;
        border: 0;
        border-bottom: 1px solid var(--mx-line);
        background: #fff;
        white-space: nowrap;
    }

    .mx-gp-table thead th {
        position: sticky;
        z-index: 2;
        background: #f6f7f7;
        color: var(--mx-muted);
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .04em;
        border-bottom: 1px solid var(--mx-border);
    }

    .mx-gp-table thead tr:first-child th {
        top: 0;
        height: 34px;
    }

    .mx-gp-table thead tr:nth-child(2) th {
        top: 34px;
        font-size: 10px;
    }

    .mx-gp-table thead th.mx-gp-group {
        text-align: center;
        color: var(--mx-text);
        border-left: 1px solid var(--mx-border);
    }

    .mx-gp-table .mx-gp-num {
        text-align: right;
        font-variant-numeric: tabular-nums;
    }

    .mx-gp-table .mx-gp-start {
        border-left: 1px solid var(--mx-border);
    }

    .mx-gp-table td.mx-gp-rate {
        color: var(--mx-muted);
    }

    .mx-gp-table td.is-zero {
        color: #c3c4c7;
    }

    .mx-gp-table td.mx-gp-total {
        font-weight: 600;
        color: var(--mx-text);
    }

    /* coloanele Nr si Dealer raman vizibile la scroll orizontal */
    .mx-gp-table .mx-gp-col-nr {
        position: sticky;
        left: 0;
        z-index: 1;
        width: 48px;
        min-width: 48px;
        max-width: 48px;
        color: var(--mx-faint);
        text-align: right;
    }

    .mx-gp-table .mx-gp-col-dealer {
        position: sticky;
        left: 48px;
        z-index: 1;
        min-width: 220px;
        box-shadow: inset -1px 0 0 var(--mx-border);
    }

    .mx-gp-table thead .mx-gp-col-nr,
    .mx-gp-table thead .mx-gp-col-dealer {
        z-index: 3;
    }

    .mx-gp-table tbody tr:hover td {
        background: var(--mx-accent-soft);
    }

    .mx-gp-table tbody tr.is-empty td {
        color: var(--mx-faint);
    }

    .mx-gp-dealer {
        padding: 0;
        border: 0;
        background: none;
        color: var(--mx-accent);
        font-weight: 500;
        text-align: left;
        cursor: pointer;
    }

    .mx-gp-dealer:hover,
    .mx-gp-dealer:focus {
        color: #135e96;
        text-decoration: underline;
    }

    .mx-gp-table tbody tr.is-empty .mx-gp-dealer {
        color: var(--mx-muted);
    }

    .mx-gp-table tfoot td {
        position: sticky;
        bottom: 0;
        z-index: 1;
        background: #f6f7f7;
        border-top: 1px solid var(--mx-border);
        border-bottom: 0;
        font-weight: 600;
        color: var(--mx-text);
    }

    .mx-gp-table tfoot .mx-gp-col-nr,
    .mx-gp-table tfoot .mx-gp-col-dealer {
        z-index: 3;
    }

    .mx-gp-empty {
        padding: 32px 20px;
        text-align: center;
        color: var(--mx-muted);
    }

    /* note dealer (modal) */
    .user-message {
        border-left: 3px solid var(--mx-accent, #2271b1);
        background: #f6f7f7;
        padding: 10px 14px;
        margin-bottom: 8px;
        border-radius: 0 6px 6px 0;
        font-size: 13px;
        color: #3c434a;
    }

    @media (max-width: 1280px) {
        .mx-gp-summary {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 782px) {
        .mx-gp-mix li {
            grid-template-columns: 90px minmax(0, 1fr) 80px;
        }

        .mx-gp-mix-share {
            display: none;
        }
    }
    /* Groups Portfolio SQM: campul Company (select multiplu) e mai lat */
    .mx-gp .mx-gp-fields.is-sqm {
        grid-template-columns: minmax(160px, 1.4fr) minmax(220px, 2fr) repeat(4, minmax(100px, 1fr)) minmax(140px, auto);
        align-items: start;
    }

    .mx-gp .mx-gp-label-spacer {
        display: inline-block;
        visibility: hidden;
    }

    .mx-gp select[multiple].form-select {
        min-height: 92px;
        padding-right: 8px;
        background-image: none;
    }

    .mx-gp-hint {
        display: block;
        margin-top: 4px;
        color: var(--mx-muted);
        font-size: 11px;
    }

    @media (max-width: 1100px) {
        .mx-gp .mx-gp-fields.is-sqm > :nth-child(2) {
            grid-column: 1 / -1;
        }
    }

    /* bara de unelte: perioada + actiuni */
    .mx-gp-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .mx-gp-toolbar .mx-gp-presets {
        margin: 0;
    }

    .mx-gp-ghost {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 30px;
        padding: 0 12px;
        border: 1px solid var(--mx-border);
        border-radius: 6px;
        background: #fff;
        color: var(--mx-text);
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
    }

    .mx-gp-ghost:hover,
    .mx-gp-ghost:focus {
        border-color: var(--mx-accent);
        color: var(--mx-accent);
    }

    .mx-gp-ghost[disabled] {
        opacity: .5;
        cursor: default;
    }

    .mx-gp-ghost .dashicons {
        width: 16px;
        height: 16px;
        font-size: 16px;
    }

    .mx-gp-card-head .mx-gp-ghost {
        margin-left: auto;
    }

    /* culori categorii (Frame Type Statistics) */
    .mx-gp [data-cat="Basswood"] { --mx-cat: #2271b1; }
    .mx-gp [data-cat="PVC"] { --mx-cat: #8c5fc1; }
    .mx-gp [data-cat="Aluminium"] { --mx-cat: #2e8540; }
    .mx-gp [data-cat="Track"] { --mx-cat: #d97706; }
    .mx-gp [data-cat="Special"] { --mx-cat: #c2185b; }
    .mx-gp [data-cat="Unknown"] { --mx-cat: #8c8f94; }

    .mx-gp-mix li[data-cat] .mx-gp-mix-bar span,
    .mx-gp-stack span[data-cat] {
        background: var(--mx-cat, var(--mx-accent));
    }

    .mx-gp-stack {
        display: flex;
        height: 10px;
        margin: 16px 20px 4px;
        border-radius: 5px;
        background: var(--mx-line);
        overflow: hidden;
    }

    .mx-gp-stack span {
        display: block;
        height: 100%;
    }

    .mx-gp-cat {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-weight: 500;
    }

    .mx-gp-cat::before {
        content: "";
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--mx-cat, var(--mx-faint));
    }

    .mx-gp-mix.is-wide li {
        grid-template-columns: 140px minmax(0, 1fr) 70px 48px;
    }

    /* coloane sortabile */
    .mx-gp-table th.is-sortable {
        cursor: pointer;
        user-select: none;
    }

    .mx-gp-table th.is-sortable:focus-visible {
        outline: 2px solid var(--mx-accent);
        outline-offset: -2px;
    }

    .mx-gp-table th.is-sortable:hover {
        color: var(--mx-text);
    }

    .mx-gp-table th.is-sortable::after {
        content: "\2195";
        margin-left: 4px;
        opacity: .35;
    }

    .mx-gp-table th[aria-sort="ascending"]::after {
        content: "\2191";
        opacity: 1;
    }

    .mx-gp-table th[aria-sort="descending"]::after {
        content: "\2193";
        opacity: 1;
    }

    .mx-gp-table td.mx-gp-muted {
        color: var(--mx-muted);
    }

    /* stari: incarcare, eroare */
    .mx-gp [hidden] {
        display: none !important;
    }

    .mx-gp-state {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 32px 20px;
        color: var(--mx-muted);
    }

    .mx-gp-state .spinner {
        float: none;
        margin: 0;
    }

    .mx-gp-state.is-error {
        color: #b32d2e;
    }

    .mx-gp.is-loading .mx-gp-kpi-value,
    .mx-gp.is-loading .mx-gp-mix {
        opacity: .45;
    }

    .mx-gp-two {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        align-items: start;
        gap: 20px;
        margin-bottom: 20px;
    }

    .mx-gp-two .mx-gp-card {
        margin-bottom: 0;
    }

    @media (max-width: 1280px) {
        .mx-gp-two {
            grid-template-columns: 1fr;
        }
    }
</style>
