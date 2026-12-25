# CLAUDE.md — RDU Dashboard
## โรงพยาบาลเชียงกลาง จังหวัดน่าน

ระบบ **RDU Dashboard** (Rational Drug Use) ติดตาม 12 ตัวชี้วัดการใช้ยาอย่างสมเหตุผล (รหัส KPI01–KPI13 ไม่มี KPI06 ซึ่งตัดออก 2026-10-17)
พัฒนาด้วย Laravel บน XAMPP (dev) ใช้งานจริงบน server AlmaLinux (production) เชื่อมต่อ HOSxP Database แบบ **อ่านอย่างเดียวเท่านั้น**

---

## Technology Stack

| Layer | Technology |
|---|---|
| Web Server | Dev: Apache (XAMPP, Windows) · Production: nginx + PHP-FPM (AlmaLinux 9, Proxmox LXC) — ไม่ใช้ Docker |
| Backend | Laravel 12 (PHP 8.2+ — dev 8.2, production 8.3) |
| Frontend | Blade + Chart.js |
| Application DB | PostgreSQL (`rdu_dashboard`) บน dev/เชียงกลาง · SQLite ในแพ็กเกจ Windows ของโรงพยาบาลอื่น (ADR 0005) — โค้ดฝั่งแอปต้องเขียนให้ใช้ได้ทั้งสองแบบ ส่วนคำสั่ง SQL ฝั่ง HOSxP เป็น PostgreSQL เท่านั้น |
| Hospital DB | HOSxP / PostgreSQL — **SELECT ONLY** |
| Tools | Composer, Node.js, NPM |

---

## ⚠️ Critical Security Rules — อ่านก่อนเขียน Code ทุกครั้ง

### HOSxP Database = READ ONLY อย่างเด็ดขาด

Connection `rdu` เชื่อมต่อ HOSxP — ห้ามใช้คำสั่งเหล่านี้:

```php
// ❌ ห้ามเด็ดขาดบน connection 'rdu'
create() / insert() / insertGetId() / update() / updateOrInsert()
upsert() / delete() / destroy() / truncate() / save() / createOrUpdate()
increment() / decrement()
```

```sql
-- ❌ ห้ามเด็ดขาด
INSERT / UPDATE / DELETE / CREATE / ALTER / DROP / TRUNCATE / REPLACE
```

อนุญาตเฉพาะ:

```php
// ✅ บน connection 'rdu'
select() / get() / first() / find() / where() / whereIn() / whereBetween()
join() / leftJoin() / groupBy() / orderBy() / having()
count() / sum() / avg() / min() / max() / exists() / paginate()
```

### ⛔ การลบทุกชนิด ต้องขออนุญาตผู้ใช้ก่อนทุกครั้ง — ห้ามทำเองโดยเด็ดขาด

ก่อนสั่งงานใดๆ ที่**ลบ**ข้อมูล ต้องบอกผู้ใช้ว่าจะลบอะไร และรอให้ผู้ใช้ตอบอนุญาตชัดเจนก่อนทุกครั้ง แม้เป็นส่วนหนึ่งของงานที่อนุมัติไว้แล้ว
ครอบคลุม:
- ลบไฟล์หรือโฟลเดอร์ (`rm`, `unlink`, `Remove-Item`, `File::delete`, ลบไฟล์ผ่าน editor)
- คำสั่ง `DELETE` / `TRUNCATE` / `DROP` บนฐานข้อมูลใดก็ตาม (รวม `rdu_dashboard`), `migrate:fresh`, `migrate:rollback`, `db:wipe`
- คำสั่ง git ที่ทิ้งงาน (`reset --hard`, `clean`, `checkout -- .`, `restore`, `branch -D`, `stash drop`, force push)
- `cache:clear` / `view:clear` / `config:clear` ไม่นับเป็นการลบข้อมูล ใช้ได้ตามปกติ
- **การรันชุดทดสอบ (`php artisan test`) ที่มี test สร้าง/ลบไฟล์จริง** — ตรวจก่อนว่าทุก test ใช้ storage ชั่วคราว
  (`tests/TestCase.php` ตั้งไว้แล้ว) ถ้าไม่แน่ใจให้ถามก่อน

