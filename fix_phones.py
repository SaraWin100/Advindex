import pandas as pd
import mysql.connector

# --- הגדרות חיבור ל-XAMPP מקומי ---
DB_HOST     = "localhost"
DB_USER     = "root"
DB_PASSWORD = ""
DB_NAME     = "AdvIndex"

EXCEL_PATH  = r"C:\MAIN\AdvIndex\law data.xlsx"

def main():
    print("קורא את קובץ ה-Excel כטקסט בלבד (str)...")
    # קוראים את הנתונים ומכריחים את כל העמודות להיות מסוג טקסט כדי לשמור על האפסים
    df = pd.read_excel(EXCEL_PATH, sheet_name="DATA", header=0, dtype=str)
    
    print("מתחבר למסד הנתונים...")
    conn = mysql.connector.connect(host=DB_HOST, user=DB_USER, password=DB_PASSWORD, database=DB_NAME, charset="utf8mb4")
    cursor = conn.cursor()
    
    UPDATE_SQL = """
        UPDATE lawyers 
        SET mobile = %s, phone = %s, phone_alt = %s, fax = %s 
        WHERE url = %s
    """
    
    print("מעדכן מספרי טלפון...")
    data_to_update = []
    for index, row in df.iterrows():
        url = str(row.iloc[1]) if pd.notna(row.iloc[1]) else None
        mobile = str(row.iloc[10]).strip() if pd.notna(row.iloc[10]) and str(row.iloc[10]).lower() != 'nan' else None
        phone = str(row.iloc[11]).strip() if pd.notna(row.iloc[11]) and str(row.iloc[11]).lower() != 'nan' else None
        phone_alt = str(row.iloc[12]).strip() if pd.notna(row.iloc[12]) and str(row.iloc[12]).lower() != 'nan' else None
        fax = str(row.iloc[13]).strip() if pd.notna(row.iloc[13]) and str(row.iloc[13]).lower() != 'nan' else None
        
        data_to_update.append((mobile, phone, phone_alt, fax, url))
        
    # נעדכן בקבוצות של 5,000 כדי שיהיה מהיר ולא נדפיס 65 אלף שורות
    BATCH_SIZE = 5000
    for i in range(0, len(data_to_update), BATCH_SIZE):
        batch = data_to_update[i:i+BATCH_SIZE]
        cursor.executemany(UPDATE_SQL, batch)
        conn.commit()
        print(f"עודכנו {min(i+BATCH_SIZE, len(data_to_update))} מתוך {len(data_to_update)} עורכי דין...")
        
    cursor.close()
    conn.close()
    
    print("\nעדכון הושלם בהצלחה עבור כל 65,030 השורות!")

if __name__ == "__main__":
    main()
