<?php
set_time_limit(0);

$php = 'C:\\xampp\\php\\php.exe';
$dir = __DIR__;

echo "========================================\n";
echo "שלב 1/2: עיבוד תחומי עיסוק עד 45,000\n";
echo "========================================\n\n";

passthru("\"$php\" \"$dir\\process_openai.php\"", $occupationExit);

echo "\n========================================\n";
echo "שלב 2/2: עיבוד 'אודות' עד 45,000\n";
echo "========================================\n\n";

passthru("\"$php\" \"$dir\\process_about.php\"", $aboutExit);

echo "\n========================================\n";
echo "סיום שרשרת העיבוד\n";
echo "תחומי עיסוק: exit $occupationExit | אודות: exit $aboutExit\n";
echo "========================================\n";