เหตุผล: เคยเกิดเหตุ 2 ครั้ง (2026-09-23 และ 2026-09-25) ที่การรัน test ลบไฟล์ `rdu_database.json` ตัวจริง ทำให้ระบบเชื่อม HOSxP ไม่ได้และ login ไม่ได้

### กฎเพิ่มเติมที่ห้ามละเมิด

- **ห้าม `php artisan migrate` บน HOSxP** — Migration ใช้กับ `rdu_dashboard` เท่านั้น
- **ห้าม Hard-code Credential** — ทุก DB config เก็บใน `storage/app/private/config/rdu_database.json`
- **ห้าม Plain-text Password** — ต้อง Encrypt ก่อนบันทึก JSON เสมอ
- **ห้ามให้ `rdu_database.json` อยู่ใน `public/`** — และต้องอยู่ใน `.gitignore`
- **ห้าม Controller ยิง Query HOSxP โดยตรง** — ต้องผ่าน `RduQueryService` เท่านั้น
- **AI อ่านข้อมูลทางคลินิกได้ แต่ห้ามอ่านชื่อผู้ป่วยและ HN** (ผู้ใช้สั่ง 2026-12-25) — สคริปต์ตรวจสอบต้องไม่ดึงชื่อ/HN/VN และต้องปิดทับชื่อกับเลขยาวในข้อความก่อนแสดงผล,
  ห้ามจับภาพหน้ารายการเคสหรือหน้าต่างเคสจริงบน UAT (เห็นชื่อและ HN) ให้หน้าเว็บตอบกลับเป็นจำนวนหรือใช่/ไม่ใช่ และดูหน้าตาด้วยเคสสมมติ,
  ห้ามนำข้อความจากบันทึกจริงไปใส่ใน test, เอกสาร หรือ commit เพราะ repo บน GitHub เป็น public

---

## Database Connections

```php
DB::connection('pgsql')   // RDU Application DB — อ่าน-เขียนได้
DB::connection('rdu')     // HOSxP Hospital DB  — SELECT เท่านั้น
```

Two layers of protection:
1. **Laravel layer** — `ReadonlyHosxpModel` throws `ReadonlyDatabaseException` หากมี write
2. **PostgreSQL layer** — DB user `rdu_readonly` มี `SELECT` privilege เท่านั้น

---

## Directory Structure

```
app/
├── DataSources/
│   ├── RduDataSourceInterface.php
│   ├── MockRduDataSource.php        ← ใช้ใน Testing
│   └── HosxpRduDataSource.php
├── Database/
│   ├── ReadonlyConnection.php
│   └── RduDatabaseConnectionFactory.php
├── Models/
│   ├── Hosxp/
│   │   ├── ReadonlyHosxpModel.php   ← Base model ทุก HOSxP model ต้อง extend นี้
│   │   ├── HosxpPatient.php
│   │   ├── HosxpVisit.php
│   │   ├── HosxpDrug.php
│   │   └── HosxpDiagnosis.php
│   ├── RduIndicator.php
│   ├── RduIndicatorResult.php
│   └── AuditLog.php
├── Services/
│   ├── RduQueryService.php          ← จุดเดียวที่ Query HOSxP
│   ├── RduCalculationService.php    ← คำนวณ KPI
│   └── DatabaseConfigService.php   ← อ่าน/เขียน JSON Config
├── Http/
│   ├── Controllers/Admin/
│   │   └── DatabaseConfigController.php
│   └── Requests/
│       └── DatabaseConfigRequest.php
└── Exceptions/
    └── ReadonlyDatabaseException.php

storage/app/private/config/
└── rdu_database.json                ← ห้ามอยู่ public/, ห้าม commit

docs/
├── PROJECT-SPECIFICATION.md
├── ARCHITECTURE.md
├── DATABASE-SECURITY.md
├── DATABASE-CONFIGURATION.md
├── KPI-SPECIFICATION.md
├── UI-UX-SPECIFICATION.md
├── TESTING-STRATEGY.md
└── DEVELOPMENT-PHASES.md
```

