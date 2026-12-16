# จุดรับทะเบียนการติดตั้ง

## 1. วางบนเว็บไซต์โรงพยาบาล (ต้องเป็น HTTPS และรัน PHP ได้)

1. อัปโหลดทั้งโฟลเดอร์คู่มือ (`dist/rdu-install-guide/`) ไปที่ `project/RDU/` ซึ่งมี `rdu-registry.php` อยู่แล้ว
2. ในโฟลเดอร์เดียวกัน สร้างไฟล์ `rdu-registry-config.php` (ตั้งรหัสอ่านเองเป็นข้อความสุ่มยาว ๆ และห้ามนำขึ้น GitHub)

   ```php
   <?php return ['read_key' => 'ใส่ข้อความสุ่มยาวอย่างน้อย 32 ตัว'];
   ```
3. ให้ PHP เขียนไฟล์ในโฟลเดอร์นี้ได้
4. เปิด `https://ckhospital.net/project/RDU/rdu-registry.php` ในเบราว์เซอร์ ต้องได้ `{"error":"forbidden"}` (แปลว่าทำงานแล้ว)

## 2. ตั้งค่าเครื่องที่จะดูรายชื่อ (เชียงกลาง)

เพิ่มใน `.env` แล้วรัน `php artisan config:cache`

```
RDU_REGISTRY_URL=https://ckhospital.net/project/RDU/rdu-registry.php
RDU_REGISTRY_KEY=รหัสเดียวกับใน rdu-registry-config.php
```

เมนู "ทะเบียนการติดตั้ง" จะขึ้นให้ผู้ดูแลระบบ

## 3. ให้เชียงกลาง (Linux) รายงานตัว

```
17 */2 * * * cd /var/www/rdu && php artisan rdu:check-in >/dev/null 2>&1
```

เชียงกลางไม่มีเลขรุ่น (ติดตั้งจาก git) คอลัมน์รุ่นจึงเป็น "—"

## โรงพยาบาลอื่น

ไม่ต้องตั้งอะไร ที่อยู่จุดรับฝังมากับตัวติดตั้ง (`config/rdu.php` → `registry.url`) ต้องใส่ก่อน build
