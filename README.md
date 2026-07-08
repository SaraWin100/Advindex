# AdvIndex

אינדקס עורכי דין — אתר PHP + עיבוד AI לתחומי עיסוק ואודות.

## התקנה מקומית (XAMPP)

1. העתק `.env.example` ל-`.env` ומלא מפתחות OpenAI.
2. ייבא את מסד הנתונים `AdvIndex` ל-MySQL (לא כלול ב-repo).
3. שים את הקבצים תחת `htdocs` או הרץ סקריפטים מ-CLI.

## הרצת עיבוד AI

```powershell
C:\xampp\php\php.exe process_openai.php
C:\xampp\php\php.exe process_about.php
```

או שרשרת:

```powershell
C:\xampp\php\php.exe run_occupation_then_about.php
```

## תוסף WordPress

ראה `WORDPRESS_PLUGIN_SETUP_HE.md`.
