# SiamFilm — ระบบจองตั๋วภาพยนตร์ออนไลน์

โปรเจกต์ปลายภาครายวิชา `192-439` พัฒนาด้วย Native PHP 8.2 และ MySQL รองรับการเลือกภาพยนตร์ รอบฉาย ที่นั่ง การจำลองการชำระเงิน ตั๋ว QR Code และการจัดการโรงภาพยนตร์

## ทดลองใช้งาน (Live Demo)

**เว็บไซต์:** https://siamfilm.up.railway.app/en/

เว็บไซต์ให้บริการผ่าน Railway แบบ Serverless การเข้าเว็บไซต์ครั้งแรกหลังระบบพักการทำงานอาจต้องรอประมาณ 5–15 วินาที

## บัญชีสำหรับทดลองใช้งาน (Demo Accounts)

| Role | อีเมล | รหัสผ่าน |
|---|---|---|
| Admin | `admin@siamfilm.local` | `password` |
| Staff | `staff@siamfilm.local` | `password` |
| Customer | `customer@siamfilm.local` | `password` |

### Admin — ผู้ดูแลระบบ
- เพิ่ม แก้ไข และลบภาพยนตร์และรอบฉาย
- กำหนดราคาตั๋วตามประเภทที่นั่ง
- สแกนและตรวจสอบตั๋ว

### Staff — พนักงานโรงภาพยนตร์
- สแกน QR Code ผ่านกล้องหรือกรอกรหัสตั๋ว
- ตรวจสอบสถานะและป้องกันการใช้ตั๋วซ้ำ

### Customer — ลูกค้า
- เลือกภาพยนตร์ รอบฉาย และที่นั่งสูงสุด 6 รายการต่อการจอง
- สำรองที่นั่ง 5 นาที ใช้คูปอง และทดลองชำระเงิน
- รับตั๋ว QR Code และตรวจสอบประวัติการจอง

> บัญชีเหล่านี้มีไว้สำหรับสาธิตเท่านั้น กรุณาไม่ลบหรือแก้ไขข้อมูลโดยไม่จำเป็น เพื่อให้ผู้อื่นทดลองระบบได้ตามปกติ

## คุณสมบัติหลัก (Features)

- สมัครสมาชิก เข้าสู่ระบบ และจัดการสิทธิ์ตาม Role
- จัดการภาพยนตร์ รอบฉาย และราคาตั๋ว
- ผังที่นั่ง Interactive พร้อมอัปเดตสถานะทุก 2 วินาที
- โรง Normal, IUltra และ 4DXS พร้อมที่นั่ง Standard, VIP และ Sofa ตามประเภทโรง
- สำรองที่นั่ง 5 นาที คืนที่นั่งเมื่อหมดอายุ และป้องกันการจองซ้ำ
- คูปอง WELCOME10 (10%) และ BANKPROMO (25%)
- ยืนยันเงื่อนไขก่อนชำระเงินและจำลองการชำระเงิน
- ตั๋ว QR Code และระบบตรวจสอบตั๋วแบบใช้ครั้งเดียว
- ภาษาไทยและอังกฤษ (/th/ และ /en/), Light/Dark Mode และ Responsive UI
- หน้าช่วยเหลือและเงื่อนไขการใช้งาน

## เทคโนโลยีที่ใช้

| ส่วนประกอบ | เทคโนโลยี |
|---|---|
| Backend | Native PHP 8.2 |
| Database | MySQL / InnoDB |
| Database Access | PDO |
| Frontend | HTML, CSS, Bootstrap 5 |
| Client-side Logic | Vanilla JavaScript |
| Web Server | Apache |
| QR Code | QRCode.js / Html5Qrcode |
| Containerization | Docker |
| Cloud Hosting | Railway |
| Version Control | Git / GitHub |

## สถาปัตยกรรมระบบ (Application Architecture)

ใช้ **Modular Monolith + MVC** ร่วมกับ Service Layer, Constructor Dependency Injection และ Centralized Routing โดยไม่ใช้ Framework สำเร็จรูป

```text
Web Browser
     ↓
Apache HTTP Server
     ↓
Front Controller / Router
     ↓
Controller
     ↓
Service Layer
     ↓
Model / PDO
     ↓
MySQL Database
```

- Controller: รับ HTTP Request และประสานการทำงาน
- Service: ประมวลผล Business Logic และจัดการ Transaction
- Model: ติดต่อฐานข้อมูล
- View: แสดงผลข้อมูล
- Core: จัดการ Routing, Session, Security, Database Connection และ Dependency Injection

| Module | หน้าที่ |
|---|---|
| Auth | สมัครสมาชิกและเข้าสู่ระบบ |
| Users | ข้อมูลผู้ใช้งาน |
| Movies | ข้อมูลภาพยนตร์ |
| Cinemas | ข้อมูลโรงภาพยนตร์ |
| Showtimes | รอบฉายและราคา |
| Seats | ผังและสถานะที่นั่ง |
| Bookings | การจองและการชำระเงิน |
| Tickets | ออกและตรวจสอบตั๋ว |
| Administration | ระบบผู้ดูแล |
| Pages | หน้าข้อมูลทั่วไป |

## โครงสร้างโปรเจกต์

```text
SiamFilm/
├── app/
│   ├── Core/
│   ├── Modules/
│   └── bootstrap.php
├── routes/
│   ├── web.php
│   └── api.php
├── public/
│   ├── assets/
│   ├── .htaccess
│   └── router.php
├── views/
├── database/
├── lang/
├── docs/
├── tests/
├── .env.example
├── Dockerfile
└── README.md
```