---

## Data Flow

```
HOSxP (PostgreSQL)
  ↓ SELECT ONLY
RduDataSource → RduQueryService → RduCalculationService → Cache → Controller → Blade → Chart.js
```

```
Admin → Config Page → DatabaseConfigService → Validate → Encrypt → JSON → TestConnection → VerifyReadOnly → AuditLog
```

---

## JSON Config Structure (HOSxP Connection)

```json
{
    "driver": "pgsql",
    "host": "...",
    "port": 5432,
    "database": "hosxp",
    "schema": "public",
    "username": "rdu_readonly",
    "password": "ENCRYPTED_VALUE",
    "charset": "utf8",
    "readonly": true
}
```

---

## Coding Conventions

- HOSxP Model ทุกตัวต้อง `extend ReadonlyHosxpModel` — ห้าม extend `Model` โดยตรง
- Query HOSxP ทุกอย่างต้องผ่าน `RduQueryService` — ห้าม Query จาก Controller
- `DatabaseConfigService` เท่านั้นที่อ่าน/เขียน JSON — ห้าม Controller อ่านโดยตรง
- Password ต้อง Encrypt ด้วย Laravel Encryption ก่อนบันทึก และ Decrypt เมื่อใช้งาน
- ห้ามแสดง Password ใน Response, Error Message, หรือ Log
- **ห้ามฝัง icode/รหัสยา หรือชื่อ/รหัสโรงพยาบาลในโค้ด** — รหัสยาอ่านจากชุดรหัสยา (`DrugCodeSetService`, `UsesDrugCodeSets`, ADR 0004) ชื่อ/จังหวัด/hospcode/โลโก้อ่านจาก `FacilityProfileService`
  (ตัวแปร `$facility` ใน view) — โปรเจกต์นี้ใช้ร่วมกับหลายโรงพยาบาล
- **KPI ใหม่ทุกตัวต้องทำตาม `docs/KPI-REFERENCE-IMPLEMENTATION.md`** — KPI01, KPI03, KPI04, KPI05 คือแบบอ้างอิง
  (query class, reference SQL, key ของข้อมูลรายกรณี, การลงทะเบียน และหน้าแสดงผล) อ่านก่อนเริ่มทุกครั้ง

---

## Testing Requirements

ทุก Phase ต้องผ่าน: `PLAN → IMPLEMENT → TEST → SECURITY REVIEW → PERFORMANCE REVIEW → REFACTOR → TEST AGAIN`

**ห้ามเข้า Phase ถัดไปหาก Test ยังไม่ผ่าน**

**แก้ไข UI (Blade/CSS/JS) ต้องตรวจในเบราว์เซอร์ด้วย Claude in Chrome ทุกครั้ง** บน UAT (`http://192.168.1.25/RDU/public`, rebuild assets ด้วย `npx vite build --emptyOutDir=false`) — เปิดหน้าจริง ลองใช้งาน ดู console error และจอแคบ; การรัน test อย่างเดียวไม่พอ ห้ามกรอกรหัสผ่าน/ส่งฟอร์ม login เอง

Read-Only Tests ที่ต้องผ่านก่อน Production:

| Test | Expected |
|---|---|
| SELECT บน `rdu` | PASS |
| INSERT บน `rdu` | BLOCK |
| UPDATE บน `rdu` | BLOCK |
| DELETE บน `rdu` | BLOCK |
| CREATE TABLE บน `rdu` | BLOCK |
| DROP TABLE บน `rdu` | BLOCK |

---

## Development Phases

| Phase | เนื้อหา |
|---|---|
| 0 | Architecture & Security Planning |
| 1 | XAMPP Foundation (Apache, PHP, PostgreSQL) |
| 2 | Application Database (`rdu_dashboard`) |
| 3 | Read-Only Database Layer |
| 4 | JSON Database Configuration |
| 5 | Dashboard Foundation (Sidebar, Overview, 13 KPI) |
| 6 | KPI Engine (Calculation Service) |
| 7 | KPI Detail Pages |
| 8 | Reports (Excel, CSV, PDF) |
| 9 | Security Audit |
| 10 | Performance Optimization |
| 11 | Full QA |
| 12 | Final Refactor |

