## התקנת תוסף AdvIndex בוורדפרס



1. העלה את הקובץ `advindex-lawyers-board.php` לתיקיה:

   - `wp-content/plugins/advindex-lawyers-board/advindex-lawyers-board.php`

2. הפעל את התוסף ב־`תוספים` בלוח הניהול.

3. התוסף יוצר אוטומטית עמוד **טיוטה** בשם:

   - `AdvIndex Board (Draft)`

4. בתוך העמוד שים/השאר את השורטקוד:

   - `[advindex_board]`



## חשוב: לא לחשוף לגוגל בשלב זה



- השאר את העמוד בסטטוס **טיוטה** או **פרטי** או **מוגן בסיסמה**.

- אל תוסיף קישור לעמוד בתפריטים.

- התוסף מוסיף meta robots של:

  - `noindex,nofollow,noarchive`

  כאשר השורטקוד מוצג.



## פרמטרים לשורטקוד



- `[advindex_board per_page="50"]`

- `[advindex_board noindex="1"]` (ברירת מחדל)



## חיבור למסד נתונים חיצוני (אופציונלי)



אפשר להגדיר ב־`wp-config.php`:



```php

define('ADVIDX_DB_HOST', 'localhost');

define('ADVIDX_DB_NAME', 'AdvIndex');

define('ADVIDX_DB_USER', 'root');

define('ADVIDX_DB_PASS', '');

define('ADVIDX_DB_CHARSET', 'utf8mb4');

define('ADVIDX_DB_TABLE', 'lawyers');

```



אם לא מוגדר, התוסף משתמש ב־DB של וורדפרס.


