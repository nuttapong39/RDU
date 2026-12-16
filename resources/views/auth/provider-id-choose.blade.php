<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เลือกบัญชี | RDU Dashboard{{ $facility['configured'] ? ' - '.$facility['name'] : '' }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'IBM Plex Sans Thai',system-ui,sans-serif;color:#1f2937;line-height:1.6;min-height:100vh;min-height:100dvh;display:grid;place-items:center;padding:20px;
  background:linear-gradient(155deg,#ede9fe 0%,#f7f5ff 32%,#ffffff 58%,#eef2ff 100%) fixed}
main{width:100%;max-width:440px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:32px 28px;box-shadow:0 1px 3px rgba(76,29,149,.06),0 16px 40px -18px rgba(76,29,149,.22)}
h1{font-size:21px}
p{font-size:13.5px;color:#4b5563;margin:2px 0 18px}
.alert{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px 12px;border-radius:6px}
button{display:block;width:100%;text-align:left;font:inherit;background:#fff;border:1px solid #c4b5fd;border-radius:8px;padding:12px 14px;margin-bottom:10px;cursor:pointer}
button:hover{background:#f5f3ff}
button:focus-visible,a:focus-visible{outline:3px solid #a78bfa;outline-offset:2px}
button b{display:block;font-weight:600;overflow-wrap:anywhere}
button span{font-size:13px;color:#4b5563;overflow-wrap:anywhere}
a{display:inline-block;margin-top:8px;font-size:13.5px;color:#6d28d9}
</style>
</head>
<body>
<main>
  <h1>เลือกบัญชีที่จะใช้</h1>
  <p>ท่านมีบัญชี HOSxP ที่ใช้งานอยู่มากกว่าหนึ่งบัญชี</p>
  @if($errors->any())
    <p class="alert" role="alert">{{ $errors->first() }}</p>
  @endif
  <form method="POST" action="{{ route('provider-id.pick') }}">
    @csrf
    @foreach($accounts as $account)
      <button type="submit" name="username" value="{{ $account['username'] }}"><b>{{ $account['name'] }}</b><span>ชื่อผู้ใช้ {{ $account['username'] }}</span></button>
    @endforeach
  </form>
  <a href="{{ route('login') }}">กลับหน้าเข้าสู่ระบบ</a>
</main>
</body>
</html>
