"""Generates docs/er-diagram.html (4 ER views of the health_erp schema).
Run: python docs/make_er.py   — re-run after changing database/schema.sql."""
from pathlib import Path

INK, MUTED, SOFT, PAPER, SURFACE = '#0F2E2C', '#4A5B59', '#5A6B69', '#F6F8F7', '#FFFFFF'
ACCENT, ACCENT_TINT = '#1D5BBF', 'rgba(29,91,191,0.06)'
RULE = 'rgba(15,46,44,0.22)'
MONO, SANS = "'Geist Mono', ui-monospace, monospace", "'Geist', system-ui, sans-serif"
W, GAP_X, GAP_Y, M = 216, 72, 56, 40          # box width, column gap, row gap, margin
ROW_H, HEAD = 18, 44

# ---------- data: tables (# = PK, → = FK) ----------
T = {
    'roles': [('# id', 'TINYINT'), ('code', 'VARCHAR'), ('name_th', 'VARCHAR')],
    'organizations': [('# id', 'INT'), ('name', 'VARCHAR'), ('type', 'ENUM')],
    'users': [('# id', 'INT'), ('→ role_id', 'TINYINT'), ('→ organization_id', 'INT'), ('username', 'VARCHAR'),
              ('email', 'VARCHAR'), ('password_hash', 'VARCHAR'), ('birth_date', 'DATE'), ('is_active', 'TINYINT')],
    'users_ref': [('# id', 'INT'), ('role: patient', 'doctor/admin')],
    'care_assignments': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ doctor_id', 'INT'), ('ended_at', 'DATETIME')],
    'consent_purposes': [('# code', 'VARCHAR'), ('name_th', 'VARCHAR'), ('is_required', 'TINYINT'), ('version', 'VARCHAR')],
    'consents': [('# id', 'INT'), ('→ user_id', 'INT'), ('→ purpose_code', 'VARCHAR'), ('granted_at', 'DATETIME'), ('withdrawn_at', 'DATETIME')],
    'data_requests': [('# id', 'INT'), ('→ user_id', 'INT'), ('type', 'ENUM'), ('status', 'ENUM'), ('resolved_at', 'DATETIME')],
    'audit_logs': [('# id', 'BIGINT'), ('→ user_id', 'INT'), ('action', 'VARCHAR'), ('entity_id', 'INT'), ('created_at', 'DATETIME')],
    'site_visits': [('# visit_date', 'DATE'), ('total', 'INT')],
    'health_records': [('# id', 'INT'), ('→ patient_id', 'INT'), ('recorded_at', 'DATETIME'), ('source', 'ENUM')],
    'health_record_values': [('# → record_id', 'INT'), ('# → metric_type_id', 'SMALLINT'), ('value', 'DECIMAL')],
    'metric_types': [('# id', 'SMALLINT'), ('code', 'VARCHAR'), ('unit', 'VARCHAR'), ('normal_min', 'DECIMAL'), ('normal_max', 'DECIMAL')],
    'health_goals': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ metric_type_id', 'SMALLINT'), ('direction', 'ENUM'), ('target_value', 'DECIMAL')],
    'lab_orders': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ doctor_id', 'INT'), ('status', 'ENUM')],
    'lab_results': [('# → order_id', 'INT'), ('# → lab_test_id', 'SMALLINT'), ('value', 'DECIMAL')],
    'lab_tests': [('# id', 'SMALLINT'), ('code', 'VARCHAR'), ('normal_min', 'DECIMAL'), ('normal_max', 'DECIMAL')],
    'medications': [('# id', 'SMALLINT'), ('name', 'VARCHAR'), ('strength', 'VARCHAR'), ('is_active', 'TINYINT')],
    'prescriptions': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ medication_id', 'SMALLINT'), ('dose', 'VARCHAR'), ('status', 'ENUM')],
    'medication_intakes': [('# → prescription_id', 'INT'), ('# taken_on', 'DATE'), ('doses_taken', 'TINYINT')],
    'appointments': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ organization_id', 'INT'), ('starts_at', 'DATETIME'), ('status', 'ENUM')],
    'care_notes': [('# id', 'INT'), ('→ patient_id', 'INT'), ('topic', 'ENUM'), ('body', 'TEXT'), ('acknowledged_at', 'DATETIME')],
    'risk_models': [('# id', 'SMALLINT'), ('code', 'VARCHAR'), ('version', 'VARCHAR'), ('intercept', 'DECIMAL'), ('threshold', 'DECIMAL')],
    'risk_model_coefficients': [('# → model_id', 'SMALLINT'), ('# feature', 'VARCHAR'), ('coefficient', 'DECIMAL'), ('default_value', 'DECIMAL')],
    'risk_assessments': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ model_id', 'SMALLINT'), ('y_value', 'DECIMAL'), ('risk_level', 'ENUM')],
    'alerts': [('# id', 'INT'), ('→ patient_id', 'INT'), ('→ assessment_id', 'INT'), ('severity', 'ENUM'), ('status', 'ENUM')],
}

