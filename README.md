# SiamFilm — ระบบจองตั๋วภาพยนตร์ออนไลน์

โครงงานรายวิชา 192-439 (PHP 8 + PDO + OOP + MySQL InnoDB + Bootstrap 5 + Vanilla JS)

## โครงสร้างโปรเจกต์
```text
public/    Web root (หน้าเว็บ PHP, api/, assets/)
src/       คลาส PHP และ business logic
views/     เทมเพลตที่ใช้ร่วมกัน (header, footer, error pages)
database/  schema.sql และ seed.sql
document/  เอกสารโครงการ (charter, requirements, AC, database design)
Dockerfile สำหรับ deploy บน Railway
```

## บัญชีทดสอบ (จาก `database/seed.sql`)
รหัสผ่านสำหรับทุกบัญชีทดสอบคือ `password`

| บทบาท | อีเมล | รหัสผ่าน |
|---|---|---|
| Admin | `admin@siamfilm.local` | `password` |
| Staff | `staff@siamfilm.local` | `password` |
| Customer | `customer@siamfilm.local` | `password` |

## การติดตั้งและรันบนเครื่อง (Windows + XAMPP)
1. เปิด **XAMPP Control Panel** แล้วกด Start **Apache** และ **MySQL**
2. สร้างฐานข้อมูลชื่อ `siamfilm` ใน phpMyAdmin (Collation: `utf8mb4_unicode_ci`)
3. นำเข้า (Import) ไฟล์ตามลำดับ:
   - `database/schema.sql`
   - `database/seed.sql`
4. คัดลอก `.env.example` เป็น `.env` แล้วตรวจสอบค่าเชื่อมต่อฐานข้อมูล:
   ```env
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=siamfilm
   DB_USER=root
   DB_PASS=
   ```
5. เลือกวิธีรันอย่างใดอย่างหนึ่ง:
   - **วิธีที่ 1 (แนะนำ):** เปิด Terminal ในโฟลเดอร์โปรเจกต์แล้วรัน:
     ```powershell
     C:\xampp\php\php.exe -S localhost:8000 -t public
     ```
     จากนั้นเปิดเบราว์เซอร์ไปที่ `http://localhost:8000`
   - **วิธีที่ 2:** วางโฟลเดอร์โปรเจกต์ไว้ใน `C:\xampp\htdocs\SiamFilm` แล้วเปิด `http://localhost/SiamFilm/public/`

## การ Deploy บน Railway
1. Push โค้ดขึ้น GitHub repository
2. สร้าง Project ใหม่บน [Railway](https://railway.app/)
3. เพิ่มบริการ **MySQL** (Add Service → Database → MySQL)
4. เพิ่มบริการ **Web App** จาก GitHub repo (Railway จะตรวจจับ `Dockerfile` อัตโนมัติ)
5. ตั้งค่า Environment Variables ให้บริการ Web App โดยอ้างอิงจากบริการ MySQL:
   - `DB_HOST=${{MySQL.MYSQLHOST}}`
   - `DB_PORT=${{MySQL.MYSQLPORT}}`
   - `DB_NAME=${{MySQL.MYSQLDATABASE}}`
   - `DB_USER=${{MySQL.MYSQLUSER}}`
   - `DB_PASS=${{MySQL.MYSQLPASSWORD}}`
   *(หรือใช้ตัวแปร `MYSQL_URL` ที่ Railway มีให้ก็ได้)*
6. นำเข้า `database/schema.sql` และ `database/seed.sql` เข้าสู่ฐานข้อมูล MySQL บน Railway (ผ่าน MySQL client หรือ Railway Query tab)
7. เปิด Public Domain (HTTPS) ที่ Railway สร้างให้ แล้วทดสอบระบบให้ครบทุกขั้นตอน
