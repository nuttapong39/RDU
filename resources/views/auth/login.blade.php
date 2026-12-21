{{-- The same page for every hospital: whatever names one comes from the facility profile (CONTEXT.md: ข้อมูลสถานบริการ).
     The one exception is the developer credit in the footer, kept on purpose. --}}
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เข้าสู่ระบบ | RDU Dashboard{{ $facility['configured'] ? ' - '.$facility['name'] : '' }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
/* Same violet as inside the system (resources/css/app.css --brand-*) */
:root{--brand:#7c3aed;--brand-hover:#6d28d9;--brand-dark:#4c1d95;--ink:#1f2937;--muted:#4b5563;--line:#e5e7eb;--panel-line:#c9bafa}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'IBM Plex Sans Thai',system-ui,sans-serif;color:var(--ink);line-height:1.6;-webkit-font-smoothing:antialiased;
  background:linear-gradient(155deg,#ede9fe 0%,#f7f5ff 32%,#ffffff 58%,#eef2ff 100%) fixed;
  min-height:100vh;min-height:100dvh;display:flex;flex-direction:column}
main{flex:1;display:flex;align-items:center;justify-content:center;padding:32px 20px}
.panel{width:100%;max-width:980px;display:grid;grid-template-columns:1.1fr 1fr;background:#fff;border:1px solid var(--line);
  border-radius:12px;overflow:hidden;box-shadow:0 1px 3px rgba(76,29,149,.06),0 16px 40px -18px rgba(76,29,149,.22)}

/* Which system, of which hospital */
.identity{background:linear-gradient(165deg,#e6defd,#d3c4fb);border-right:1px solid var(--panel-line);padding:44px 40px;
  display:flex;flex-direction:column;align-items:center;text-align:center}
.logo{width:160px;height:160px;flex:none;border-radius:50%;background:#fff;border:1px solid #ddd6fe;padding:8px;display:grid;place-items:center;overflow:hidden}
.logo img,.logo svg{width:100%;height:100%;object-fit:contain;border-radius:50%}
.hospital{font-size:20px;font-weight:600;margin-top:16px;color:var(--brand-dark)}
.rule{width:80px;height:3px;background:var(--brand);border-radius:2px;margin:20px 0}
.identity h1{font-size:25px;font-weight:700;line-height:1.4;color:var(--brand-dark)}
.en{font-size:12.5px;letter-spacing:1.2px;text-transform:uppercase;color:#5b21b6;margin-top:6px}
.lead{font-size:14px;color:#374151;margin-top:16px;max-width:380px}

/* Statuses only, never figures (CONTEXT.md: ภาพสถานะล่าสุด) */
.status{margin-top:auto;padding-top:28px;width:100%}
.status-title{font-size:12.5px;color:#374151;margin-bottom:8px}
.status ul{list-style:none;display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);border:1px solid #c4b5fd;border-radius:8px;background:#fff}
.status li{display:flex;flex-direction:column-reverse;justify-content:flex-end;padding:8px 4px;border-left:1px solid #ede9fe;font-size:11.5px;line-height:1.4}
.status li:first-child{border-left:0}
.status b{font-size:20px;line-height:1.3}
.status i{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px}
.st-pass i{background:#22c55e}.st-warning i{background:#f59e0b}.st-fail i{background:#ef4444}.st-na i{background:#9ca3af}.st-not_configured i{background:#cbd5e1}
.asof{font-size:11px;color:#374151;margin-top:6px}

/* Sign-in form */
.form{padding:44px 44px 36px;display:flex;flex-direction:column;justify-content:center}
.form h2{font-size:22px;font-weight:700}
.sub{font-size:13.5px;color:var(--muted);margin:2px 0 24px}
.alert{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:13px;padding:10px 12px;border-radius:6px;margin-bottom:16px}
.notice{background:#eef2ff;border:1px solid #c7d2fe;color:#3730a3;font-size:13px;padding:10px 12px;border-radius:6px;margin-bottom:16px}
label.field{display:block;font-size:13.5px;font-weight:600;margin-bottom:6px}
input[type=text],input[type=password]{width:100%;height:44px;padding:0 12px;border:1px solid #d1d5db;border-radius:6px;font:inherit;font-size:14.5px;color:var(--ink);background:#fff;margin-bottom:16px}
input[type=text]:focus,input[type=password]:focus{outline:3px solid #ddd6fe;border-color:var(--brand)}
input.is-error{border-color:#f87171;background:#fff5f5}
.pw{position:relative}
.pw input{padding-right:64px}
.pw button{position:absolute;right:6px;top:7px;height:30px;padding:0 10px;border:0;border-radius:4px;background:none;color:var(--brand-hover);font:inherit;font-size:13px;cursor:pointer}
.remember{display:flex;align-items:center;gap:8px;font-size:13.5px;color:var(--muted);margin-bottom:20px;cursor:pointer}
.remember input{width:16px;height:16px;accent-color:var(--brand)}
.submit{width:100%;height:46px;border:0;border-radius:6px;background:var(--brand);color:#fff;font:inherit;font-size:15px;font-weight:600;cursor:pointer}
.submit:hover{background:var(--brand-hover)}
.or{display:flex;align-items:center;gap:12px;margin:18px 0 14px;font-size:12.5px;color:var(--muted)}
.or::before,.or::after{content:"";flex:1;border-top:1px solid var(--line)}
/* The gold of the logo on it: glows at rest, lifts off the card under the pointer */
.provider{display:flex;justify-content:center;border:1.5px solid #e5b93c;border-radius:8px;padding:9px 14px;background:#fff;
  box-shadow:0 0 0 3px rgba(240,200,80,.16),0 0 14px rgba(234,179,8,.34);transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}
.provider:hover{border-color:#d4a017;transform:translateY(-3px);
  box-shadow:0 0 0 3px rgba(240,200,80,.28),0 0 22px rgba(234,179,8,.5),0 12px 20px -8px rgba(120,84,0,.38),inset 0 1px 0 #fff,inset 0 -3px 0 rgba(212,160,23,.2)}
.provider:active{transform:translateY(0);box-shadow:0 0 0 3px rgba(240,200,80,.28),0 0 12px rgba(234,179,8,.4),inset 0 2px 4px rgba(120,84,0,.16)}
@media(prefers-reduced-motion:reduce){.provider{transition:none}.provider:hover{transform:none}}
.provider img{display:block;width:auto;height:52px}
.provider:focus-visible,button:focus-visible,.remember input:focus-visible{outline:3px solid #a78bfa;outline-offset:2px}
.notice{margin-top:20px;padding:10px 12px;border:1px solid var(--line);border-left:3px solid var(--brand);border-radius:4px;background:#f9fafb;font-size:12.5px;color:var(--muted)}
.contact{margin-top:14px;font-size:12.5px;color:var(--muted);text-align:center;overflow-wrap:anywhere}

footer{border-top:1px solid var(--line);background:#fff;padding:10px 20px;display:flex;flex-wrap:wrap;justify-content:center;gap:2px 24px;text-align:center;font-size:11.5px;color:var(--muted)}

@media(max-width:760px){
  main{padding:0;align-items:stretch}
  .panel{grid-template-columns:1fr;border:0;border-radius:0;box-shadow:none;align-content:start}
  .identity{padding:24px 20px;border-right:0;border-bottom:1px solid var(--panel-line)}
  .logo{width:104px;height:104px;padding:6px}
  .hospital{font-size:17px;margin-top:10px}
  .rule{margin:12px 0}
  .identity h1{font-size:19px}
  .lead{display:none}
  .status{padding-top:18px}
  .form{padding:28px 20px}
}
</style>
@if(app(\App\Services\FontService::class)->isCustomized())
@include('partials.fonts')
<style>body{font-family:var(--font-sans)}</style>
@endif
</head>
<body>
<main>
  <div class="panel">
    <section class="identity">
      <div class="logo">
        <x-facility-logo :facility="$facility" />
      </div>
      @if($facility['configured'])
        <div class="hospital">{{ $facility['title'] }}</div>
      @endif
      <div class="rule" aria-hidden="true"></div>
      <h1>ระบบติดตามตัวชี้วัด<br>การใช้ยาอย่างสมเหตุผล</h1>
      <div class="en">Rational Drug Use (RDU) Dashboard</div>
      <p class="lead">ติดตามผลการดำเนินงานตามตัวชี้วัดการใช้ยาอย่างสมเหตุผลของโรงพยาบาล จากข้อมูลในระบบ HOSxP</p>

      {{-- Nothing to say when no KPI has any data: never computed this year, or HOSxP could not be read --}}
      @php $counts = $snapshot['counts']; @endphp
      @if($snapshot['takenAtText'] && $counts['na'] < count($snapshot['kpis']))
        <div class="status" data-login-status>
          <p class="status-title">สถานะ {{ count($snapshot['kpis']) }} ตัวชี้วัด ปีงบประมาณปัจจุบัน</p>
          <ul>
            @foreach(['pass' => 'ผ่านเกณฑ์', 'warning' => 'ใกล้เป้าหมาย', 'fail' => 'ไม่ผ่านเกณฑ์', 'na' => 'ไม่มีข้อมูล', 'not_configured' => 'ยังไม่ตั้งค่า'] as $status => $label)
              @if($status !== 'not_configured' || ($counts[$status] ?? 0) > 0)
                {{-- Label first for screen readers; the CSS puts the number on top --}}
                <li class="st-{{ $status }}"><span><i aria-hidden="true"></i>{{ $label }}</span> <b>{{ $counts[$status] }}</b></li>
              @endif
            @endforeach
          </ul>
          <p class="asof">สถานะ ณ {{ $snapshot['takenAtText'] }} · อัปเดตเมื่อมีผู้เปิดหน้าภาพรวม</p>
        </div>
      @endif
    </section>

    <section class="form">
      <h2>เข้าสู่ระบบ</h2>
      <p class="sub">ใช้ชื่อผู้ใช้และรหัสผ่าน HOSxP</p>

      @if(session('info'))
        <div class="notice" role="status">{{ session('info') }}</div>
      @endif

      @if($errors->any())
        <div class="alert" id="login-error" role="alert">{{ $errors->first() }}</div>
      @endif

      <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <label class="field" for="username">ชื่อผู้ใช้งาน</label>
        <input type="text" id="username" name="username" value="{{ old('username') }}" autocomplete="username" autofocus required
               @error('username') class="is-error" aria-invalid="true" aria-describedby="login-error" @enderror>

        <label class="field" for="password">รหัสผ่าน</label>
        <div class="pw">
          <input type="password" id="password" name="password" autocomplete="current-password" required>
          <button type="button" id="togglePassword" aria-label="แสดงรหัสผ่าน">แสดง</button>
        </div>

        <label class="remember"><input type="checkbox" name="remember"> จดจำการเข้าสู่ระบบ</label>

        <button type="submit" class="submit">เข้าสู่ระบบ</button>
      </form>

      {{-- A second way in, when an admin has switched it on (ADR 0008) --}}
      @if($offersProviderId)
        <p class="or">หรือ</p>
        <a class="provider" href="{{ route('provider-id.start') }}">
          <img src="{{ asset('images/provider-id.png') }}" alt="เข้าสู่ระบบด้วย Provider ID" width="133" height="52">
        </a>
      @endif

      <p class="notice">สำหรับเจ้าหน้าที่ที่ได้รับอนุญาตเท่านั้น<br>ห้ามเปิดเผยข้อมูลผู้ป่วยโดยไม่มีสิทธิ์</p>
      <p class="contact">
        พบปัญหาการเข้าใช้งาน ติดต่อ{{ $facility['contactUnit'] !== '' ? $facility['contactUnit'] : 'ผู้ดูแลระบบของโรงพยาบาล' }}
        @if($facility['contactPhone'] !== '')
          <br>โทร. {{ $facility['contactPhone'] }}
        @endif
      </p>
    </section>
  </div>
</main>

<footer>
  <span>&copy; {{ now()->year + 543 }} {{ $facility['configured'] ? $facility['title'].' | ' : '' }}RDU Dashboard{{ config('rdu.version') !== '' ? ' รุ่น '.config('rdu.version') : '' }}</span>
  <span>พัฒนาโดย นายณัฐพงษ์ นิลคง นักวิชาการคอมพิวเตอร์ งานเทคโนโลยีสารสนเทศ รพ.เชียงกลาง</span>
</footer>

<script>
(function () {
    const btn = document.getElementById('togglePassword');
    const input = document.getElementById('password');
    btn.addEventListener('click', function () {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'ซ่อน' : 'แสดง';
        btn.setAttribute('aria-label', show ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
    });
})();
</script>
</body>
</html>
