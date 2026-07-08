<?php
// === הגדרות התחברות למסד הנתונים ===
$host = 'localhost';
$db   = 'AdvIndex';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("שגיאת התחברות למסד הנתונים: " . $e->getMessage());
}

// === הגדרות חיפוש ועמודים ===
$search_name = trim($_GET['search_name'] ?? '');
$search_region = trim($_GET['search_region'] ?? '');
$search_field = trim($_GET['search_field'] ?? '');
$region_group = trim($_GET['region_group'] ?? '');
$region_city = trim($_GET['region_city'] ?? '');
$dashboard_filter = trim($_GET['dashboard_filter'] ?? 'all');

if (!in_array($dashboard_filter, ['all', 'occupation', 'about'], true)) {
    $dashboard_filter = 'all';
}

$regionDefinitions = [
    'אזור המרכז' => ['מרכז', 'תל אביב', 'גוש דן', 'מרכז הארץ'],
    'ירושלים והסביבה' => ['ירושלים', 'מבשרת', 'בית שמש', 'מטה יהודה'],
    'אזור השפלה והסביבה' => ['שפלה', 'רחובות', 'ראשון לציון', 'נס ציונה', 'רמלה', 'לוד', 'מודיעין'],
    'אזור הדרום' => ['דרום', 'באר שבע', 'אשדוד', 'אשקלון', 'אילת', 'נגב'],
    'אזור הצפון' => ['צפון', 'חיפה', 'גליל', 'עמקים', 'טבריה', 'עכו', 'נצרת', 'קריות'],
    'אזור השרון והסביבה' => ['שרון', 'נתניה', 'כפר סבא', 'רעננה', 'הרצליה', 'הוד השרון'],
];

if ($region_group !== '' && !isset($regionDefinitions[$region_group])) {
    $region_group = '';
    $region_city = '';
}

if ($region_group === '') {
    $region_city = '';
}

$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 50; 
$offset = ($page - 1) * $limit;

// === בניית השאילתה עם או בלי חיפוש ===
$whereConditions = [];
$params = [];

if ($search_name) {
    $whereConditions[] = "(name_he LIKE :name1 OR full_name_he LIKE :name2 OR full_name_en LIKE :name3)";
    $params[':name1'] = "%$search_name%";
    $params[':name2'] = "%$search_name%";
    $params[':name3'] = "%$search_name%";
}

if ($search_region) {
    $whereConditions[] = "(district LIKE :region1 OR settlement LIKE :region2)";
    $params[':region1'] = "%$search_region%";
    $params[':region2'] = "%$search_region%";
}

if ($search_field) {
    $whereConditions[] = "(field LIKE :field1 OR Occupation LIKE :field2)";
    $params[':field1'] = "%$search_field%";
    $params[':field2'] = "%$search_field%";
}

if ($region_group !== '') {
    $regionKeywordConditions = [];
    foreach ($regionDefinitions[$region_group] as $idx => $keyword) {
        $districtParam = ":rgd{$idx}";
        $settlementParam = ":rgs{$idx}";
        $regionKeywordConditions[] = "district LIKE {$districtParam}";
        $regionKeywordConditions[] = "settlement LIKE {$settlementParam}";
        $params[$districtParam] = "%{$keyword}%";
        $params[$settlementParam] = "%{$keyword}%";
    }
    if (!empty($regionKeywordConditions)) {
        $whereConditions[] = "(" . implode(" OR ", $regionKeywordConditions) . ")";
    }
}

if ($region_city !== '') {
    $whereConditions[] = "settlement LIKE :region_city";
    $params[':region_city'] = "%{$region_city}%";
}

if ($dashboard_filter === 'occupation') {
    $whereConditions[] = "Occupation IS NOT NULL AND Occupation != ''";
} elseif ($dashboard_filter === 'about') {
    $whereConditions[] = "about IS NOT NULL AND about != ''";
}

$whereClause = "";
if (!empty($whereConditions)) {
    $whereClause = "WHERE " . implode(" AND ", $whereConditions);
}

// === שליפת סטטיסטיקות למערכת הדשבורד ===
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM lawyers $whereClause");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));

$totalRowsDashboard = (int)$pdo->query("SELECT COUNT(*) FROM lawyers")->fetchColumn();
$processedRowsDashboard = (int)$pdo->query("SELECT COUNT(*) FROM lawyers WHERE Occupation IS NOT NULL AND Occupation != ''")->fetchColumn();
$aboutRowsDashboard = (int)$pdo->query("SELECT COUNT(*) FROM lawyers WHERE about IS NOT NULL AND about != ''")->fetchColumn();

// === שליפת הנתונים בפועל ===
$query = "SELECT id, name_he, cert_date, district, settlement, field, Occupation, about, picURL, languages, email, mobile, phone, phone_alt, fax 
          FROM lawyers 
          $whereClause 
          ORDER BY id ASC 
          LIMIT $limit OFFSET $offset";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$lawyers = $stmt->fetchAll();

