<?php
require_once __DIR__ . '/ai_helpers.php';
require_once __DIR__ . '/config.php';
set_time_limit(0);

echo "טוען...\n";
flush();

try {
    $pdo = advindex_pdo();
    $openAiApiKey = advindex_require_openai_key('occupation');
} catch (Throwable $e) {
    die($e->getMessage() . "\n");
}

$targetTotal = 60000;
$batchNum = 0;
$totalProcessed = 0;
$batchSize = AI_BATCH_SIZE;

$doneCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM lawyers WHERE Occupation IS NOT NULL AND Occupation != ''"
)->fetchColumn();

$remaining = max(0, $targetTotal - $doneCount);

if ($remaining === 0) {
    echo "כבר יש $doneCount רשומות עם תחומי עיסוק (יעד: $targetTotal). אין מה לעבד.\n";
    exit;
}

echo "מתחיל עיבוד תחומי עיסוק — יעד: $targetTotal (כרגע: $doneCount, נותר: $remaining)\n";
echo "מנה של $batchSize, המתנה " . AI_DELAY_SECONDS . " שניות...\n\n";

while ($doneCount + $totalProcessed < $targetTotal) {
    $limit = min($batchSize, $targetTotal - $doneCount - $totalProcessed);

    $stmt = $pdo->query(
        "SELECT id, name_he, field 
         FROM lawyers 
         WHERE (Occupation IS NULL OR Occupation = '') 
         LIMIT $limit"
    );

    $lawyers = $stmt->fetchAll();

    if (empty($lawyers)) {
        echo "לא נמצאו עורכי דין נוספים לעיבוד.\n";
        break;
    }

    $batchNum++;
    echo "=== מנה #$batchNum — " . count($lawyers) . " עורכי דין ===\n\n";

    foreach ($lawyers as $lawyer) {
        if ($doneCount + $totalProcessed >= $targetTotal) {
            break 2;
        }

        $id = $lawyer['id'];
        $name = trim($lawyer['name_he'] ?? '');
        $field = trim($lawyer['field'] ?? '');

        echo "מעבד עורך דין מזהה $id : $name\n";

        $systemPrompt = "
אתה כותב תוכן מקצועי לאינדקס עורכי דין.
המטרה היא ליצור תיאור קצר, שמרני, מדויק וטבעי בעברית עבור תחומי עיסוק.
אין להוסיף מידע שאינו נובע ישירות מתחומי הפעילות שסופקו.
אין להוסיף הקדמות, הסברים, הערות, מספור או טקסט שאינו חלק מהתוצאה.
";

        $userPrompt = "
על סמך תחומי הפעילות המקוריים של עורך הדין בלבד, כתוב תוכן מקצועי עבור עמודת תחומי עיסוק באתר אינדקס עורכי דין.

כללים מחייבים:
1. יש להשתמש רק בתחומים שמופיעים ב'תחומי פעילות מקוריים'.
2. אין להמציא תחומי עיסוק חדשים.
3. אין להרחיב לתתי-תחומים ספציפיים שאינם משתמעים ישירות מהתחום המקורי.
4. אין להוסיף שירותים ספציפיים כמו גישור, בוררות, ערעורים, בתי דין בינלאומיים, רשויות זרות, הליכי מעצר, פשיטת רגל, כינוס נכסים, תכנון מס או כל שירות דומה — אלא אם התחום המקורי מחייב זאת באופן ברור.
5. אין לכתוב הבטחות, תוצאות מובטחות, ניסוחים שיווקיים מוגזמים או מידע אישי.
6. אין לכתוב שהעורך דין מומחה, מוביל, מנוסה, בכיר או בעל הצלחות.
7. הניסוח צריך להיות כללי, מקצועי, אמין וטבעי, כאילו הוא מתאר את התחום ולא מבטיח שירות אישי ספציפי.
8. יש לכתוב בעברית תקינה, ללא ניסוחים מסורבלים או משפטיים מדי.
9. אם מופיעה המילה 'אחר' יחד עם תחומים נוספים — התעלם מהמילה 'אחר'.
10. אם מופיעה כפילות בין עברית לאנגלית, למשל 'מוסמך יפוי כח מתמשך' וגם 'Continues Power of Attorney qualification' — אחד אותם לתחום אחד בעברית בלבד.
11. אם מופיעה המילה 'כללי' או 'יעוץ משפטי כללי' יחד עם תחומים ספציפיים אחרים — התעלם ממנה.
12. אם השדה ריק, או שאין בו תחומי פעילות אמיתיים, או שמופיעה רק המילה 'אחר', או שמופיעה רק המילה 'כללי' או 'יעוץ משפטי כללי' — החזר בדיוק:
אין מידע
13. אין להשתמש בכוכביות סביב הטקסט 'אין מידע'.
14. אין לכתוב: אין מידע וזהו.
15. אין למספר תחומי עיסוק.
16. אין לכתוב בשום מצב: תחום עיסוק 1, תחום עיסוק 2, תחום עיסוק 3 וכדומה.

פורמט חובה לכל תחום:
* *שם התחום:* תיאור קצר ומקצועי של התחום במשפט אחד או שניים בלבד.

סגנון רצוי:
- קצר
- שמרני
- ברור
- מתאים לאינדקס עורכי דין
- ללא הרחבות מיותרות

דוגמה לפורמט תקין:
* *נזיקין:* תחום הנזיקין עוסק בליווי משפטי במקרים של נזקי גוף או רכוש, לרבות תאונות, רשלנות ומחלוקות בנוגע לפיצוי. התיאור כולל בחינת נסיבות המקרה, זכויות הצדדים והאפשרויות המשפטיות העומדות לרשות הלקוח.

* *ביטוח:* תחום הביטוח עוסק במחלוקות מול חברות ביטוח ובבחינת זכאות לקבלת תגמולי ביטוח. התיאור כולל התייחסות לתביעות ביטוח, סירובי כיסוי ובדיקת מסמכים רלוונטיים.

מידע על עורך הדין:
שם: {$name}
תחומי פעילות מקוריים: {$field}
";

        $result = callOpenAiChat($openAiApiKey, [
            'model' => 'gpt-5-mini',
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ]);

        if ($result['ok']) {
            $content = trim($result['content']);

            $updateStmt = $pdo->prepare(
                "UPDATE lawyers SET Occupation = :occupation WHERE id = :id"
            );

            $updateStmt->execute([
                ':occupation' => $content,
                ':id' => $id,
            ]);

            echo ">> עודכן בהצלחה!\n";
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
    echo "התהליך הסתיים! עובדו $totalProcessed בריצה זו. סה\"כ עם תחומי עיסוק: $finalCount / $targetTotal\n";
}
?>