---

## Environments & Deploy

| | Dev (เครื่องนี้) | Production |
|---|---|---|
| ที่อยู่ | `C:\xampp\htdocs\RDU` | `dashboard-srv` 192.168.1.244 · `/var/www/rdu` · `http://rdu.ckhospital.local` |
| ใช้ทำ | แก้โค้ด + รัน test | รับโค้ดจาก GitHub ด้วย `./scripts/deploy.sh` เท่านั้น |

- ทางเดียวที่โค้ดไปถึง production: commit → `git push origin main` → บน server `./scripts/deploy.sh` (แก้โค้ดที่เครื่อง dev เสมอ)
- `php artisan test` รันบนเครื่อง dev เท่านั้น — production ติดตั้งแบบ `--no-dev`
- **การเชื่อม HOSxP ถูกสร้างตอนใช้งานครั้งแรก** (`DB::extend('rdu', …)` ใน `AppServiceProvider`) — ข้อมูลจาก `rdu_database.json`
  ต้องไม่ถูกใส่ลง `config()` ตอน boot เพราะ `config:cache` จะเขียนรหัส HOSxP ที่ถอดแล้วลง `bootstrap/cache/config.php`
  และ artisan บน server (รันเป็น `nuttapong`) อ่านไฟล์นั้นไม่ได้ (เป็นของ `nginx`, สิทธิ์ 600)
- ติดตั้ง server ใหม่: `docs/SERVER-SETUP-ALMALINUX.md` · ขั้นตอน dev/deploy/ปัญหาที่เคยเจอ: `DEPLOYMENT.md`

---

## Docs Reference

| เรื่อง | ไฟล์ |
|---|---|
| Architecture & Data Flow | `docs/ARCHITECTURE.md` |
| Security Rules (ละเอียด) | `docs/DATABASE-SECURITY.md` |
| DB Config & JSON | `docs/DATABASE-CONFIGURATION.md` |
| KPI Specification | `docs/KPI-SPECIFICATION.md` |
| KPI Reference Implementation (แบบอ้างอิง KPI ใหม่) | `docs/KPI-REFERENCE-IMPLEMENTATION.md` |
| UI/UX Design | `docs/UI-UX-SPECIFICATION.md` |
| Testing Strategy | `docs/TESTING-STRATEGY.md` |
| Phase Roadmap | `docs/DEVELOPMENT-PHASES.md` |
| แพ็กเกจติดตั้ง Windows + ตัวช่วยติดตั้ง + ผู้ดูแลระบบในฐานข้อมูล (แผน/ADR) | `docs/plans/installable-package.md`, `docs/adr/0005-*.md`, `docs/adr/0006-*.md` |
| ผลประเมินตามเกณฑ์ของ KPI04 ในหน้าเคสที่ต้องทบทวน (แผน/ADR) | `docs/plans/kpi04-criteria-assessment.md`, `docs/adr/0010-*.md` |
| ชุดรหัสยา + ข้อมูลสถานบริการ (แผน/ADR) | `docs/plans/drug-code-sets-and-facility-profile.md`, `docs/adr/0004-*.md` |
| Dev → Production deploy, ปัญหาที่เคยเจอ | `DEPLOYMENT.md` |
| ติดตั้ง production server (AlmaLinux) | `docs/SERVER-SETUP-ALMALINUX.md` |

---

## Agent skills

### Issue tracker

Issue และ spec เป็นไฟล์ markdown ใน `.scratch/` (ไม่ขึ้น git เพราะ repo เป็น public). See `docs/agents/issue-tracker.md`.

### Triage labels

ใช้ป้ายมาตรฐานห้าป้าย. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `CONTEXT.md` + `docs/adr/` ที่ root. See `docs/agents/domain.md`.