## ขั้นตอนการจองตั๋ว

```text
เลือกภาพยนตร์ → เลือกรอบฉาย → เลือกที่นั่ง
→ สำรองที่นั่ง 5 นาที → ตรวจสอบรายการและคูปอง
→ จำลองการชำระเงิน → รับตั๋ว QR Code
→ พนักงานสแกนตรวจสอบตั๋ว
```

หากไม่ชำระเงินภายในเวลาที่กำหนด ที่นั่งจะกลับมาเปิดให้จองได้

## ฐานข้อมูล

| Table | รายละเอียด |
|---|---|
| users | บัญชีผู้ใช้งาน |
| movies | ภาพยนตร์ |
| halls | โรงภาพยนตร์ |
| seats | ที่นั่ง |
| showtimes | รอบฉายและราคา |
| bookings | การจอง การชำระเงิน และตั๋ว |
| booking_seats | ที่นั่งในรายการจอง |
| coupons | คูปองส่วนลด |

## ความถูกต้องของข้อมูลและการจองพร้อมกัน

- ACID Transactions และ Unique Constraints
- Row-level Locking และ Consistent Lock Ordering
- Bounded Deadlock Retry
- Read-only Seat Availability Polling
- Lazy Reservation Expiration
- Atomic Ticket Redemption

กลไกเหล่านี้ช่วยป้องกันการจองซ้ำ ลดปัญหา Deadlock และป้องกันการใช้ตั๋วซ้ำ

## ความปลอดภัย

- Password Hashing และ PDO Prepared Statements
- CSRF Protection และ Session-based Authentication
- Role-based Access Control (RBAC) และ Session Regeneration
- Output Escaping, Booking Ownership Verification และ Server-side Input Validation
- Environment Variables สำหรับข้อมูลเชื่อมต่อฐานข้อมูล

## การทดสอบระบบ

มีชุดทดสอบอัตโนมัติสำหรับตรวจสอบการจอง การหมดอายุ การคืนที่นั่ง และความถูกต้องของข้อมูล

```bash
php tests/run_regression.php
```

ควรใช้ฐานข้อมูลสำหรับทดสอบแยกจากฐานข้อมูลจริง

## การติดตั้งบนเครื่อง (Local Installation)

ต้องการ PHP 8.2 ขึ้นไป, PDO MySQL และ MySQL หรือ MariaDB ที่รองรับ

1. Clone Repository

```bash
git clone https://github.com/Sc4ll0pS/SiamFilm.git
cd SiamFilm
```

2. สร้างฐานข้อมูล `siamfilm` และ Import `database/schema.sql` ตามด้วย `database/seed.sql` แล้วใช้ Migration ที่จำเป็นตามสถานะฐานข้อมูล
3. คัดลอก `.env.example` เป็น `.env` และตั้งค่าการเชื่อมต่อฐานข้อมูล
4. เปิด PHP Built-in Server

```bash
php -S localhost:8000 -t public public/router.php
```

สำหรับ Windows + XAMPP สามารถใช้ `C:\xampp\php\php.exe` แทน `php` ได้ เปิด http://localhost:8000 หรือกำหนด Apache DocumentRoot ให้ชี้ไปยัง `public/` พร้อมเปิด mod_rewrite

## การนำระบบขึ้น Cloud (Deployment)

```text
GitHub Repository
        ↓
Railway Deployment
        ↓
Docker Container (PHP + Apache)
        ↓
MySQL Database Service
```

Application และ Database ทำงานแยก Service โดยกำหนดการเชื่อมต่อผ่าน Environment Variables ได้แก่ DB_HOST, DB_PORT, DB_NAME, DB_USER และ DB_PASS หรือ MYSQL_URL ระบบรองรับ Dynamic Port Configuration และ Serverless เพื่อลดการใช้ทรัพยากรช่วงไม่มีผู้ใช้งาน

## เอกสารประกอบ

- [Application Architecture](docs/ARCHITECTURE.md)
- [API Documentation](docs/API.md)
- [Developer Guide](docs/DEVELOPMENT.md)
- [เอกสารข้อกำหนดระบบ](docs/requirements_specification.md)

## แนวทางการพัฒนา

โปรเจกต์นี้จัดทำเพื่อประยุกต์ความรู้ด้านการพัฒนาเว็บ ฐานข้อมูล และวิศวกรรมซอฟต์แวร์ โดยใช้ AI Coding Agent ช่วยพัฒนา Refactor ตรวจสอบข้อผิดพลาด และสร้างชุดทดสอบอัตโนมัติ ผู้พัฒนาเป็นผู้กำหนด Requirements ควบคุมการเปลี่ยนแปลง ตรวจสอบผลลัพธ์ และทดสอบการใช้งานจริง

## ข้อจำกัดความรับผิดชอบ

SiamFilm เป็นโปรเจกต์เพื่อการศึกษาและสาธิต ไม่เกี่ยวข้องกับผู้ให้บริการโรงภาพยนตร์เชิงพาณิชย์ ระบบชำระเงินทั้งหมดเป็นการจำลอง ไม่มีการเรียกเก็บเงินจริง บัญชี Demo ไม่ควรนำไปใช้ในระบบ Production ที่มีข้อมูลหรือธุรกรรมจริง
