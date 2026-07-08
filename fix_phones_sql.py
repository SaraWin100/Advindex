import mysql.connector

def main():
    print("מתחבר למסד הנתונים...")
    conn = mysql.connector.connect(host='localhost', user='root', password='', database='AdvIndex', charset='utf8mb4')
    cursor = conn.cursor()
    
    queries = [
        "UPDATE lawyers SET mobile = REPLACE(mobile, '.0', '') WHERE mobile LIKE '%.0';",
        "UPDATE lawyers SET phone = REPLACE(phone, '.0', '') WHERE phone LIKE '%.0';",
        "UPDATE lawyers SET phone_alt = REPLACE(phone_alt, '.0', '') WHERE phone_alt LIKE '%.0';",
        "UPDATE lawyers SET fax = REPLACE(fax, '.0', '') WHERE fax LIKE '%.0';",
        "UPDATE lawyers SET mobile = CONCAT('0', mobile) WHERE mobile NOT LIKE '0%' AND LENGTH(mobile) IN (8, 9) AND mobile REGEXP '^[0-9]+$';",
        "UPDATE lawyers SET phone = CONCAT('0', phone) WHERE phone NOT LIKE '0%' AND LENGTH(phone) IN (8, 9) AND phone REGEXP '^[0-9]+$';",
        "UPDATE lawyers SET phone_alt = CONCAT('0', phone_alt) WHERE phone_alt NOT LIKE '0%' AND LENGTH(phone_alt) IN (8, 9) AND phone_alt REGEXP '^[0-9]+$';",
        "UPDATE lawyers SET fax = CONCAT('0', fax) WHERE fax NOT LIKE '0%' AND LENGTH(fax) IN (8, 9) AND fax REGEXP '^[0-9]+$';"
    ]
    
    print("מעדכן מספרי טלפון...")
    for q in queries:
        cursor.execute(q)
    
    conn.commit()
    
    print("עדכון הושלם בהצלחה עבור כל השורות!")
    
    cursor.execute('SELECT name_he, mobile, phone, phone_alt, fax FROM lawyers LIMIT 5')
    rows = cursor.fetchall()
    for r in rows:
        print(r)
        
    cursor.close()
    conn.close()

if __name__ == "__main__":
    main()
