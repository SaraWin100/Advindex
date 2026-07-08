<?php
set_time_limit(0);

$php = 'C:\\xampp\\php\\php.exe';
$dir = __DIR__;

echo "========================================\n";
echo "שלב 1/2: עיבוד 'אודות' עד 30,000\n";
echo "========================================\n\n";

passthru("\"$php\" \"$dir\\process_about.php\"", $aboutExit);

echo "\n========================================\n";
echo "שלב 2/2: עיבוד תחומי עיסוק עד 35,000\n";
echo "========================================\n\n";

passthru("\"$php\" \"$dir\\process_openai.php\"", $occupationExit);

echo "\n========================================\n";
echo "סיום שרשרת העיבוד\n";
echo "אודות: exit $aboutExit | תחומי עיסוק: exit $occupationExit\n";
echo "========================================\n";
