# SiamFilm — ระบบจองตั๋วภาพยนตร์ออนไลน์

โครงงานรายวิชา 192-439 พัฒนาด้วย **PHP 8 (PDO + OOP)**, **MySQL (InnoDB)**, **Bootstrap 5**, และ **Vanilla JavaScript (`fetch`)** พร้อม **Dockerfile** สำหรับ deploy บน Railway

## ฟีเจอร์หลัก
- **สมาชิกและสิทธิ์ผู้ใช้ (FR-01, FR-02):** สมัครสมาชิก, ล็อกอิน, ล็อกเอาต์, แยกสิทธิ์ `customer`, `staff`, `admin` (ส่ง HTTP 403 เมื่อเข้าถึงหน้าที่ไม่มีสิทธิ์)
- **ภาพยนตร์และรอบฉาย (FR-03):** แสดงเฉพาะรอบที่ยังไม่เริ่มฉาย (`starts_at > NOW()`) และบล็อกการจองรอบที่เริ่มแล้ว
- **ผังที่นั่งแบบ Responsive (FR-04, FR-05):** แสดงสถานะ ว่าง (Standard/VIP) / ถูกล็อก / ขายแล้ว รองรับมือถือ เลือกได้ 1–6 ที่นั่งต่อการจอง พร้อมปุ่มรีเฟรชผ่าน `fetch`
- **ล็อกที่นั่ง 5 นาที & ป้องกันจองซ้ำ (FR-06, BR-01..BR-05):** ใช้ MySQL transaction + `UNIQUE KEY uniq_seat (showtime_id, seat_id)`, คำนวณราคาที่เซิร์ฟเวอร์เท่านั้น และปล่อยที่นั่งหมดอายุอัตโนมัติ
- **ชำระเงินจำลอง & ตั๋ว QR (FR-07, FR-08, FR-09):** โหมด Demo Payment (ไม่เก็บข้อมูลบัตร) พร้อมนับถอยหลัง 5 นาที, ออกรหัสตั๋ว 32 หลักไม่ซ้ำ + QR Code, และหน้า "ตั๋วของฉัน" ที่ตรวจสิทธิ์เจ้าของตั๋วอย่างเข้มงวด
- **ผู้ดูแลระบบ & ตรวจรอบชนกัน (FR-10, FR-11):** เพิ่มภาพยนตร์และรอบฉายแบบ 24 ชั่วโมง พร้อม `SELECT ... FOR UPDATE` บนตาราง `halls` เพื่อกันรอบเวลาชนกันในโรงเดียวกัน
- **สแกนตั๋วสำหรับพนักงาน (FR-12):** รองรับทั้งกล้อง QR (`html5-qrcode` บน HTTPS) และกรอกรหัสตั๋ว ใช้ได้ครั้งเดียวด้วย atomic `UPDATE ... WHERE used_at IS NULL`

## ความปลอดภัย
- เก็บรหัสผ่านด้วย `password_hash()` / `password_verify()`
- ใช้ PDO Prepared Statements ทุกคำสั่งที่รับข้อมูลจากผู้ใช้
- Escape ข้อมูลแสดงผลด้วย `htmlspecialchars()` (`e()`)
- ตรวจสอบ CSRF Token ในคำขอ `POST` ทุกจุด (ตอบกลับ 403 เมื่อไม่ถูกต้อง)
- อ่านค่าเชื่อมต่อฐานข้อมูลจาก Environment Variables เท่านั้น (ไม่ commit `.env`)
- ตั้งเวลาไทย `+07:00` (`Asia/Bangkok`) ทั้ง PHP และ MySQL

## โครงสร้างโปรเจกต์
```text
public/    Web root (หน้าเว็บ PHP, api/, assets/)
src/       คลาส PHP และ business logic (Auth, BookingService, AdminService, ฯลฯ)
views/     เทมเพลตร่วม (header.php, footer.php, error_403.php)
database/  schema.sql และ seed.sql
document/  เอกสารโครงการ (charter, requirements, acceptance_criteria, database_design)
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
   *(หากอัปเกรดจากฐานข้อมูลเดิมที่มีอยู่แล้ว ให้รัน `database/migration_001_agreements.sql`, `database/migration_002_halls_and_coupons.sql` และ `database/migration_003_hall_layouts.sql` โดยไม่ต้องลบข้อมูลเดิม)*
4. คัดลอก `.env.example` เป็น `.env` แล้วตรวจสอบค่าเชื่อมต่อฐานข้อมูล:
   ```env
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=siamfilm
   DB_USER=root
   DB_PASS=
   ```
5. เลือกวิธีรันอย่างใดอย่างหนึ่ง:
   - **วิธีที่ 1 (แนะนำ):** เปิด Terminal ในโฟลเดอร์โปรเจกต์แล้วรัน (ใช้ `public/router.php` เพื่อรองรับ URL `/th/...` และ `/en/...`):
     ```powershell
     C:\xampp\php\php.exe -S localhost:8000 -t public public/router.php
     ```
     จากนั้นเปิดเบราว์เซอร์ไปที่ `http://localhost:8000` (ระบบจะ redirect ไป `/th/` อัตโนมัติ และสลับเป็น `/en/` ได้จากแถบด้านบน)
   - **วิธีที่ 2:** วางโฟลเดอร์โปรเจกต์ไว้ใน `C:\xampp\htdocs\SiamFilm` แล้วเปิด `http://localhost/SiamFilm/public/` (Apache จะใช้ `public/.htaccess` อัตโนมัติ)

## การ Deploy บน Railway
1. Push โค้ดขึ้น GitHub repository
2. สร้าง Project ใหม่บน [Railway](https://railway.app/)
3. เพิ่มบริการ **MySQL** (`Add Service → Database → MySQL`)
4. เพิ่มบริการ **Web App** จาก GitHub repo (Railway จะ build จาก `Dockerfile` อัตโนมัติ)
5. ตั้งค่า Environment Variables ให้บริการ Web App โดยอ้างอิงจากบริการ MySQL:
   - `DB_HOST=${{MySQL.MYSQLHOST}}`
   - `DB_PORT=${{MySQL.MYSQLPORT}}`
   - `DB_NAME=${{MySQL.MYSQLDATABASE}}`
   - `DB_USER=${{MySQL.MYSQLUSER}}`
   - `DB_PASS=${{MySQL.MYSQLPASSWORD}}`
   *(หรือผูก `MYSQL_URL` โดยตรงก็ได้)*
6. นำเข้า `database/schema.sql` และ `database/seed.sql` เข้าสู่ฐานข้อมูล MySQL บน Railway
7. เปิดใช้งาน Public Domain (HTTPS) ของบริการ Web App แล้วทดสอบจองตั๋วและสแกน QR ผ่าน URL จริง (AC-18)
