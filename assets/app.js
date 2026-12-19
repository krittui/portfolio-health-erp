// Mobile menu
document.addEventListener('click', (ev) => {
  const btn = ev.target.closest('.menu-btn');
  if (!btn) return;
  const side = document.getElementById('side');
  const open = side.classList.toggle('open');
  btn.setAttribute('aria-expanded', String(open));
});

// Confirm before destructive submits: <form data-confirm="ข้อความ">
document.addEventListener('submit', (ev) => {
  const form = ev.target;
  const msg = form.dataset.confirm;
  if (!msg || form.dataset.confirmed) return;
  ev.preventDefault();
  const dlg = document.createElement('dialog');
  dlg.innerHTML = '<h2>ยืนยันการทำรายการ</h2><p></p><div class="form-actions">'
    + '<button class="btn btn-danger" value="ok">ยืนยัน</button>'
    + '<button class="btn btn-quiet" value="cancel" autofocus>ยกเลิก</button></div>';
  dlg.querySelector('p').textContent = msg;
  const f = document.createElement('form'); f.method = 'dialog';
  f.append(...dlg.childNodes); dlg.append(f);
  document.body.append(dlg);
  dlg.addEventListener('close', () => {
    if (dlg.returnValue === 'ok') { form.dataset.confirmed = '1'; form.requestSubmit(ev.submitter); }
    dlg.remove();
  });
  dlg.showModal();
});

// Line chart with the normal range drawn as a band. data: [[ms, value], ...]
window.trendChart = function (el, cfg) {
  const draw = () => Highcharts.chart(el, {
    chart: { style: { fontFamily: getComputedStyle(document.body).fontFamily }, spacing: [12, 8, 8, 8] },
    title: { text: null }, credits: { enabled: false }, legend: { enabled: false },
    time: { timezone: 'Asia/Bangkok' },
    xAxis: { type: 'datetime', lineColor: '#D9E2E0', tickColor: '#D9E2E0' },
    yAxis: {
      title: { text: cfg.unit }, gridLineColor: '#EDF1F0',
      plotBands: cfg.min != null ? [{ from: cfg.min, to: cfg.max, color: 'rgba(30,122,76,.10)',
        label: { text: 'ช่วงปกติ', style: { color: '#1E7A4C' }, align: 'right', x: -6 } }] : [],
      softMin: cfg.min != null ? cfg.min * 0.95 : undefined, softMax: cfg.max != null ? cfg.max * 1.05 : undefined
    },
    tooltip: { xDateFormat: '%e/%m/%Y %H:%M', valueSuffix: ' ' + cfg.unit },
    series: [{ name: cfg.name, data: cfg.data, color: '#1C4743', lineWidth: 2, marker: { radius: 3 } }]
  });
  if (window.Highcharts) draw(); else window.addEventListener('load', draw);
};