// === שליפת תחומי עיסוק עם ספירה מתוך כל המאגר ===
$practiceAreas = [];
$areaStmt = $pdo->query("SELECT field FROM lawyers WHERE field IS NOT NULL AND field != ''");
while ($areaRow = $areaStmt->fetch()) {
    $rawAreas = explode(',', (string)$areaRow['field']);
    foreach ($rawAreas as $areaName) {
        $cleanArea = trim(preg_replace('/\s+/u', ' ', $areaName));
        if ($cleanArea === '') {
            continue;
        }
        if (!isset($practiceAreas[$cleanArea])) {
            $practiceAreas[$cleanArea] = 0;
        }
        $practiceAreas[$cleanArea]++;
    }
}
arsort($practiceAreas);

// === בניית רשימת ערים לפי אזור ===
$regionCities = [];
foreach ($regionDefinitions as $regionName => $_keywords) {
    $regionCities[$regionName] = [];
}

$containsText = static function (string $haystack, string $needle): bool {
    if (function_exists('mb_stripos')) {
        return mb_stripos($haystack, $needle) !== false;
    }
    return strpos($haystack, $needle) !== false;
};

$regionDataStmt = $pdo->query("SELECT district, settlement FROM lawyers");
while ($regionDataRow = $regionDataStmt->fetch()) {
    $district = trim((string)($regionDataRow['district'] ?? ''));
    $settlement = trim((string)($regionDataRow['settlement'] ?? ''));
    $regionText = $district . ' ' . $settlement;
    if ($regionText === '') {
        continue;
    }

    foreach ($regionDefinitions as $regionName => $keywords) {
        $isInRegion = false;
        foreach ($keywords as $keyword) {
            if ($containsText($regionText, $keyword)) {
                $isInRegion = true;
                break;
            }
        }
        if (!$isInRegion) {
            continue;
        }

        if ($settlement !== '') {
            if (!isset($regionCities[$regionName][$settlement])) {
                $regionCities[$regionName][$settlement] = 0;
            }
            $regionCities[$regionName][$settlement]++;
        }
    }
}

foreach ($regionCities as &$citiesByRegion) {
    arsort($citiesByRegion);
}
unset($citiesByRegion);

$activeFilters = [];
if ($search_name !== '') $activeFilters['search_name'] = $search_name;
if ($search_region !== '') $activeFilters['search_region'] = $search_region;
if ($search_field !== '') $activeFilters['search_field'] = $search_field;
if ($region_group !== '') $activeFilters['region_group'] = $region_group;
if ($region_city !== '') $activeFilters['region_city'] = $region_city;
if ($dashboard_filter !== 'all') $activeFilters['dashboard_filter'] = $dashboard_filter;

$buildFilterUrl = static function (array $set = [], array $unsetKeys = ['page']) use ($activeFilters): string {
    $query = $activeFilters;
    foreach ($unsetKeys as $key) {
        unset($query[$key]);
    }
    foreach ($set as $key => $value) {
        if ($value === null || $value === '') {
            unset($query[$key]);
            continue;
        }
        $query[$key] = $value;
    }
    if (empty($query)) {
        return 'index.php';
    }
    return '?' . http_build_query($query);
};

