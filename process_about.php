<?php
require_once __DIR__ . '/ai_helpers.php';
require_once __DIR__ . '/config.php';
set_time_limit(0);

try {
    $pdo = advindex_pdo();
    $openAiApiKey = advindex_require_openai_key('about');
} catch (Throwable $e) {
    die($e->getMessage() . "\n");
}

$targetTotal = 45000;
$batchNum = 0;
$totalProcessed = 0;
$batchSize = AI_BATCH_SIZE;

$doneCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM lawyers WHERE about IS NOT NULL AND about != ''"
)->fetchColumn();
$remaining = max(0, $targetTotal - $doneCount);

if ($remaining === 0) {
    echo "כבר יש $doneCount רשומות עם 'אודות' (יעד: $targetTotal). אין מה לעבד.\n";
    exit;
}

echo "מתחיל יצירת 'אודות' — יעד: $targetTotal (כרגע: $doneCount, נותר: $remaining)\n";
echo "מנה של $batchSize, המתנה " . AI_DELAY_SECONDS . " שניות...\n\n";

while ($doneCount + $totalProcessed < $targetTotal) {
    $limit = min($batchSize, $targetTotal - $doneCount - $totalProcessed);

    $stmt = $pdo->query(
        "SELECT id, name_he, field, Occupation
         FROM lawyers
         WHERE Occupation IS NOT NULL AND Occupation != ''
           AND (about IS NULL OR about = '')
         LIMIT $limit"
    );
    $lawyers = $stmt->fetchAll();

    if (empty($lawyers)) {
        if ($batchNum === 0) {
            echo "לא נמצאו עורכי דין שמוכנים לעיבוד אודות (או שכולם כבר עובדו).\n";
        } else {
            echo "כל הרשומות עובדו! סה\"כ: $totalProcessed עורכי דין.\n";
        }
        break;
    }

    $batchNum++;
    echo "=== מנה #$batchNum — " . count($lawyers) . " עורכי דין ===\n\n";

    foreach ($lawyers as $lawyer) {
        if ($doneCount + $totalProcessed >= $targetTotal) {
            break 2;
        }

        $id = $lawyer['id'];
        $name = $lawyer['name_he'];
        $field = $lawyer['field'];
        $occupationText = $lawyer['Occupation'];

        echo "מעבד עורך דין מזהה $id : $name\n";

        $systemPrompt = "אתה קופירייטר מקצועי שכותב תוכן תדמיתי למשרדי עורכי דין. החזר טקסט גולמי בלבד — ללא Markdown, ללא כותרות, ללא עיצוב. התחל ישירות בפסקה הראשונה.";

        $userPrompt = "כתוב טקסט 'אודות' מקצועי, אמין ומשכנע עבור עורך דין, על סמך המידע שאספק לך.\n\n" .
                      "המטרה היא ליצור עמוד פרופיל איכותי לאתר אינדקס עורכי דין, בסגנון מקצועי, מכובד וקריא לגולשים.\n\n" .
                      "הטקסט צריך להיות בנוי מ-3–5 פסקאות זורמות, בשפה מקצועית אך נגישה, ולהציג את הניסיון, תחומי ההתמחות, היתרונות המקצועיים והרקע של עורך הדין בצורה מרשימה ואמינה.\n\n" .
                      "הנחיות כתיבה:\n" .
                      "- פתח בפסקת פתיחה שמציגה את עורך הדין, תחומי עיסוקו המרכזיים והרקע המקצועי שלו.\n" .
                      "- פרט על הניסיון המקצועי, סוגי התיקים או הלקוחות בהם טיפל.\n" .
                      "- הדגש יתרונות מקצועיים ייחודיים: ניסיון מעשי, היכרות עם מערכות אכיפה / בתי משפט, חשיבה אסטרטגית, ליווי אישי, מקצועיות, דיסקרטיות, זמינות.\n" .
                      "- אם קיים מידע מתאים — ציין טיפול בתיקים מורכבים, ניסיון בליטיגציה או ליווי עסקאות משמעותיות.\n" .
                      "- שמור על סגנון: מקצועי ומכובד, בטוח אך לא מתרברב, זורם וקריא, מתאים לאתר תדמית / אינדקס עורכי דין.\n" .
                      "- הימנע: מרשימות יבשות, חזרות, סלנג, מידע אישי שאינו רלוונטי.\n" .
                      "- שלב באופן טבעי מונחים שיכולים להתאים לחיפושי גוגל (SEO), לפי תחומי העיסוק הרלוונטיים.\n" .
                      "- סגנון רצוי: הטקסט צריך להרגיש כמו עמוד 'אודות' של משרד עורכי דין מוביל — מקצועי, אנושי, סמכותי ומשכנע.\n\n" .
                      "פורמט פלט (חובה):\n" .
                      "- אל תוסיף כותרת, כותרת-משנה או שורת פתיחה נפרדת.\n" .
                      "- אל תשתמש ב-Markdown (ללא **, ללא #, ללא רשימות עם *).\n" .
                      "- התחל ישירות בפסקת הפתיחה הראשונה, למשל: \"עורך הדין [שם] הוא...\"\n" .
                      "- אין לכתוב \"אודות עורך הדין\" או כל כותרת לפני הטקסט.\n\n" .
                      "!!! אזהרה קריטית !!!\n" .
                      "השתמש אך ורק במידע המסופק לך. אל תמציא פרטים, אל תמציא עבר בפרקליטות או במשטרה, ואל תמציא תארים ספציפיים אם הם אינם משתמעים ישירות מתחומי העיסוק המסופקים לך.\n" .
                      "- במידה ואין מידע אודות העורך דין (למשל השדה ריק, או שכתוב רק המילה 'אחר' ללא נושאים נוספים, או 'אין מידע'), יש לרשום - אין מידע וזהו. לא מעבר.\n" .
                      "- אם כתובים תחומי פעילות שונים ובנוסף מופיעה המילה 'אחר', התעלם לחלוטין מהמילה 'אחר' והתייחס רק לשאר תחומי הפעילות.\n\n" .
                      "המידע על עורך הדין שעליך להסתמך עליו:\n" .
                      "שם: $name\n" .
                      "תחומי פעילות מקוריים: $field\n" .
                      "פירוט תחומי עיסוק (נוצר בעבר, הסתמך עליו כדי להבין את עומק ההתמחות):\n$occupationText";

        $result = callOpenAiChat($openAiApiKey, [
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => 0.7,
        ]);

        if ($result['ok']) {
            $generatedAbout = preg_replace('/^\*\*[^\n]*\*\*\s*\n?/u', '', $result['content']);
            $generatedAbout = trim($generatedAbout);

            $updateStmt = $pdo->prepare("UPDATE lawyers SET about = :about WHERE id = :id");
            $updateStmt->execute([
                ':about' => $generatedAbout,
                ':id' => $id,
            ]);
            echo ">> קטע ה'אודות' נוצר ועודכן בהצלחה!\n";
            $totalProcessed++;
        } else {
            echo ">> שגיאה מ-OpenAI (דילוג על רשומה זו):\n";
            print_r($result['data']);
            echo "\n";
        }

        echo ">> ממתין " . AI_DELAY_SECONDS . " שניות...\n\n";
        sleep(AI_DELAY_SECONDS);
    }
}

if ($totalProcessed > 0) {
    $finalCount = $doneCount + $totalProcessed;
    echo "התהליך הסתיים! עובדו $totalProcessed בריצה זו. סה\"כ עם 'אודות': $finalCount / $targetTotal\n";
}
?>
