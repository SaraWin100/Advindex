<?php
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

$lawyerId = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
if ($lawyerId <= 0) {
    die("מזהה עורך דין לא תקין.");
}

$stmt = $pdo->prepare("SELECT id, name_he, cert_date, district, settlement, field, Occupation, about, picURL, languages, email, mobile, phone, phone_alt FROM lawyers WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $lawyerId]);
$lawyer = $stmt->fetch();

if (!$lawyer) {
    die("עורך הדין לא נמצא.");
}

$defaultPic = 'assets/default-avatar.png';
$picUrl = trim($lawyer['picURL'] ?? '');
$displayPic = $picUrl !== '' ? $picUrl : $defaultPic;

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

$search_name = trim($_GET['search_name'] ?? '');
$search_region = trim($_GET['search_region'] ?? '');
$search_field = trim($_GET['search_field'] ?? '');
?>
<!DOCTYPE html>
<html lang="he" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($lawyer['name_he']) ?> | AdvIndex</title>
    <link href="https://fonts.googleapis.com/css2?family=Assistant:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root {
            --bg-app: #f3f5f9;
            --bg-card: #ffffff;
            --primary: #0A2A8E;
            --primary-hover: #081f67;
            --brand-red: #AD1F23;
            --text-dark: #0D0D0D;
            --text-gray: #64748b;
            --border-color: #e2e8f0;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 12px rgba(15, 23, 42, 0.08);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Assistant', sans-serif;
        }

        body {
            background: var(--bg-app);
            color: var(--text-dark);
        }

        .page {
            max-width: 1100px;
            margin: 0 auto;
            padding: 0 16px 24px;
        }

        .page-header {
            background: var(--bg-card);
            border-bottom: 1px solid var(--border-color);
            padding: 16px 16px 0;
            margin-bottom: 16px;
            box-shadow: var(--shadow-sm);
        }

        .page-header-inner {
            max-width: 1100px;
            margin: 0 auto;
        }

        .top-actions {
            margin-bottom: 16px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--primary);
            font-weight: 700;
            text-decoration: none;
        }

        .back-link:hover {
            color: var(--primary-hover);
        }

        .card {
            background: var(--bg-card);
            border-radius: 16px;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-md);
            padding: 24px;
        }

        .profile-header {
            display: flex;
            align-items: flex-start;
            gap: 18px;
            justify-content: space-between;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 20px;
            margin-bottom: 20px;
        }

        .profile-left {
            display: flex;
            gap: 16px;
            align-items: flex-start;
            min-width: 0;
        }

        .lawyer-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            background: white;
            flex-shrink: 0;
        }

        .lawyer-avatar img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .lawyer-name {
            font-size: 28px;
            line-height: 1.2;
            margin-bottom: 6px;
        }

        .meta {
            color: var(--text-gray);
            font-size: 15px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .tags-wrapper {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
        }

        .badge {
            background: #f8fafc;
            color: #475569;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            font-size: 13px;
            padding: 4px 10px;
            font-weight: 600;
        }

        .badge-link {
            display: inline-block;
            text-decoration: none;
            transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
        }

        .badge-link:hover {
            background: #fff7ed;
            border-color: #fdba74;
            color: #9a3412;
        }

        .contact-actions {
            display: flex;
            flex-direction: column;
            gap: 8px;
            width: 230px;
            flex-shrink: 0;
        }

        .contact-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 8px;
            border: 1px solid var(--primary);
            background: #ffffff;
            color: var(--text-dark);
            padding: 8px 14px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.25;
            transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
        }

        .contact-btn:hover {
            background: var(--primary);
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
            background: var(--brand-red);
            border-color: var(--brand-red);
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

        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .content-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 18px;
            line-height: 1.75;
            color: #334155;
        }

        .content-box.about {
            border-top: 4px solid var(--brand-red);
            background: linear-gradient(to bottom, #fff1f2 0%, #ffffff 20px);
        }

        .content-box.occupation {
            border-top: 4px solid var(--primary);
            background: linear-gradient(to bottom, #eef2ff 0%, #ffffff 20px);
        }

        .box-title {
            font-weight: 700;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .box-title.about {
            color: var(--brand-red);
        }

        .box-title.occupation {
            color: var(--primary);
        }

        .empty {
            color: #94a3b8;
        }

        @media (max-width: 900px) {
            .profile-header {
                flex-direction: column;
            }

            .contact-actions {
                width: 100%;
            }

            .content-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <?php require __DIR__ . '/includes/search-form-styles.php'; ?>
</head>
<body>
    <header class="page-header">
        <div class="page-header-inner">
            <?php
            $search_form_action = 'index.php';
            $search_sticky_class = 'search-sticky-bar';
            require __DIR__ . '/includes/search-form.php';
            ?>
        </div>
    </header>

    <div class="page">
        <div class="top-actions">
            <a href="index.php" class="back-link">
                <i data-lucide="arrow-right"></i>
                חזרה לאינדקס
            </a>
        </div>

        <section class="card">
            <div class="profile-header">
                <div class="profile-left">
                    <div class="lawyer-avatar">
                        <img src="<?= htmlspecialchars($displayPic) ?>" alt="<?= htmlspecialchars($lawyer['name_he']) ?>" onerror="this.onerror=null;this.src='assets/default-avatar.png'">
                    </div>
                    <div>
                        <h1 class="lawyer-name"><?= htmlspecialchars($lawyer['name_he']) ?></h1>
                        <div class="meta">
                            <i data-lucide="map-pin" style="width:14px;height:14px;"></i>
                            <?= htmlspecialchars($lawyer['settlement']) ?>
                            <?= $lawyer['district'] ? "({$lawyer['district']})" : "" ?>
                        </div>
                        <?php if ($lawyer['cert_date']): ?>
                            <div class="meta">
                                <i data-lucide="calendar" style="width:14px;height:14px;"></i>
                                הוסמך/ה: <?= htmlspecialchars($lawyer['cert_date']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($lawyer['languages']): ?>
                            <div class="meta">
                                <i data-lucide="globe" style="width:14px;height:14px;"></i>
                                <?= htmlspecialchars($lawyer['languages']) ?>
                            </div>
                        <?php endif; ?>
                        <div class="tags-wrapper">
                            <?php
                            if ($lawyer['field']) {
                                $fields = explode(',', $lawyer['field']);
                                foreach ($fields as $f) {
                                    $f = trim($f);
                                    if ($f) {
                                        $filterUrl = 'index.php?' . http_build_query(['search_field' => $f]);
                                        echo '<a class="badge badge-link" href="' . htmlspecialchars($filterUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($f) . '</a>';
                                    }
                                }
                            }
                            ?>
                        </div>
                    </div>
                </div>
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

            <div class="content-grid">
                <article class="content-box about">
                    <div class="box-title about">
                        <i data-lucide="user-circle" style="width:16px;height:16px;"></i>
                        אודות
                    </div>
                    <?php if ($lawyer['about']): ?>
                        <?= nl2br(htmlspecialchars($lawyer['about'])) ?>
                    <?php else: ?>
                        <div class="empty">אין תוכן אודות כרגע.</div>
                    <?php endif; ?>
                </article>

                <article class="content-box occupation">
                    <div class="box-title occupation">
                        <i data-lucide="briefcase" style="width:16px;height:16px;"></i>
                        תחומי עיסוק
                    </div>
                    <?php if ($lawyer['Occupation']): ?>
                        <?= nl2br(htmlspecialchars($lawyer['Occupation'])) ?>
                    <?php else: ?>
                        <div class="empty">אין תחומי עיסוק כרגע.</div>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    </div>

    <script>
        lucide.createIcons();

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
                    window.location.href = 'index.php';
                });
            }
        });
    </script>
</body>
</html>