$buildDashboardUrl = static function (string $filter): string {
    if ($filter === 'all') {
        return 'index.php?dashboard_filter=all';
    }
    return 'index.php?dashboard_filter=' . urlencode($filter);
};
?>
<!DOCTYPE html>
<html lang="he" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>AdvIndex | מערכת ניהול AI</title>
    <!-- פונט מודרני מבית גוגל -->
    <link href="https://fonts.googleapis.com/css2?family=Assistant:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- אייקונים מודרניים -->
    <script src="https://unpkg.com/lucide@latest"></script>
    
    <style>
        :root {
            --bg-app: #f3f5f9;
            --bg-card: #ffffff;
            --primary: #0A2A8E;
            --primary-hover: #081f67;
            --secondary: #AD1F23;
            --success: #0A2A8E;
            --warning: #AD1F23;
            --text-dark: #0D0D0D;
            --text-gray: #64748b;
            --text-light: #94a3b8;
            --border-color: #e2e8f0;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --radius-md: 12px;
            --radius-lg: 16px;
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Assistant', sans-serif;
        }
        
        body {
            background-color: var(--bg-app);
            color: var(--text-dark);
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* --- Navbar --- */
        .navbar {
            background-color: var(--bg-card);
            border-bottom: 1px solid var(--border-color);
            padding: 0 32px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-sm);
        }

        .nav-right-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 800;
            font-size: 22px;
            color: var(--primary);
            letter-spacing: -0.5px;
            text-decoration: none;
            transition: color 0.2s;
        }

        .brand:hover {
            color: var(--primary-hover);
        }

        .mobile-menu-toggle {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            border: 1px solid #dbe1ea;
            background: #ffffff;
            color: #334155;
            display: none;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .mobile-menu-toggle:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .brand-icon {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 8px;
            border-radius: 8px;
            display: flex;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 600;
            font-size: 15px;
        }
        
        .avatar {
            width: 40px;
            height: 40px;
            background-color: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        /* --- Main Content --- */
        .main-content {
            padding: 32px;
            flex: 1;
            max-width: 1600px;
            margin: 0 auto;
            width: 100%;
        }

        /* --- Stats Dashboard --- */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }

        .stat-card {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            padding: 24px;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
            display: flex;
            align-items: center;
            gap: 20px;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .stat-card-link {
            text-decoration: none;
            color: inherit;
            display: block;
        }

        .stat-card.active {
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(10, 42, 142, 0.15);
        }

        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stat-icon.total { background: #e8eeff; color: #0A2A8E; }
        .stat-icon.ai-occ { background: #ffe8e9; color: #AD1F23; }
        .stat-icon.ai-about { background: #ececec; color: #0D0D0D; }

        .stat-info h3 {
            font-size: 14px;
            color: var(--text-gray);
            font-weight: 600;
            margin-bottom: 4px;
        }

        .stat-info p {
            font-size: 28px;
            font-weight: 800;
            color: var(--text-dark);
            line-height: 1;
        }

        /* --- Advanced Search Box (Posta style) --- */
        .search-sticky-bar {
            position: sticky;
            top: 72px;
            z-index: 90;
            margin-bottom: 32px;
        }

        .advanced-search-box {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-md);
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
            color: var(--text-light);
            width: 20px;
            height: 20px;
        }

        .search-input-main {
            width: 100%;
            padding: 16px 44px 16px 20px;
            border: 2px solid var(--border-color);
            border-radius: var(--radius-md);
            font-size: 16px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .search-input-main:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(67, 56, 202, 0.1);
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
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            font-size: 15px;
            background: #f8fafc;
            transition: all 0.2s;
        }
        
        .filter-input:focus {
            outline: none;
            border-color: var(--primary);
            background: white;
        }

        .filter-icon {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            width: 16px;
            height: 16px;
        }

        .btn-search-large {
            background: var(--primary);
            color: white;
            border: none;
            padding: 0 40px;
            border-radius: var(--radius-md);
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: background 0.2s, opacity 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 52px;
        }

        .btn-search-large:hover { background: var(--primary-hover); }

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
            background: white;
            color: var(--text-gray);
            border: 1px solid var(--border-color);
            padding: 14px 20px;
            border-radius: var(--radius-md);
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
        .btn-clear:hover { background: #f1f5f9; color: var(--text-dark); }

        /* --- Data Table --- */
        .data-card {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        .content-layout {
            display: flex;
            align-items: flex-start;
            gap: 24px;
        }

        .practice-sidebar {
            width: 290px;
            flex-shrink: 0;
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-md);
            overflow: hidden;
            position: sticky;
            top: 88px;
            max-height: calc(100vh - 120px);
            display: flex;
            flex-direction: column;
        }

        .sidebar-mobile-header {
            display: none;
            align-items: center;
            justify-content: space-between;
            padding: 12px 14px;
            border-bottom: 1px solid var(--border-color);
            background: #ffffff;
        }

        .sidebar-mobile-header h4 {
            margin: 0;
            font-size: 15px;
            color: #0f172a;
        }

        .sidebar-close-btn {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            border: 1px solid #dbe1ea;
            background: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: #334155;
        }

        .mobile-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.38);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.2s ease;
            z-index: 140;
        }

        .practice-sidebar-header {
            padding: 16px 18px;
            border-bottom: 1px solid var(--border-color);
            background: #f8fafc;
        }

        .practice-sidebar-header h3 {
            margin: 0;
            font-size: 16px;
            color: var(--text-dark);
        }

        .practice-list {
            padding: 8px;
            overflow-y: auto;
        }

        .practice-areas-list {
            max-height: 340px;
            overflow-y: auto;
            padding-left: 2px;
        }

        .sidebar-section-title {
            font-size: 13px;
            color: #64748b;
            font-weight: 800;
            padding: 8px 6px 10px;
        }

        .sidebar-divider {
            height: 1px;
            background: #e2e8f0;
            margin: 14px 4px;
        }

        .practice-item {
            display: block;
            text-decoration: none;
            border: 1px solid #f1f5f9;
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 8px;
            color: var(--text-dark);
            transition: all 0.2s ease;
            background: #ffffff;
        }

        .practice-item:hover {
            border-color: #fdba74;
            background: #fff7ed;
        }

        .practice-item.active {
            border-color: #ea580c;
            background: #fff7ed;
            box-shadow: inset 0 0 0 1px #ea580c;
        }

        .practice-name {
            display: block;
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
        }

        .practice-count {
            display: block;
            margin-top: 2px;
            font-size: 13px;
            color: #64748b;
            font-weight: 600;
        }

        .region-filter {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            margin-bottom: 8px;
            background: #ffffff;
            overflow: hidden;
        }

        .region-filter summary {
            list-style: none;
            cursor: pointer;
            padding: 10px 12px;
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .region-filter summary::-webkit-details-marker {
            display: none;
        }

        .region-filter summary:hover {
            background: #f8fafc;
        }

        .region-filter.active {
            border-color: #ea580c;
            box-shadow: inset 0 0 0 1px #ea580c;
            background: #fff7ed;
        }

        .region-cities {
            padding: 0 8px 8px;
            border-top: 1px solid #f1f5f9;
            background: #ffffff;
        }

        .region-city-link {
            display: block;
            text-decoration: none;
            color: #1f2937;
            font-size: 13px;
            font-weight: 600;
            border-radius: 8px;
            padding: 8px 10px;
            margin-top: 6px;
            border: 1px solid transparent;
            transition: all 0.2s ease;
        }

        .region-city-link:hover {
            background: #fff7ed;
            border-color: #fed7aa;
        }

        .region-city-link.active {
            background: #fff7ed;
            border-color: #fb923c;
            color: #9a3412;
        }

        .region-summary-count {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: right;
        }

        th {
            background: #f8fafc;
            padding: 16px 24px;
            font-size: 14px;
            font-weight: 700;
            color: var(--text-gray);
            border-bottom: 1px solid var(--border-color);
            white-space: nowrap;
        }

        td {
            padding: 24px;
            border-bottom: 1px solid var(--border-color);
            vertical-align: top;
            color: var(--text-dark);
            font-size: 15px;
        }

        tr:last-child td { border-bottom: none; }
        tr:hover td { background-color: #f8fafc; }

        .lawyer-profile {
            display: flex;
            align-items: flex-start;
            gap: 16px;
        }

        .lawyer-avatar {
            width: 66px;
            height: 66px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 50%;
            flex-shrink: 0;
            overflow: hidden;
        }

        .lawyer-avatar img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
            display: block;
        }

        .lawyer-details h4 {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 4px;
        }

        .lawyer-header-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
        }

        .lawyer-name-link {
            display: inline-block;
            color: var(--primary);
            font-size: 18px;
            font-weight: 700;
            text-decoration: none;
        }

        .lawyer-name-link:hover {
            color: var(--primary-hover);
            text-decoration: underline;
        }

        .lawyer-meta {
            display: flex;
            align-items: center;
            gap: 6px;
            color: var(--text-gray);
            font-size: 14px;
            margin-bottom: 8px;
        }

        .meta-icon { width: 14px; height: 14px; }

        .tags-wrapper {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }

        .contact-actions {
            display: flex;
            flex-direction: column;
            gap: 7px;
            justify-content: flex-start;
            width: 230px;
            margin-bottom: 10px;
        }

        .contact-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 8px;
            border: 1px solid #0A2A8E;
            background: #ffffff;
            color: #0D0D0D;
            padding: 8px 14px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.25;
            transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
        }

        .contact-btn:hover {
            background: #0A2A8E;
            color: #ffffff;
            transform: translateY(-1px);
        }

        .contact-btn i {
            width: 12px;
            height: 12px;
            color: #64748b;
            stroke-width: 1.7;
            transition: color 0.2s ease;
        }

        .contact-btn:hover i {
            color: #ffffff;
        }

        .contact-btn-primary {
            background: #AD1F23;
            border-color: #AD1F23;
            color: #ffffff;
        }

        .contact-btn-primary:hover {
            background: #8e161a;
            border-color: #8e161a;
        }

        .contact-btn-primary i {
            color: #ffffff;
        }

        .contact-btn-disabled,
        .contact-btn-disabled:hover {
            background: #f8fafc;
            color: #94a3b8;
            border-color: #e2e8f0;
            transform: none;
            cursor: not-allowed;
        }

        .contact-btn-disabled i,
        .contact-btn-disabled:hover i {
            color: #cbd5e1;
        }

        .badge {
            background: #f1f5f9;
            color: #475569;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #e2e8f0;
        }

        .ai-content-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            position: relative;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
            line-height: 1.7;
        }

        .ai-content-box.about {
            border-top: 4px solid var(--success);
            background: linear-gradient(to bottom, #f0fdf4 0%, #ffffff 20px);
        }

        .ai-content-box.occupation {
            border-top: 4px solid var(--secondary);
            background: linear-gradient(to bottom, #f0f9ff 0%, #ffffff 20px);
        }

        .ai-header {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            font-weight: 700;
            font-size: 14px;
        }

        .ai-header.about-color { color: #059669; }
        .ai-header.occ-color { color: #0284c7; }

        .ai-text {
            color: #334155;
            font-size: 15px;
        }

        .empty-state {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px;
            color: var(--text-light);
            text-align: center;
            background: #f8fafc;
            border-radius: 12px;
            border: 1px dashed #cbd5e1;
        }
        
        .empty-state i { margin-bottom: 12px; opacity: 0.5; }

        /* --- Pagination --- */
        .pagination-container {
            padding: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: white;
            border-top: 1px solid var(--border-color);
        }

        .page-stats {
            color: var(--text-gray);
            font-weight: 500;
        }

        .pagination-nav {
            display: flex;
            gap: 8px;
        }

        .page-item {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            font-weight: 600;
            color: var(--text-gray);
            text-decoration: none;
            transition: all 0.2s;
            border: 1px solid transparent;
        }

        .page-item:hover {
            background: #f1f5f9;
            color: var(--text-dark);
        }

        .page-item.active {
            background: var(--primary);
            color: white;
            box-shadow: 0 4px 6px rgba(67, 56, 202, 0.2);
        }

        .page-item.disabled {
            opacity: 0.5;
            pointer-events: none;
        }

        /* --- Mobile Responsive --- */
        @media (max-width: 1024px) {
            .main-content { padding: 16px; }
            .controls-bar { flex-direction: column; align-items: stretch; }
            .search-wrapper { max-width: 100%; }
            .search-form-group { display: flex; gap: 12px; }
            .navbar {
                padding: 0 14px;
                height: 64px;
            }

            .brand {
                font-size: 18px;
                gap: 8px;
            }

            .brand-icon {
                padding: 6px;
                border-radius: 7px;
            }

            .user-profile {
                display: none;
            }

            .mobile-menu-toggle {
                display: inline-flex;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 14px;
                margin-bottom: 18px;
            }

            .stat-card {
                padding: 16px;
                border-radius: 14px;
            }

            .search-sticky-bar {
                top: 64px;
                margin-bottom: 18px;
            }

            .advanced-search-box {
                padding: 14px;
                gap: 12px;
            }

            .search-main-row {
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

            .search-filters-row {
                flex-direction: column;
                gap: 10px;
            }

            .filter-input-wrapper {
                min-width: 0;
            }

            .btn-clear {
                width: 100%;
                justify-content: center;
            }

            .content-layout { display: block; }
            .practice-sidebar {
                position: fixed;
                top: 0;
                right: 0;
                width: min(86vw, 360px);
                height: 100vh;
                max-height: none;
                border-radius: 0;
                z-index: 150;
                transform: translateX(100%);
                transition: transform 0.24s ease;
                box-shadow: -8px 0 28px rgba(15, 23, 42, 0.18);
            }

            .practice-areas-list {
                max-height: 36vh;
            }

            body.filters-open .practice-sidebar {
                transform: translateX(0);
            }

            .sidebar-mobile-header {
                display: flex;
            }

            body.filters-open {
                overflow: hidden;
            }

            body.filters-open .mobile-overlay {
                opacity: 1;
                pointer-events: auto;
            }
            
            table, thead, tbody, th, td, tr { display: block; }
            thead tr { display: none; }
            
            tr {
                margin-bottom: 16px;
                border: 1px solid var(--border-color);
                border-radius: var(--radius-lg);
                background: white;
                box-shadow: var(--shadow-sm);
            }
            
            td {
                border-bottom: 1px solid #f1f5f9;
                padding: 14px;
            }
            td:last-child { border-bottom: none; }
            
            .col-ai { padding-top: 0; }

            .lawyer-header-row {
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
            }

            .contact-actions {
                justify-content: flex-start;
                width: 100%;
                margin-bottom: 6px;
            }

            .data-card {
                border-radius: 14px;
            }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar">
    <a href="index.php" class="brand">
        <div class="brand-icon">
            <i data-lucide="scale"></i>
        </div>
        AdvIndex AI
    </a>
    <div class="nav-right-group">
        <button type="button" class="mobile-menu-toggle" data-toggle-filters aria-label="פתח תפריט סינונים">
            <i data-lucide="menu"></i>
        </button>
        <div class="user-profile">
            <span>מנהל מערכת</span>
            <div class="avatar">מ</div>
        </div>
    </div>
</nav>
<div class="mobile-overlay" data-close-filters></div>

<div class="main-content">

    <!-- Stats Dashboard -->
    <div class="stats-grid">
        <a href="<?= htmlspecialchars($buildDashboardUrl('all')) ?>" class="stat-card-link">
            <div class="stat-card <?= $dashboard_filter === 'all' ? 'active' : '' ?>">
                <div class="stat-icon total">
                    <i data-lucide="users" style="width: 28px; height: 28px;"></i>
                </div>
                <div class="stat-info">
                    <h3>סה"כ עורכי דין במסד</h3>
                    <p><?= number_format($totalRowsDashboard) ?></p>
                </div>
            </div>
        </a>
        <a href="<?= htmlspecialchars($buildDashboardUrl('occupation')) ?>" class="stat-card-link">
            <div class="stat-card <?= $dashboard_filter === 'occupation' ? 'active' : '' ?>">
                <div class="stat-icon ai-occ">
                    <i data-lucide="briefcase" style="width: 28px; height: 28px;"></i>
                </div>
                <div class="stat-info">
                    <h3>תחומי עיסוק שעובדו ע"י AI</h3>
                    <p><?= number_format($processedRowsDashboard) ?></p>
                </div>
            </div>
        </a>
        <a href="<?= htmlspecialchars($buildDashboardUrl('about')) ?>" class="stat-card-link">
            <div class="stat-card <?= $dashboard_filter === 'about' ? 'active' : '' ?>">
                <div class="stat-icon ai-about">
                    <i data-lucide="file-text" style="width: 28px; height: 28px;"></i>
                </div>
                <div class="stat-info">
                    <h3>פסקאות 'אודות' מבוססות AI</h3>
                    <p><?= number_format($aboutRowsDashboard) ?></p>
                </div>
            </div>
        </a>
    </div>

    <?php
    $search_form_action = '';
    $search_sticky_class = 'search-sticky-bar';
    require __DIR__ . '/includes/search-form.php';
    ?>

    <div class="content-layout">
        <aside class="practice-sidebar">
            <div class="sidebar-mobile-header">
                <h4>סינון מתקדם</h4>
                <button type="button" class="sidebar-close-btn" data-close-filters aria-label="סגור תפריט סינונים">
                    <i data-lucide="x"></i>
                </button>
            </div>
            <div class="practice-sidebar-header">
                <h3>סינון אינדקס מתקדם</h3>
            </div>
            <div class="practice-list">
                <div class="sidebar-section-title">סינון לפי אזור</div>

                <?php foreach ($regionDefinitions as $regionName => $_keywords): ?>
                    <?php
                    $cities = $regionCities[$regionName] ?? [];
                    $regionTotal = array_sum($cities);
                    $regionIsActive = ($region_group === $regionName);
                    $regionAllLink = $buildFilterUrl([
                        'region_group' => $regionName,
                        'region_city' => null,
                    ]);
                    ?>
                    <details class="region-filter <?= $regionIsActive ? 'active' : '' ?>" <?= $regionIsActive ? 'open' : '' ?>>
                        <summary>
                            <span><?= htmlspecialchars($regionName) ?></span>
                            <span class="region-summary-count">(<?= number_format((int)$regionTotal) ?>)</span>
                        </summary>
                        <div class="region-cities">
                            <a href="<?= htmlspecialchars($regionAllLink) ?>" class="region-city-link <?= ($regionIsActive && $region_city === '') ? 'active' : '' ?>">
                                כל <?= htmlspecialchars($regionName) ?>
                            </a>
                            <?php foreach ($cities as $cityName => $cityCount): ?>
                                <a
                                    href="<?= htmlspecialchars($buildFilterUrl(['region_group' => $regionName, 'region_city' => $cityName])) ?>"
                                    class="region-city-link <?= ($region_group === $regionName && $region_city === $cityName) ? 'active' : '' ?>"
                                >
                                    <?= htmlspecialchars($cityName) ?> (<?= number_format((int)$cityCount) ?>)
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>

                <div class="sidebar-divider"></div>
                <div class="sidebar-section-title">תחומי עיסוק במאגר</div>
                <div class="practice-areas-list">
                    <?php foreach ($practiceAreas as $areaName => $areaCount): ?>
                        <?php
                        $areaLink = $buildFilterUrl([
                            'search_field' => $areaName,
                        ]);
                        $isActiveArea = ($search_field !== '' && $search_field === $areaName);
                        ?>
                        <a href="<?= htmlspecialchars($areaLink) ?>" class="practice-item <?= $isActiveArea ? 'active' : '' ?>">
                            <span class="practice-name"><?= htmlspecialchars($areaName) ?></span>
                            <span class="practice-count">(<?= number_format((int)$areaCount) ?>)</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>

        <!-- Data Table -->
        <div class="data-card" style="flex: 1;">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 100%;">פרופיל עורך/ת הדין</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($lawyers)): ?>
                        <tr>
                            <td colspan="1">
                                <div class="empty-state" style="padding: 60px;">
                                    <i data-lucide="search-x" style="width: 48px; height: 48px;"></i>
                                    <h3>לא נמצאו תוצאות</h3>
                                    <p>נסה לשנות את מילות החיפוש שלך</p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>

                        <?php
                        $lawyerProfileQuery = array_filter([
                            'search_name' => $search_name,
                            'search_region' => $search_region,
                            'search_field' => $search_field,
                        ], static function ($value) {
                            return $value !== '';
                        });
                        ?>
                        <?php foreach ($lawyers as $lawyer): ?>
                        <tr>
                            <td>
                                <div class="lawyer-profile">
                                    <?php
                                    $defaultPic = 'assets/default-avatar.png';
                                    $picUrl = trim($lawyer['picURL'] ?? '');
                                    $displayPic = $picUrl !== '' ? $picUrl : $defaultPic;
                                    ?>
                                    <div class="lawyer-avatar">
                                        <img src="<?= htmlspecialchars($displayPic) ?>" alt="<?= htmlspecialchars($lawyer['name_he']) ?>" onerror="this.onerror=null;this.src='assets/default-avatar.png'">
                                    </div>
                                    <div class="lawyer-details">
                                        <?php
                                        $rawMobile = trim((string)($lawyer['mobile'] ?? ''));
                                        $rawPhone = trim((string)($lawyer['phone'] ?? ''));
                                        $rawPhoneAlt = trim((string)($lawyer['phone_alt'] ?? ''));
                                        $rawEmail = trim((string)($lawyer['email'] ?? ''));

                                        $phoneForButtonsRaw = $rawMobile !== '' ? $rawMobile : ($rawPhone !== '' ? $rawPhone : ($rawPhoneAlt !== '' ? $rawPhoneAlt : ''));
                                        $phoneForButtons = preg_replace('/\D+/', '', $phoneForButtonsRaw);
                                        $hasPhoneForButtons = $phoneForButtons !== '';
                                        $phoneDisplay = $hasPhoneForButtons ? $phoneForButtons : 'XXXXXXXXXXXXX';

                                        $smsNumber = '';
                                        if ($hasPhoneForButtons) {
                                            $smsNumber = $phoneForButtons;
                                            if (strpos($smsNumber, '0') === 0) {
                                                $smsNumber = '+972' . substr($smsNumber, 1);
                                            } elseif (strpos($smsNumber, '+') !== 0) {
                                                $smsNumber = '+' . $smsNumber;
                                            }
                                        }

                                        $emailForButton = $rawEmail !== '' ? $rawEmail : 'shron@example.com';
                                        ?>
                                        <div class="lawyer-header-row">
                                            <?php
                                            $lawyerProfileUrl = 'lawyer.php?id=' . (int) $lawyer['id'];
                                            if (!empty($lawyerProfileQuery)) {
                                                $lawyerProfileUrl .= '&' . http_build_query($lawyerProfileQuery);
                                            }
                                            ?>
                                            <a href="<?= htmlspecialchars($lawyerProfileUrl, ENT_QUOTES, 'UTF-8') ?>" class="lawyer-name-link">
                                                <?= htmlspecialchars($lawyer['name_he']) ?>
                                            </a>
                                            <div class="contact-actions">
                                                <?php if ($hasPhoneForButtons): ?>
                                                <a href="tel:<?= htmlspecialchars($phoneForButtons) ?>" class="contact-btn contact-btn-primary">
                                                    <i data-lucide="phone-call"></i>
                                                    חייגו אלי <span dir="ltr"><?= htmlspecialchars($phoneDisplay) ?></span>
                                                </a>
                                                <?php else: ?>
                                                <a href="#" class="contact-btn contact-btn-primary contact-btn-disabled" aria-disabled="true" onclick="return false;">
                                                    <i data-lucide="phone-call"></i>
                                                    חייגו אלי <span dir="ltr"><?= htmlspecialchars($phoneDisplay) ?></span>
                                                </a>
                                                <?php endif; ?>

                                                <?php if ($hasPhoneForButtons): ?>
                                                <a href="sms:<?= htmlspecialchars($smsNumber) ?>?body=<?= urlencode('שלום, אני מעוניין בפרטים') ?>" class="contact-btn">
                                                    <i data-lucide="message-square"></i>
                                                    שלח SMS
                                                </a>
                                                <?php else: ?>
                                                <a href="#" class="contact-btn contact-btn-disabled" aria-disabled="true" onclick="return false;">
                                                    <i data-lucide="message-square"></i>
                                                    שלח SMS
                                                </a>
                                                <?php endif; ?>
                                                <a href="mailto:<?= htmlspecialchars($emailForButton) ?>" class="contact-btn">
                                                    <i data-lucide="mail"></i>
                                                    שלח מייל
                                                </a>
                                            </div>
                                        </div>
                                        
                                        <div class="lawyer-meta">
                                            <i data-lucide="map-pin" class="meta-icon"></i>
                                            <?= htmlspecialchars($lawyer['settlement']) ?> 
                                            <?= $lawyer['district'] ? "({$lawyer['district']})" : "" ?>
                                        </div>
                                        
                                        <?php if($lawyer['cert_date']): ?>
                                        <div class="lawyer-meta">
                                            <i data-lucide="calendar" class="meta-icon"></i>
                                            הוסמך/ה: <?= htmlspecialchars($lawyer['cert_date']) ?>
                                        </div>
                                        <?php endif; ?>

                                        <?php if($lawyer['languages']): ?>
                                        <div class="lawyer-meta">
                                            <i data-lucide="globe" class="meta-icon"></i>
                                            <?= htmlspecialchars($lawyer['languages']) ?>
                                        </div>
                                        <?php endif; ?>

                                        <div class="tags-wrapper">
                                            <?php 
                                            if ($lawyer['field']) {
                                                $fields = explode(',', $lawyer['field']);
                                                foreach($fields as $f) {
                                                    $f = trim($f);
                                                    if($f) echo "<span class='badge'>" . htmlspecialchars($f) . "</span>";
                                                }
                                            }
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="pagination-container">
            <div class="page-stats">
                מציג <?= number_format($offset + 1) ?> עד <?= number_format(min($offset + $limit, $totalRows)) ?> מתוך <?= number_format($totalRows) ?>
            </div>
            
            <div class="pagination-nav">
                <?php
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                $searchParamsArr = [];
                if ($search_name) $searchParamsArr[] = "search_name=" . urlencode($search_name);
                if ($search_region) $searchParamsArr[] = "search_region=" . urlencode($search_region);
                if ($search_field) $searchParamsArr[] = "search_field=" . urlencode($search_field);
                if ($region_group) $searchParamsArr[] = "region_group=" . urlencode($region_group);
                if ($region_city) $searchParamsArr[] = "region_city=" . urlencode($region_city);
                if ($dashboard_filter !== 'all') $searchParamsArr[] = "dashboard_filter=" . urlencode($dashboard_filter);
                $searchParam = !empty($searchParamsArr) ? "&" . implode("&", $searchParamsArr) : "";
                ?>

                <a href="<?= $page > 1 ? "?page=".($page - 1).$searchParam : "#" ?>" 
                   class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                   <i data-lucide="chevron-right" style="width: 18px; height: 18px;"></i>
                </a>

                <?php if ($startPage > 1): ?>
                    <a href="?page=1<?= $searchParam ?>" class="page-item">1</a>
                    <?php if ($startPage > 2): ?><span class="page-item disabled">...</span><?php endif; ?>
                <?php endif; ?>

                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <a href="?page=<?= $i ?><?= $searchParam ?>" class="page-item <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <?php if ($endPage < $totalPages - 1): ?><span class="page-item disabled">...</span><?php endif; ?>
                    <a href="?page=<?= $totalPages ?><?= $searchParam ?>" class="page-item"><?= $totalPages ?></a>
                <?php endif; ?>

                <a href="<?= $page < $totalPages ? "?page=".($page + 1).$searchParam : "#" ?>" 
                   class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                   <i data-lucide="chevron-left" style="width: 18px; height: 18px;"></i>
                </a>
            </div>
        </div>
        <?php endif; ?>

        </div>
    </div>
</div>

<script>
    // Initialize modern icons
    lucide.createIcons();

    const toggleFiltersButtons = document.querySelectorAll('[data-toggle-filters]');
    const closeFiltersButtons = document.querySelectorAll('[data-close-filters]');
    const sidebarFilterLinks = document.querySelectorAll('.practice-sidebar a');

    const openFilters = () => {
        document.body.classList.add('filters-open');
    };

    const closeFilters = () => {
        document.body.classList.remove('filters-open');
    };

    toggleFiltersButtons.forEach((button) => {
        button.addEventListener('click', () => {
            if (document.body.classList.contains('filters-open')) {
                closeFilters();
            } else {
                openFilters();
            }
        });
    });

    closeFiltersButtons.forEach((button) => {
        button.addEventListener('click', closeFilters);
    });

    sidebarFilterLinks.forEach((link) => {
        link.addEventListener('click', () => {
            if (window.innerWidth <= 1024) {
                closeFilters();
            }
        });
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 1024) {
            closeFilters();
        }
    });

    document.querySelectorAll('.advindex-search-form').forEach((form) => {
        form.addEventListener('submit', () => {
            form.querySelectorAll('.btn-search-large').forEach((btn) => {
                if (!btn.disabled) {
                    btn.disabled = true;
                    btn.classList.add('is-loading');
                }
            });
        });

        const clearBtn = form.querySelector('.btn-clear');
        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                form.querySelectorAll('input[type="text"]').forEach((input) => {
                    input.value = '';
                });
                window.location.href = 'index.php';
            });
        }
    });
</script>
</body>
</html>