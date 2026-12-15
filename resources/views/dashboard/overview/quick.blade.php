<section class="ov-card" aria-labelledby="ov-quick-title">
    <div class="ov-card-h"><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">apps</span></span><h2 id="ov-quick-title">เมนูที่ใช้บ่อย</h2></div>
    <div class="ov-quick">
        <a href="{{ route('dashboard.counting-methods') }}"><span class="ov-tile sm"><span class="msi" aria-hidden="true">menu_book</span></span>วิธีนับทุกตัวชี้วัด</a>
        <a href="{{ route('drug-code-sets.index') }}"><span class="ov-tile sm"><span class="msi" aria-hidden="true">medication</span></span>ตั้งค่ารหัสยา</a>
        @can('manage-settings')
            <a href="{{ route('admin.database.show') }}"><span class="ov-tile sm"><span class="msi" aria-hidden="true">storage</span></span>ตั้งค่าฐานข้อมูล HOSxP</a>
            <a href="{{ route('admin.facility.show') }}"><span class="ov-tile sm"><span class="msi" aria-hidden="true">apartment</span></span>ข้อมูลสถานบริการ</a>
        @endcan
    </div>
</section>
