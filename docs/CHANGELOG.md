# CHANGELOG
## RDU Dashboard — โรงพยาบาลเชียงกลาง จังหวัดน่าน

---

## [Unreleased]

### Changed
- หน้า `/dashboard` ปรับเป็นแบบ Executive Hub: hero, ตัวกรอง, แถบสรุป 10 ช่อง, กราฟแนวโน้มรายเดือนรายตัวชี้วัด, โดนัทสถานะ, ตารางทุกตัวชี้วัด, heatmap KPI × เดือน และรายการต้องดูก่อน (SVG ฝั่งเซิร์ฟเวอร์ ไม่ใช้ Chart.js)
- Sidebar แสดงชื่อย่อของตัวชี้วัด (`config/rdu.php` → `kpi_short_names`) ขึ้นบรรทัดใหม่ได้ 2 บรรทัด แทนชื่อเต็มที่ถูกตัดเป็น "…"

### Added
- KPI04 ในหน้า "เคสที่ต้องทบทวน": ผลประเมินตามเกณฑ์ (ฉบับร่าง) ของทุกเคส กรองตามผลและกลุ่มโรคได้ พร้อมข้อความที่ใช้ตัดสินในหน้าต่างรายละเอียด (ADR 0010)
- `RduCalculationService::getOverviewTrends()` — ผลรายเดือนของทุก KPI ทั้งปีงบในหนึ่ง query (ไม่นับเดือนที่ยังมาไม่ถึง)
- Initial project specification
- Database security requirements (Read-Only enforcement)
- XAMPP environment configuration (replaced Docker)
- JSON-based database configuration with password encryption
- 12-phase development roadmap
- Security acceptance test checklist

---

## Version History

| Version | Date | Description |
|---|---|---|
| 0.1.0 | - | Initial specification draft |

---

*รูปแบบ: [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)*
