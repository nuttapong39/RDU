/* RDU Dashboard — mockup helpers: data derivations, tiny SVG charts, shared shell (sidebar + topbar). Mockup only. */
(function () {
  const D = window.RDU_DATA;
  const CAT = { Antibiotic: 'ยาปฏิชีวนะ', DrugQuality: 'คุณภาพยา', PatientSafety: 'ความปลอดภัย', ChronicDisease: 'โรคเรื้อรัง' };
  const CAT_ICON = { Antibiotic: 'medication', DrugQuality: 'prescriptions', PatientSafety: 'health_and_safety', ChronicDisease: 'bloodtype' };
  const ST = {
    pass:    { label: 'ผ่านเกณฑ์',    icon: 'check_circle', color: '#059669', cls: 'pass' },
    warning: { label: 'ใกล้เป้าหมาย', icon: 'error',        color: '#d97706', cls: 'warn' },
    fail:    { label: 'ไม่ผ่านเกณฑ์', icon: 'cancel',       color: '#dc2626', cls: 'fail' },
    na:      { label: 'ไม่มีข้อมูล',   icon: 'do_not_disturb_on', color: '#94a3b8', cls: 'na' },
  };
  const SMALL = 5;
  const K = D.kpi.map(k => Object.assign({}, k, {
    short: k.name.replace(/^ร้อยละ(ของ|จำนวนครั้ง|ผู้รับบริการ|ผู้ป่วย)?/, m => (m.length > 5 ? m.slice(5) : '')).trim() || k.name,
    small: k.den > 0 && k.den < SMALL,
  }));
  // Friendlier short names (mockup copy only — real names come from the indicator table)
  const SHORT = {
    KPI01: 'ยาปฏิชีวนะในบาดแผลจากอุบัติเหตุ (ทุกชนิดแผล)', KPI02: 'ยาปฏิชีวนะในบาดแผลสดจากอุบัติเหตุ',
    KPI03: 'ยาปฏิชีวนะในหญิงคลอดปกติครบกำหนด', KPI04: 'ยาปฏิชีวนะในโรคติดเชื้อทางเดินหายใจส่วนบน/หลอดลมอักเสบ (OPD)',
    KPI05: 'ยาปฏิชีวนะในโรคอุจจาระร่วงเฉียบพลัน', KPI07: 'ผู้ป่วยนอกที่ใช้ยา NSAIDs ซ้ำซ้อน',
    KPI08: 'ผู้ป่วยนอกโรคหืดที่ได้รับ Inhaled Corticosteroid', KPI09: 'ผู้ป่วยนอก CKD ระดับ 3+ ที่ได้รับ NSAIDs',
    KPI10: 'ผู้ป่วยเบาหวานที่ใช้ Metformin', KPI11: 'ผู้ป่วยเด็กติดเชื้อทางเดินหายใจที่ได้ยาน้ำ non-sedating',
    KPI12: 'ความดันฯ ที่ได้ RAS Blockade 2 ชนิดร่วมกัน', KPI13: 'ผู้ป่วยนอกสูงอายุที่ใช้ Long-acting Benzodiazepine',
  };
  K.forEach(k => { k.short = SHORT[k.code] || k.short; });

  const catOrder = ['Antibiotic', 'DrugQuality', 'PatientSafety', 'ChronicDisease'].filter(c => K.some(k => k.cat === c));
  const fmt = n => (n == null ? '—' : Number(n).toLocaleString('en-US'));
  const pc = n => (n == null ? '—' : n + '%');
  const gap = k => (k.pct == null ? null : (k.dir === 'higher' ? -(k.pct - k.target) : (k.pct - k.target)));
  const gapText = k => {
    const g = gap(k); if (g == null) return 'ยังไม่มีข้อมูลในช่วงนี้';
    const a = Math.abs(g).toFixed(1);
    if (g > 0) return (k.dir === 'higher' ? 'ต่ำกว่าเป้า ' : 'เกินเป้า ') + a + ' จุด';
    if (g === 0) return 'พอดีเป้า';
    return 'ดีกว่าเป้า ' + a + ' จุด';
  };
  const counts = list => { const c = { pass: 0, warning: 0, fail: 0, na: 0 }; (list || K).forEach(k => c[k.status]++); return c; };
  const attention = () => K.filter(k => k.status === 'fail' || k.status === 'warning')
    .sort((a, b) => ((a.status === 'fail' ? 0 : 1) - (b.status === 'fail' ? 0 : 1)) || (gap(b) - gap(a)));
  const monthsLabels = K[0].trend.map(t => t.m);
  const lastMonthIdx = (() => { let i = -1; K.forEach(k => k.trend.forEach((t, j) => { if (t.den > 0) i = Math.max(i, j); })); return i; })();
  const icon = (n, o) => `<span class="msi${o ? ' msi-o' : ''}" aria-hidden="true">${n}</span>`;
  const pill = s => `<span class="pill ${s}">${icon(ST[s].icon)}${ST[s].label}</span>`;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  /* cumulative series for a KPI: [{m, pct, cum, den}] */
  function series(k) {
    let cn = 0, cd = 0;
    return k.trend.map(t => { cn += t.num; cd += t.den; return { m: t.m, pct: t.pct, num: t.num, den: t.den, status: t.status, cum: cd ? +(cn * 100 / cd).toFixed(1) : null }; });
  }

  /* Monthly bars + cumulative line + dashed target line */
  function trendChart(k, w = 640, h = 270) {
    const s = series(k), pad = { l: 36, r: 12, t: 14, b: 30 };
    const vals = s.flatMap(x => [x.pct, x.cum]).filter(v => v != null).concat([k.target]);
    const mx = Math.max(10, Math.ceil(Math.max(...vals) * 1.18 / 10) * 10);
    const iw = w - pad.l - pad.r, ih = h - pad.t - pad.b, bw = iw / s.length;
    const y = v => pad.t + ih - (v / mx) * ih;
    let g = '';
    for (let i = 0; i <= 4; i++) { const v = mx / 4 * i; g += `<line x1="${pad.l}" x2="${w - pad.r}" y1="${y(v)}" y2="${y(v)}" stroke="#ece8f7"/><text x="${pad.l - 6}" y="${y(v) + 4}" text-anchor="end" font-size="11" fill="#8b87a3">${Math.round(v)}</text>`; }
    let bars = '', pts = [];
    s.forEach((x, i) => {
      const cx = pad.l + bw * i + bw / 2;
      g += `<text x="${cx}" y="${h - 9}" text-anchor="middle" font-size="11.5" fill="${x.den ? '#4b4766' : '#c2bfd6'}">${x.m}</text>`;
      if (x.pct != null) {
        const bh = Math.max(2, ih - (y(x.pct) - pad.t));
        bars += `<rect data-tip="${esc(x.m)}: ${x.pct}% (${fmt(x.num)}/${fmt(x.den)} ${esc(k.unit)})" x="${cx - bw * .26}" y="${y(x.pct)}" width="${bw * .52}" height="${bh}" rx="6" fill="#5b34a8"/>`;
        bars += `<text x="${cx}" y="${y(x.pct) - 5}" text-anchor="middle" font-size="11" font-weight="700" fill="#4c2a9c">${x.pct}</text>`;
      }
      if (x.cum != null && x.den) pts.push([cx, y(x.cum), x]);
    });
    const line = pts.length ? `<polyline fill="none" stroke="#c99a2e" stroke-width="2.5" points="${pts.map(p => p[0] + ',' + p[1]).join(' ')}"/>` +
      pts.map(p => `<circle data-tip="สะสมถึง ${esc(p[2].m)}: ${p[2].cum}%" cx="${p[0]}" cy="${p[1]}" r="4.5" fill="#fff" stroke="#c99a2e" stroke-width="2.5"/>`).join('') : '';
    const tl = `<line x1="${pad.l}" x2="${w - pad.r}" y1="${y(k.target)}" y2="${y(k.target)}" stroke="#4b4766" stroke-width="1.6" stroke-dasharray="6 5"/>
      <text x="${w - pad.r}" y="${y(k.target) - 5}" text-anchor="end" font-size="11.5" font-weight="700" fill="#4b4766">เป้า ${esc(k.label)}</text>`;
    return `<svg viewBox="0 0 ${w} ${h}" role="img" aria-label="แนวโน้มรายเดือน ${esc(k.code)}">${g}${bars}${tl}${line}</svg>`;
  }

  /* Donut: items [{label,value,color}] */
  function donut(items, size = 170, centerTop, centerSub) {
    const tot = items.reduce((a, b) => a + b.value, 0) || 1, r = size / 2 - 14, c = 2 * Math.PI * r;
    let off = 0, arcs = '';
    items.forEach(it => {
      if (!it.value) return; const len = c * it.value / tot;
      arcs += `<circle data-tip="${esc(it.label)}: ${it.value}" cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="${it.color}" stroke-width="26" stroke-dasharray="${Math.max(0, len - 3)} ${c - Math.max(0, len - 3)}" stroke-dashoffset="${-off}" transform="rotate(-90 ${size / 2} ${size / 2})"/>`;
      off += len;
    });
    return `<svg viewBox="0 0 ${size} ${size}" width="${size}" height="${size}" role="img" aria-label="สัดส่วนสถานะ"><circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="#f5f2ff" stroke-width="26"/>${arcs}
      <text x="50%" y="${size / 2 + 2}" text-anchor="middle" font-size="${size * .22}" font-weight="700" fill="#1e1b3a">${centerTop}</text>
      <text x="50%" y="${size / 2 + size * .13}" text-anchor="middle" font-size="12" fill="#8b87a3">${centerSub || ''}</text></svg>`;
  }

  /* Ring gauge with a single percentage */
  function ring(pct, size = 200, label = '', sub = '') {
    const r = size / 2 - 16, c = 2 * Math.PI * r;
    return `<svg viewBox="0 0 ${size} ${size}" width="${size}" height="${size}" role="img" aria-label="${esc(label)} ${pct}%">
      <circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="#ede9fe" stroke-width="18"/>
      <circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="url(#rg)" stroke-width="18" stroke-linecap="round" stroke-dasharray="${c * pct / 100} ${c}" transform="rotate(-90 ${size / 2} ${size / 2})"/>
      <defs><linearGradient id="rg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#059669"/></linearGradient></defs>
      <text x="50%" y="${size / 2 + 4}" text-anchor="middle" font-size="${size * .24}" font-weight="700" fill="#1e1b3a">${pct}%</text>
      <text x="50%" y="${size / 2 + size * .15}" text-anchor="middle" font-size="12.5" fill="#8b87a3">${esc(sub)}</text></svg>`;
  }

  /* Sparkline of monthly % with target line */
  function spark(k, w = 110, h = 34) {
    const s = series(k), pts = s.map((x, i) => [i, x.pct]).filter(p => p[1] != null);
    if (!pts.length) return `<svg viewBox="0 0 ${w} ${h}" width="${w}" height="${h}"><line x1="0" x2="${w}" y1="${h / 2}" y2="${h / 2}" stroke="#e5e1f2" stroke-dasharray="3 3"/></svg>`;
    const mx = Math.max(k.target * 1.3, ...pts.map(p => p[1]), 5), n = s.length;
    const X = i => 3 + (w - 6) * i / (n - 1), Y = v => h - 3 - (h - 6) * v / mx;
    const last = pts[pts.length - 1];
    return `<svg viewBox="0 0 ${w} ${h}" width="${w}" height="${h}" aria-hidden="true"><line x1="0" x2="${w}" y1="${Y(k.target)}" y2="${Y(k.target)}" stroke="#b3adc9" stroke-dasharray="3 3"/>
      <polyline fill="none" stroke="#6d3fd0" stroke-width="2" stroke-linejoin="round" points="${pts.map(p => X(p[0]) + ',' + Y(p[1])).join(' ')}"/>
      <circle cx="${X(last[0])}" cy="${Y(last[1])}" r="3.4" fill="${ST[k.status].color}" stroke="#fff" stroke-width="1.5"/></svg>`;
  }

  /* KPI × month heatmap into an element */
  function heatmap(el, opts = {}) {
    const list = opts.list || K, groups = opts.grouped !== false;
    const n = monthsLabels.length;
    let html = `<div class="hm" style="grid-template-columns:minmax(64px,84px) repeat(${n}, minmax(34px,1fr))"><div></div>` + monthsLabels.map(m => `<div class="ch">${m}</div>`).join('');
    const emit = k => {
      html += `<div class="rh"><span class="code">${k.code}</span></div>`;
      series(k).forEach((x, i) => {
        if (!x.den) { html += `<div class="c ${i <= lastMonthIdx ? 'na' : 'future'}" ${i <= lastMonthIdx ? `data-tip="${esc(k.code)} · ${x.m}: ไม่มีข้อมูล"` : ''}>${i <= lastMonthIdx ? '–' : ''}</div>`; return; }
        html += `<div class="c ${x.status}" data-tip="${esc(k.code)} · ${x.m}: ${x.pct}% (${fmt(x.num)}/${fmt(x.den)}) — ${ST[x.status].label}">${x.pct}</div>`;
      });
    };
    if (groups) catOrder.forEach(c => { const ks = list.filter(k => k.cat === c); if (!ks.length) return; html += `<div class="grp">${CAT[c]}</div>`; ks.forEach(emit); });
    else list.forEach(emit);
    el.innerHTML = html + '</div>';
  }

  /* Tooltip (event delegation on [data-tip]) */
  function initTips() {
    const tip = document.createElement('div'); tip.className = 'tip'; document.body.appendChild(tip);
    document.addEventListener('mousemove', e => {
      const t = e.target.closest && e.target.closest('[data-tip]');
      if (!t) { tip.classList.remove('on'); return; }
      tip.textContent = t.getAttribute('data-tip'); tip.classList.add('on');
      tip.style.left = Math.min(window.innerWidth - 290, e.clientX + 14) + 'px'; tip.style.top = (e.clientY + 16) + 'px';
    });
  }

  /* Shared shell: sidebar + topbar (content area is each variant's own) */
  function shell(variantLabel) {
    const dot = s => ({ pass: '#10b981', warning: '#f59e0b', fail: '#ef4444', na: '#cbd5e1' }[s]);
    let nav = `<div class="sb-h">เมนูหลัก</div>
      <a class="sb-a on" href="#">${icon('dashboard')}<span>ภาพรวม ${K.length} ตัวชี้วัด</span></a>
      <a class="sb-a" href="#">${icon('menu_book')}<span>วิธีนับทุกตัวชี้วัด</span></a>
      <a class="sb-a" href="#">${icon('medication')}<span>ตั้งค่ารหัสยา</span></a>`;
    catOrder.forEach(c => {
      nav += `<div class="sb-h" style="padding-top:16px">${CAT[c]}</div>`;
      K.filter(k => k.cat === c).forEach(k => { nav += `<a class="sb-a" href="#" title="${esc(k.code + ' — ' + k.name)}"><span class="dot" style="background:${dot(k.status)}"></span><span class="code">${k.code}</span><span class="nm">${esc(k.short)}</span></a>`; });
    });
    document.getElementById('shell').innerHTML = `
      <div id="scrim"></div>
      <aside id="sidebar" aria-label="เมนูหลัก">
        <div class="sb-brand"><div class="sb-logo">${icon('local_pharmacy')}</div><div><b>RDU Dashboard <small>V.1.0</small></b><small>${D.facility}</small></div></div>
        <nav class="sb-nav">${nav}</nav>
      </aside>
      <header id="topbar">
        <button class="tb-btn" id="sbToggle" aria-label="เปิด/ปิดเมนู">${icon('menu')}</button>
        <div class="tb-search">${icon('search', 1)}<span>ค้นหาเมนู…</span></div>
        <div class="tb-user"><span class="pill violet">${variantLabel}</span><span class="nm">ผู้ดูแลระบบ</span><div class="avatar">ผ</div></div>
      </header>`;
    const t = () => document.body.classList.toggle('sb-open');
    document.getElementById('sbToggle').onclick = t; document.getElementById('scrim').onclick = t;
  }

  /* Pharmacy hero illustration (inline SVG) */
  const heroArt = `<svg viewBox="0 0 330 200" role="img" aria-label="ภาพประกอบ: ขวดยา แคปซูล และกราฟตัวชี้วัด">
    <ellipse cx="165" cy="178" rx="150" ry="14" fill="#e7defc"/><ellipse cx="165" cy="176" rx="118" ry="9" fill="#d7c8fa"/>
    <g transform="translate(26 36)"><rect width="104" height="124" rx="14" fill="#fff" stroke="#d7c8fa" stroke-width="2"/><rect x="34" y="-8" width="36" height="18" rx="6" fill="#8b5cf6"/>
      <rect x="14" y="24" width="76" height="8" rx="4" fill="#ede9fe"/><rect x="14" y="42" width="52" height="8" rx="4" fill="#ede9fe"/>
      <rect x="16" y="86" width="16" height="26" rx="4" fill="#c4b5fd"/><rect x="40" y="70" width="16" height="42" rx="4" fill="#8b5cf6"/><rect x="64" y="56" width="16" height="56" rx="4" fill="#5b34a8"/>
      <circle cx="86" cy="22" r="0" fill="#fff"/></g>
    <g transform="translate(150 66)"><rect width="62" height="104" rx="12" fill="#fff" stroke="#d7c8fa" stroke-width="2"/><rect x="6" y="-14" width="50" height="22" rx="7" fill="#7c3aed"/>
      <rect x="10" y="30" width="42" height="40" rx="8" fill="#f5f2ff"/><path d="M31 38v24M19 50h24" stroke="#7c3aed" stroke-width="6" stroke-linecap="round"/></g>
    <g transform="rotate(-28 250 140)"><rect x="214" y="126" width="64" height="28" rx="14" fill="#fff" stroke="#c4b5fd" stroke-width="2"/><path d="M246 126h18a14 14 0 0 1 0 28h-18z" fill="#f59e0b" opacity=".85"/></g>
    <g transform="rotate(18 270 96)"><rect x="244" y="84" width="54" height="24" rx="12" fill="#fff" stroke="#c4b5fd" stroke-width="2"/><path d="M271 84h15a12 12 0 0 1 0 24h-15z" fill="#10b981" opacity=".85"/></g>
    <circle cx="222" cy="62" r="24" fill="#10b981" stroke="#fff" stroke-width="5"/><path d="M211 62l8 8 15-16" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
    <g fill="#c4b5fd"><circle cx="40" cy="22" r="4"/><circle cx="300" cy="30" r="5"/><circle cx="196" cy="14" r="3"/></g></svg>`;

  window.M = { D, K, CAT, CAT_ICON, ST, SMALL, catOrder, fmt, pc, gap, gapText, counts, attention, monthsLabels, lastMonthIdx, icon, pill, esc,
    series, trendChart, donut, ring, spark, heatmap, initTips, shell, heroArt };
})();
