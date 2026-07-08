import pandas as pd
import mysql.connector

# --- הגדרות חיבור ל-XAMPP מקומי ---
DB_HOST     = "localhost"
DB_USER     = "root"
DB_PASSWORD = ""          # ב-XAMPP ברירת המחדל היא סיסמה ריקה
DB_NAME     = "AdvIndex"

EXCEL_PATH  = r"C:\MAIN\AdvIndex\law data.xlsx"

CREATE_DB   = "CREATE DATABASE IF NOT EXISTS AdvIndex CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

CREATE_TABLE = """
CREATE TABLE IF NOT EXISTS lawyers (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    url           TEXT,
    name_he       VARCHAR(255),
    full_name_he  VARCHAR(255),
    full_name_en  VARCHAR(255),
    cert_date     DATE,
    admitted_date DATE,
    field         TEXT,
    languages     VARCHAR(500),
    email         VARCHAR(255),
    mobile        VARCHAR(50),
    phone         VARCHAR(50),
    phone_alt     VARCHAR(50),
    fax           VARCHAR(50),
    district      VARCHAR(100),
    settlement    VARCHAR(100),
    street        VARCHAR(255)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
"""

def main():
    print("קורא את קובץ ה-Excel...")
    # קוראים את הנתונים, מדלגים על השורה הראשונה שהיא שורת הכותרות
    df = pd.read_excel(EXCEL_PATH, sheet_name="DATA", header=0)
    
    # נוודא ששמות העמודות מותאמים למה שאנחנו צריכים (17 עמודות בקובץ המקורי)
    df.columns = [
        "row_num", "url", "name_he", "full_name_he", "full_name_en",
        "cert_date", "admitted_date", "field", "languages", "email",
        "mobile", "phone", "phone_alt", "fax", "district", "settlement", "street"
    ]
    
    # מסירים את עמודת המספר הסידורי שמופיעה באקסל, אין לנו צורך בה
    df = df.drop(columns=["row_num"])
    
    # מתקנים את התאריכים כך שיהיו מטיפוס תאריך תקין למסד הנתונים
    for col in ["cert_date", "admitted_date"]:
        df[col] = pd.to_datetime(df[col], errors="coerce").dt.date
        
    # מחליפים את ערכי ה-NaN ל-None כדי שיהיו NULL בבסיס הנתונים
    df = df.where(pd.notnull(df), None)

    print(f"נמצאו {len(df)} שורות. מתחבר ל-XAMPP...")
    
    # מתחברים לשרת ה-MySQL (ללא ציון DB בהתחלה כדי שנוכל ליצור אותו)
    conn = mysql.connector.connect(host=DB_HOST, user=DB_USER, password=DB_PASSWORD, charset="utf8mb4")
    cursor = conn.cursor()
    
    # יוצרים את מסד הנתונים אם לא קיים
    cursor.execute(CREATE_DB)
    # עוברים להשתמש בו
    cursor.execute(f"USE {DB_NAME}")
    
    # מוחקים את הטבלה אם קיימת כדי לוודא ייבוא נקי
    cursor.execute("DROP TABLE IF EXISTS lawyers")
    
    # יוצרים את הטבלה
    cursor.execute(CREATE_TABLE)
    conn.commit()

    INSERT_SQL = """
        INSERT INTO lawyers
        (url,name_he,full_name_he,full_name_en,cert_date,admitted_date,
         field,languages,email,mobile,phone,phone_alt,fax,district,settlement,street)
        VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)
    """
    
    BATCH = 500
    # ממירים כל שורה ב-DataFrame ל-Tuple עבור פקודת ההכנסה
    rows = [tuple(r) for r in df.itertuples(index=False, name=None)]
    
    print("מתחיל לייבא נתונים...")
    for i in range(0, len(rows), BATCH):
        cursor.executemany(INSERT_SQL, rows[i:i+BATCH])
        conn.commit()
        if (i + BATCH) % 5000 == 0 or (i + BATCH) >= len(rows):
            print(f"  הוכנסו {min(i+BATCH, len(rows))}/{len(rows)} שורות")

    cursor.close()
    conn.close()
    print("הייבוא הושלם בהצלחה!")

if __name__ == "__main__":
    main()
