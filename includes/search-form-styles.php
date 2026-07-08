<?php
if (defined('ADVIDX_SEARCH_FORM_STYLES_PRINTED')) {
    return;
}
define('ADVIDX_SEARCH_FORM_STYLES_PRINTED', true);
?>
<style>
    .search-sticky-bar {
        position: sticky;
        top: 0;
        z-index: 90;
        margin-bottom: 32px;
    }

    .search-sticky-bar--below-nav {
        top: 72px;
    }

    .advanced-search-box {
        background: var(--bg-card, #ffffff);
        border-radius: 16px;
        border: 1px solid var(--border-color, #e2e8f0);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
        padding: 24px;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .search-main-row {
        display: flex;
        gap: 12px;
        width: 100%;
    }

    .search-wrapper {
        position: relative;
        flex: 1;
    }

    .search-icon {
        position: absolute;
        right: 16px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        width: 20px;
        height: 20px;
    }

    .search-input-main {
        width: 100%;
        padding: 16px 44px 16px 20px;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        font-size: 16px;
        font-weight: 500;
        transition: all 0.2s;
    }

    .search-input-main:focus {
        outline: none;
        border-color: #0A2A8E;
        box-shadow: 0 0 0 4px rgba(10, 42, 142, 0.1);
    }

    .search-filters-row {
        display: flex;
        gap: 12px;
        width: 100%;
        flex-wrap: wrap;
    }

    .filter-input-wrapper {
        flex: 1;
        min-width: 200px;
        position: relative;
    }

    .filter-input {
        width: 100%;
        padding: 14px 40px 14px 16px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        font-size: 15px;
        background: #f8fafc;
        transition: all 0.2s;
    }

    .filter-input:focus {
        outline: none;
        border-color: #0A2A8E;
        background: #fff;
    }

    .filter-icon {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        width: 16px;
        height: 16px;
    }

    .btn-search-large {
        background: #0A2A8E;
        color: #fff;
        border: none;
        padding: 0 40px;
        border-radius: 12px;
        font-weight: 700;
        font-size: 16px;
        cursor: pointer;
        transition: background 0.2s, opacity 0.2s;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 52px;
        font-family: inherit;
    }

    .btn-search-large:hover { background: #081f67; }

    .btn-search-large:disabled {
        opacity: 0.72;
        cursor: not-allowed;
    }

    .search-spinner {
        width: 18px;
        height: 18px;
        display: none;
        flex-shrink: 0;
        animation: search-spin 0.8s linear infinite;
    }

    .btn-search-large.is-loading .search-spinner {
        display: block;
    }

    .btn-search-mobile {
        display: none;
    }

    @keyframes search-spin {
        to { transform: rotate(360deg); }
    }

    .btn-clear {
        background: #fff;
        color: #64748b;
        border: 1px solid #e2e8f0;
        padding: 14px 20px;
        border-radius: 12px;
        font-weight: 600;
        font-size: 15px;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
        white-space: nowrap;
        cursor: pointer;
        font-family: inherit;
    }

    .btn-clear:hover {
        background: #f1f5f9;
        color: #0D0D0D;
    }

    @media (max-width: 768px) {
        .advanced-search-box {
            padding: 14px;
            gap: 12px;
        }

        .search-main-row,
        .search-filters-row {
            flex-direction: column;
        }

        .btn-search-desktop {
            display: none;
        }

        .btn-search-mobile {
            display: flex;
            width: 100%;
            min-height: 46px;
        }

        .btn-clear {
            width: 100%;
            justify-content: center;
            min-height: 46px;
        }

        .filter-input-wrapper {
            min-width: 0;
        }

        .search-sticky-bar--below-nav {
            top: 64px;
        }
    }
</style>
