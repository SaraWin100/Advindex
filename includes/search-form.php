<?php
$search_form_action = $search_form_action ?? '';
$search_name = $search_name ?? '';
$search_region = $search_region ?? '';
$search_field = $search_field ?? '';
$search_sticky_class = $search_sticky_class ?? 'search-sticky-bar';
?>
<div class="<?= htmlspecialchars($search_sticky_class, ENT_QUOTES, 'UTF-8') ?>">
    <form method="GET" action="<?= htmlspecialchars($search_form_action, ENT_QUOTES, 'UTF-8') ?>" class="advanced-search-box advindex-search-form">
        <div class="search-main-row">
            <div class="search-wrapper">
                <i data-lucide="search" class="search-icon"></i>
                <input type="text" name="search_name" class="search-input-main" placeholder="חפש עורך/דין באינדקס פוסטה..." value="<?= htmlspecialchars($search_name) ?>">
            </div>
            <button type="submit" class="btn-search-large btn-search-desktop">
                <svg class="search-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="31.4 31.4"></circle>
                </svg>
                <span class="search-btn-text">חפש</span>
            </button>
        </div>
        <div class="search-filters-row">
            <div class="filter-input-wrapper">
                <i data-lucide="map-pin" class="filter-icon"></i>
                <input type="text" name="search_region" class="filter-input" placeholder="אזור עיסוק (לדוג': תל אביב, צפון)" value="<?= htmlspecialchars($search_region) ?>">
            </div>
            <div class="filter-input-wrapper">
                <i data-lucide="briefcase" class="filter-icon"></i>
                <input type="text" name="search_field" class="filter-input" placeholder="תחום עיסוק (לדוג': פלילי, משפחה)" value="<?= htmlspecialchars($search_field) ?>">
            </div>
            <button type="submit" class="btn-search-large btn-search-mobile">
                <svg class="search-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="31.4 31.4"></circle>
                </svg>
                <span class="search-btn-text">חפש</span>
            </button>
            <button type="button" class="btn-clear">
                <i data-lucide="x-circle" style="width: 18px; height: 18px;"></i>
                נקה סינון
            </button>
        </div>
    </form>
</div>