# ---------- views: placement (col,row), focal, ghost, and relations ----------
# relation: (parent, parent_side, child, child_side, lane_offset)  — parent end gets "1", child end "N"
VIEWS = [
    dict(slug='people', title='A · ผู้ใช้ สิทธิ์ และ PDPA',
         caption='ทุกตารางในระบบชี้กลับมาที่ users · consent แยกตามวัตถุประสงค์ · audit_logs เก็บว่าใครเปิดดูข้อมูลใคร',
         place={'roles': (0, 0), 'organizations': (0, 1), 'users': (1, 0), 'care_assignments': (2, 0),
                'consents': (2, 1), 'consent_purposes': (3, 1), 'data_requests': (2, 2), 'audit_logs': (1, 2), 'site_visits': (3, 0)},
         focal='users', ghost=None,
         rels=[('roles', 'r', 'users', 'l', 0), ('organizations', 'r', 'users', 'l', 0),
               ('users', 'r', 'care_assignments', 'l', 0), ('users', 'r', 'consents', 'l', 12),
               ('users', 'r', 'data_requests', 'l', 0), ('users', 'b', 'audit_logs', 't', 0),
               ('consent_purposes', 'l', 'consents', 'r', 0)]),
    dict(slug='health', title='B · บันทึกค่าสุขภาพ ผลแล็บ และเป้าหมาย',
         caption='เก็บแบบหัวเอกสาร → รายการย่อย (header / lines) เหมือนเอกสารในระบบ ERP · ชนิดค่าและช่วงปกติอยู่ในตารางข้อมูลหลัก',
         place={'users_ref': (0, 0), 'health_records': (1, 0), 'health_record_values': (2, 0), 'metric_types': (3, 0),
                'health_goals': (3, 1), 'lab_orders': (1, 2), 'lab_results': (2, 2), 'lab_tests': (3, 2)},
         focal='health_records', ghost='users_ref',
         rels=[('users_ref', 'r', 'health_records', 'l', 0), ('users_ref', 'r', 'lab_orders', 'l', -12),
               ('users_ref', 'r', 'health_goals', 'l', 0),
               ('health_records', 'r', 'health_record_values', 'l', 0), ('metric_types', 'l', 'health_record_values', 'r', 0),
               ('lab_orders', 'r', 'lab_results', 'l', 0), ('lab_tests', 'l', 'lab_results', 'r', 0),
               ('metric_types', 'b', 'health_goals', 't', 0)]),
    dict(slug='care', title='C · การรักษา: ยา นัดหมาย และคำแนะนำจากแพทย์',
         caption='care_notes เป็นคำแนะนำทางเดียวจากแพทย์ ผู้ป่วยกดรับทราบได้แต่ตอบกลับไม่ได้ (ไม่มีแชท)',
         place={'users_ref': (0, 1), 'medications': (1, 0), 'prescriptions': (1, 1), 'medication_intakes': (2, 1),
                'appointments': (1, 2), 'organizations': (2, 2), 'care_notes': (1, 3)},
         focal='prescriptions', ghost='users_ref',
         rels=[('medications', 'b', 'prescriptions', 't', 0), ('prescriptions', 'r', 'medication_intakes', 'l', 0),
               ('users_ref', 'r', 'prescriptions', 'l', 0), ('users_ref', 'r', 'appointments', 'l', 0),
               ('users_ref', 'r', 'care_notes', 'l', -12), ('organizations', 'l', 'appointments', 'r', 0)]),
    dict(slug='risk', title='D · โมเดลความเสี่ยงและการแจ้งเตือน',
         caption='ค่าสัมประสิทธิ์อยู่ในฐานข้อมูล ปรับโมเดลได้โดยไม่แก้โค้ด · ผลความเสี่ยงสูงสร้าง alert ถึงแพทย์',
         place={'users_ref': (0, 0), 'risk_assessments': (1, 0), 'risk_models': (2, 0), 'risk_model_coefficients': (3, 0),
                'alerts': (1, 1)},
         focal='risk_models', ghost='users_ref',
         rels=[('users_ref', 'r', 'risk_assessments', 'l', 0), ('users_ref', 'r', 'alerts', 'l', 0),
               ('risk_models', 'l', 'risk_assessments', 'r', 0), ('risk_models', 'r', 'risk_model_coefficients', 'l', 0),
               ('risk_assessments', 'b', 'alerts', 't', 0)]),
]


def height(name): return HEAD + len(T[name]) * ROW_H + 12


def esc(s): return s.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')


def render(v):
    rows = max(r for _, r in v['place'].values()) + 1
    row_h = [max([height(n) for n, (c, r) in v['place'].items() if r == i] or [0]) for i in range(rows)]
    row_y = [M + sum(row_h[:i]) + GAP_Y * i for i in range(rows)]
    box = {n: (M + c * (W + GAP_X), row_y[r], W, height(n)) for n, (c, r) in v['place'].items()}
    legend_y = row_y[-1] + row_h[-1] + 32
    vw, vh = M * 2 + 4 * W + 3 * GAP_X, legend_y + 40

    # attach points: each side gets slots 24px apart starting 22px from the top/left (fan rule, >=12px apart)
    uses = {}
    for p, ps, c, cs, _ in v['rels']:
        uses.setdefault((p, ps), []).append(c); uses.setdefault((c, cs), []).append(p)

    def point(n, side, other):
        x, y, w, h = box[n]
        lst = sorted(uses[(n, side)], key=lambda o: box[o][1] if side in 'lr' else box[o][0])
        k = lst.index(other)
        if side in 'lr':
            return (x if side == 'l' else x + w, y + 22 + 24 * k)
        n_ = len(lst)
        return (x + w * (k + 1) / (n_ + 1), y if side == 't' else y + h)

    lines, labels = [], []

    def card(x, y, text, anchor_side):
        # mask rect beside the stroke: 6px gap (rule 2)
        if anchor_side == 'h':
            labels.append((x - 6, y - 18, 12, 12, x, y - 9, text))
        else:
            labels.append((x + 6, y - 6, 12, 12, x + 12, y + 3, text))

    for p, ps, c, cs, lane in v['rels']:
        (x1, y1), (x2, y2) = point(p, ps, c), point(c, cs, p)
        if ps in 'lr':
            if abs(y1 - y2) < 1:
                d = f'M {x1},{y1} H {x2}'
            else:
                xm = (x1 + x2) / 2 + lane
                sx, sy = (1 if x2 > x1 else -1), (1 if y2 > y1 else -1)
                d = (f'M {x1},{y1} H {xm - 8 * sx} Q {xm},{y1} {xm},{y1 + 8 * sy} '
                     f'V {y2 - 8 * sy} Q {xm},{y2} {xm + 8 * sx},{y2} H {x2}')
            dirx = 1 if x2 > x1 else -1
            card(x1 + 12 * dirx, y1, '1', 'h'); card(x2 - 12 * dirx, y2, 'N', 'h')
        else:
            d = f'M {x1},{y1} V {y2}'
            diry = 1 if y2 > y1 else -1
            card(x1, y1 + 14 * diry, '1', 'v'); card(x2, y2 - 14 * diry, 'N', 'v')
        lines.append(f'<path d="{d}" fill="none" stroke="{MUTED}" stroke-width="1"/>')

    out = [f'<svg viewBox="0 0 {vw} {vh}" xmlns="http://www.w3.org/2000/svg" role="img" '
           f'aria-labelledby="er-{v["slug"]}-title er-{v["slug"]}-desc" style="min-width:{vw}px">',
           f'<title id="er-{v["slug"]}-title">ER {esc(v["slug"])}: {", ".join(n.replace("_ref", "") for n in v["place"])[:56]}</title>',
           f'<desc id="er-{v["slug"]}-desc">{esc(v["title"])} — {esc(v["caption"])}</desc>',
           f'<rect width="100%" height="100%" fill="{PAPER}"/>']
    out += lines
    for rx, ry, rw, rh, tx, ty, t in labels:
        out.append(f'<rect x="{rx}" y="{ry}" width="{rw}" height="{rh}" rx="2" fill="{PAPER}"/>'
                   f'<text x="{tx}" y="{ty}" fill="{MUTED}" font-size="10" font-weight="600" font-family="{MONO}" '
                   f'text-anchor="middle" dominant-baseline="central">{t}</text>')
    for n, (x, y, w, h) in box.items():
        focal, ghost = n == v['focal'], n == v['ghost']
        stroke = ACCENT if focal else (SOFT if ghost else INK)
        fill = ACCENT_TINT if focal else (PAPER if ghost else SURFACE)
        dash = ' stroke-dasharray="5,4"' if ghost else ''
        tag = 'ENTITY · FOCAL' if focal else ('REFERENCE · SEE VIEW A' if ghost else ('ENTITY · NO FK' if n == 'site_visits' else 'ENTITY'))
        out.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="6" fill="{PAPER}"/>')
        out.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="6" fill="{fill}" stroke="{stroke}" stroke-width="1"{dash}/>')
        out.append(f'<line x1="{x}" y1="{y + HEAD - 8}" x2="{x + w}" y2="{y + HEAD - 8}" stroke="{RULE}" stroke-width="1"/>')
        out.append(f'<text x="{x + 16}" y="{y + 15}" fill="{ACCENT if focal else SOFT}" font-size="8" font-family="{MONO}" letter-spacing="0.14em">{tag}</text>')
        out.append(f'<text x="{x + 16}" y="{y + 30}" fill="{INK}" font-size="13" font-weight="600" font-family="{SANS}">{n.replace("_ref", "")}</text>')
        for i, (f, ty) in enumerate(T[n]):
            fy = y + HEAD + 8 + i * ROW_H
            out.append(f'<text x="{x + 16}" y="{fy}" fill="{INK}" font-size="10" font-family="{MONO}">{esc(f)}</text>'
                       f'<text x="{x + w - 16}" y="{fy}" fill="{SOFT}" font-size="10" font-family="{MONO}" text-anchor="end">{esc(ty)}</text>')
    # legend strip
    lx = M
    items = [('#', 'PRIMARY KEY'), ('→', 'FOREIGN KEY'), ('1 — N', 'ONE TO MANY')]
    for sym, txt in items:
        out.append(f'<text x="{lx}" y="{legend_y + 12}" fill="{INK}" font-size="10" font-weight="600" font-family="{MONO}">{esc(sym)}</text>'
                   f'<text x="{lx + 40}" y="{legend_y + 12}" fill="{SOFT}" font-size="8" font-family="{MONO}" letter-spacing="0.12em">{txt}</text>')
        lx += 200
    out.append(f'<rect x="{lx}" y="{legend_y + 2}" width="24" height="14" rx="3" fill="{ACCENT_TINT}" stroke="{ACCENT}"/>'
               f'<text x="{lx + 36}" y="{legend_y + 12}" fill="{SOFT}" font-size="8" font-family="{MONO}" letter-spacing="0.12em">FOCAL TABLE</text>')
    if v['ghost']:
        lx += 200
        out.append(f'<rect x="{lx}" y="{legend_y + 2}" width="24" height="14" rx="3" fill="{PAPER}" stroke="{SOFT}" stroke-dasharray="5,4"/>'
                   f'<text x="{lx + 36}" y="{legend_y + 12}" fill="{SOFT}" font-size="8" font-family="{MONO}" letter-spacing="0.12em">DEFINED IN VIEW A</text>')
    out.append('</svg>')
    return '\n'.join(out)


GROUPS = [('ข้อมูลหลัก', 'roles · organizations · metric_types · lab_tests · medications · risk_models · risk_model_coefficients · consent_purposes'),
          ('บุคคล', 'users · care_assignments'),
          ('ธุรกรรม', 'health_records → health_record_values · lab_orders → lab_results · prescriptions → medication_intakes · appointments · risk_assessments'),
          ('งานดูแล', 'health_goals · alerts · care_notes'),
          ('PDPA และระบบ', 'consents · data_requests · audit_logs · site_visits')]

html = f'''<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Portfolio Health ERP · ER diagram</title>
<link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600&family=Geist+Mono:wght@400;500;600&family=IBM+Plex+Sans+Thai:wght@400;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{{box-sizing:border-box;margin:0;padding:0}}
body{{font-family:'IBM Plex Sans Thai',system-ui,sans-serif;background:{PAPER};color:#1A2625;padding:3rem 2rem;line-height:1.6}}
.frame{{max-width:1240px;margin:0 auto}}
.eyebrow{{font-family:{MONO};font-size:.75rem;letter-spacing:.04em;color:{SOFT};margin-bottom:.4rem}}
h1{{font-size:1.75rem;font-weight:600;color:{INK};margin-bottom:.5rem}}
.lead{{max-width:72ch;color:{SOFT};margin-bottom:1.5rem}}
.groups{{display:grid;grid-template-columns:1fr 0.7fr 1.6fr 0.8fr 1fr;gap:.75rem;margin-bottom:2.5rem}}
.groups div{{background:#fff;border:1px solid #D9E2E0;border-radius:6px;padding:.75rem .9rem}}
.groups b{{display:block;color:{INK};font-size:.95rem}}
.groups span{{font-family:{MONO};font-size:.8rem;color:{SOFT};line-height:1.7}}
section{{margin-bottom:2.75rem}}
h2{{font-size:1.15rem;font-weight:600;color:{INK}}}
.cap{{color:{SOFT};margin-bottom:.75rem;max-width:90ch}}
.scroll{{overflow-x:auto;border:1px solid #D9E2E0;border-radius:8px;background:{PAPER}}}
svg{{display:block;width:100%}}
@media (max-width:900px){{.groups{{grid-template-columns:1fr 1fr}}}}
</style>
</head>
<body><div class="frame">
<p class="eyebrow">HEALTH_ERP · 25 TABLES · MYSQL / InnoDB</p>
<h1>Portfolio Health ERP — ER diagram</h1>
<p class="lead">ฐานข้อมูลแบ่ง 5 กลุ่มแบบระบบ ERP ด้านล่างแยกเป็น 4 มุมมองเพื่อให้อ่านง่าย ตาราง <code>users</code> อยู่ศูนย์กลาง ทุกมุมมองที่เห็นกรอบเส้นประหมายถึงตารางเดียวกับในมุมมอง A
แสดงเฉพาะคีย์และคอลัมน์สำคัญ คอลัมน์ทั้งหมดอยู่ใน <code>database/schema.sql</code></p>
<div class="groups">{''.join(f'<div><b>{g}</b><span>{t}</span></div>' for g, t in GROUPS)}</div>
{''.join(f'<section><h2>{v["title"]}</h2><p class="cap">{v["caption"]}</p><div class="scroll">{render(v)}</div></section>' for v in VIEWS)}
</div></body></html>
'''
out = Path(__file__).with_name('er-diagram.html')
out.write_text(html, encoding='utf-8')
print('wrote', out)
