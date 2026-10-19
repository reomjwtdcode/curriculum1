import { readFile, writeFile, mkdir } from 'node:fs/promises';

const root = new URL('../../', import.meta.url);
const load = path => readFile(new URL(path, root), 'utf8');
const [moduleSource, hostSource, css] = await Promise.all([
    load('docs/curriculum-erd.md'), load('docs/cais-existing-erd.md'), load('resources/css/app.css'),
]);
const token = name => {
    const value = css.match(new RegExp(`--color-${name}:\\s*(#[0-9a-f]{6})`, 'i'))?.[1];
    if (!value) throw new Error(`Missing shared color token: ${name}`);
    return value;
};
const green = token('cobra-green'), gold = token('clsu-gold');
const yellow = token('clsu-yellow'), gray = token('brand-gray');
const entities = source => {
    const result = new Map();
    for (const block of source.matchAll(/^    (\w+) \{\r?\n([\s\S]*?)^    \}/gm)) {
        if (result.has(block[1])) continue;
        result.set(block[1], [...block[2].matchAll(/^        (\w+) (\w+)(?: ([A-Z,]+))?(?: "([^"]+)")?/gm)]
            .map(field => ({ type: field[1], name: field[2], keys: field[3] ?? '', note: field[4] ?? '' })));
    }
    return result;
};
const moduleTables = entities(moduleSource), hostTables = entities(hostSource);
if (moduleTables.size !== 6) throw new Error('Expected six college/module/publication entities.');
const escape = value => String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;').replaceAll('"', '&quot;');
const width = 2240, height = 2930, parts = [];
const text = (x, y, value, attrs = '') => parts.push(`<text x="${x}" y="${y}" ${attrs}>${escape(value)}</text>`);
const box = (x, y, w, h, fill = '#fff', stroke = '#d6dfd9') =>
    parts.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="10" fill="${fill}" stroke="${stroke}"/>`);
const card = (source, name, x, y, w, selected = null) => {
    let fields = source.get(name);
    if (!fields) throw new Error(`Unknown entity: ${name}`);
    if (selected) {
        fields = selected.map(field => {
            const found = fields.find(value => value.name === field);
            if (!found) throw new Error(`Unknown field: ${name}.${field}`);
            return found;
        });
    }
    const pending = name === 'curriculum_publications';
    const added = name === 'curriculum_versions' || pending;
    const h = 88 + fields.length * 32;
    parts.push(`<g data-table="${name}">`);
    box(x, y, w, h);
    box(x, y, w, 76, added ? gold : green, 'none');
    parts.push(`<rect x="${x}" y="${y + 60}" width="${w}" height="16" fill="${added ? gold : green}"/>`);
    text(x + 18, y + 26, pending ? 'MODULE TABLE / PENDING MIGRATION' : added ? 'MODULE TABLE / ADDED' : 'EXISTING CAIS TABLE',
        `font-size="12" font-weight="700" fill="${added ? green : '#fff'}" letter-spacing="1"`);
    text(x + 18, y + 55, name, `font-size="23" font-weight="700" fill="${added ? green : '#fff'}"`);
    fields.forEach((field, i) => {
        const rowY = y + 76 + i * 32;
        const subjectLink = name === 'tbl_subjects' && field.name === 'curriculum_id';
        const versionStatus = name === 'curriculum_versions' && field.name === 'status';
        const newColumn = subjectLink || versionStatus;
        parts.push(`<g data-field="${field.name}"><title>${escape(field.note || field.name)}</title>`);
        if (newColumn || i % 2) parts.push(`<rect x="${x + 1}" y="${rowY}" width="${w - 2}" height="32" fill="${newColumn ? yellow : '#f4f7f4'}"/>`);
        text(x + 12, rowY + 22, field.keys, `font-size="11" font-weight="700" fill="${green}"`);
        text(x + 62, rowY + 22, field.name + (subjectLink ? '  [ADDED; nullable]' : (versionStatus ? '  [ADDED; default 0]' : '')), 'font-size="17"');
        text(x + w - 16, rowY + 22, field.type, `text-anchor="end" font-size="15" fill="${gray}"`);
        parts.push('</g>');
    });
    parts.push('</g>');
};
const edge = (points, label, x, y, start = 'one', end = 'many', candidate = false) => {
    const color = candidate ? gray : green;
    parts.push(`<path data-relationship="${candidate ? 'candidate' : 'declared'}" d="${points.map((p, i) => `${i ? 'L' : 'M'}${p[0]} ${p[1]}`).join(' ')}" fill="none" stroke="${color}" stroke-width="2.5" ${candidate ? 'stroke-dasharray="7 6"' : ''} marker-start="url(#start-${start})" marker-end="url(#end-${end})"/>`);
    box(x - 7, y - 18, label.length * 8 + 14, 26, '#f7faf7', 'none');
    text(x, y, label, `font-size="15" fill="${color}"`);
};
parts.push(`<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" role="img" aria-labelledby="title description">
<title id="title">CAIS with the curriculum module — crow's foot ERD</title>
<desc id="description">Applied module schema: existing CAIS colleges and programs, curriculum versions with status, the subject curriculum link, and candidate scheduling relationships. The highest curriculum ID per program among status-1 mappings is effective. No separate effective curriculum table remains.</desc>
<defs>
<marker id="start-one" markerWidth="30" markerHeight="26" refX="0" refY="13" orient="auto" markerUnits="userSpaceOnUse"><path d="M8 3 V23 M18 3 V23" stroke="${green}" stroke-width="2"/></marker>
<marker id="start-optional" markerWidth="34" markerHeight="26" refX="0" refY="13" orient="auto" markerUnits="userSpaceOnUse"><path d="M8 3 V23" stroke="${green}" stroke-width="2"/><circle cx="23" cy="13" r="5" fill="#fff" stroke="${green}" stroke-width="2"/></marker>
<marker id="start-candidate" markerWidth="34" markerHeight="26" refX="0" refY="13" orient="auto" markerUnits="userSpaceOnUse"><path d="M8 3 V23" stroke="${gray}" stroke-width="2"/><circle cx="23" cy="13" r="5" fill="#fff" stroke="${gray}" stroke-width="2"/></marker>
${[['many', green], ['candidate', gray]].map(([id, color]) => `<marker id="end-${id}" markerWidth="38" markerHeight="26" refX="38" refY="13" orient="auto" markerUnits="userSpaceOnUse"><circle cx="8" cy="13" r="5" fill="#fff" stroke="${color}" stroke-width="2"/><path d="M21 13 L38 2 M21 13 L38 13 M21 13 L38 24" stroke="${color}" fill="none" stroke-width="2"/></marker>`).join('')}
<marker id="end-optional" markerWidth="34" markerHeight="26" refX="34" refY="13" orient="auto" markerUnits="userSpaceOnUse"><circle cx="9" cy="13" r="5" fill="#fff" stroke="${green}" stroke-width="2"/><path d="M26 3 V23" stroke="${green}" stroke-width="2"/></marker>
</defs>
<style>text{font-family:Arial,Helvetica,sans-serif}.heading{font-size:26px;font-weight:700}.muted{font-size:18px;fill:${gray}}</style>`);
box(0, 0, width, height, '#eef3ee', 'none');
parts.push(`<rect width="${width}" height="8" fill="${yellow}"/>`);
text(50, 58, 'CLSU / CAIS + CURRICULUM MODULE', `font-size="15" font-weight="700" fill="${green}" letter-spacing="2"`);
text(50, 106, 'Curriculum versions, latest ID & subjects', `font-size="38" font-weight="700" fill="${green}"`);
text(50, 144, 'Applied mapping + pending Eloquent publication extension • updated 19 October 2026', 'class="muted"');
box(50, 169, 2140, 58);
box(70, 184, 24, 24, gold, 'none'); text(105, 202, 'New table', 'font-size="17"');
box(255, 184, 24, 24, yellow, 'none'); text(290, 202, 'Added column', 'font-size="17"');
parts.push(`<path d="M520 196 H580" stroke="${green}" stroke-width="3"/><path d="M825 196 H885" stroke="${gray}" stroke-width="3" stroke-dasharray="7 6"/>`);
text(595, 202, 'Declared foreign key', 'font-size="17"');
text(900, 202, 'Candidate CAIS join', 'font-size="17"');
text(1250, 202, '|| exactly one    o| zero or one    o< zero or many', 'font-size="17"');

box(30, 250, 2180, 985, '#f7faf7');
text(55, 294, '01  Colleges, programs & applied curriculum mapping', 'class="heading"');
edge([[290, 524], [290, 600]], 'college_id', 310, 570, 'candidate', 'candidate', true);
edge([[510, 690], [600, 690], [600, 430], [750, 430]], 'course_id', 615, 413);
edge([[510, 1005], [640, 1005], [640, 520], [750, 520]], 'curriculum_id', 655, 674);
edge([[510, 1090], [700, 1090], [700, 900], [750, 900]], 'curriculum_id', 550, 1072, 'optional');
card(moduleTables, 'tbl_college', 70, 340, 440);
card(moduleTables, 'tbl_course', 70, 600, 440);
card(moduleTables, 'curriculum_versions', 750, 340, 500);
box(1530, 340, 600, 232);
text(1555, 380, 'Effective: highest eligible curriculum ID', 'font-size="23" font-weight="700"');
text(1555, 422, 'For each program, filter version mappings to status = 1.', 'font-size="18"');
text(1555, 457, 'Select MAX(tbl_curriculum.id), not the version-mapping ID.', 'font-size="18"');
text(1555, 492, 'Status 0 is inactive; no eligible record means no selection.', 'font-size="18"');
text(1555, 537, 'Migration applied; historical subject/schedule IDs preserved.', 'font-size="18" font-weight="700"');
card(moduleTables, 'tbl_curriculum', 70, 950, 440);
card(moduleTables, 'tbl_subjects', 750, 760, 600);
text(70, 857, 'Each revision needs its own curriculum record', 'font-size="18" font-weight="700"');
text(70, 889, 'and subject rows under this mapping.', 'class="muted"');
text(70, 923, 'Keep historical subject IDs intact.', 'class="muted"');
box(1530, 620, 600, 546);
text(1555, 661, 'Constraints & meaning', 'font-size="23" font-weight="700"');
text(1555, 701, 'Retained declared foreign keys:', 'font-size="18" font-weight="700"');
text(1555, 733, '• curriculum_versions.course_id → tbl_course.course_id', 'font-size="17"');
text(1555, 764, '• curriculum_versions.curriculum_id → tbl_curriculum.id', 'font-size="17"');
text(1555, 804, '• tbl_subjects.curriculum_id → tbl_curriculum.id', 'font-size="17"');
text(1555, 851, 'Unique version mappings:', 'font-size="18" font-weight="700"');
text(1555, 883, '• (curriculum_id, course_id)', 'font-size="17"');
text(1555, 914, '• (course_id, effective_year, version_number)', 'font-size="17"');
text(1555, 945, 'These existing unique keys still need a series design.', 'font-size="17"');
text(1555, 989, 'Status belongs to versions: 1 eligible; 0 inactive (default).', 'font-size="18"');
text(1555, 1030, 'An inactive newest curriculum is skipped for an eligible one.', 'font-size="18"');
text(1555, 1071, 'Declared module FKs restrict parent deletion.', 'font-size="18"');
text(1555, 1112, 'Timestamps omitted from table cards for readability.', 'font-size="17"');

box(30, 1260, 2180, 655, '#f7faf7');
text(55, 1304, '02  Where CAIS scheduling connects', 'class="heading"');
text(55, 1338, 'Repeated tables provide context. Every dashed join below remains unconfirmed by a backend query or declared FK.', 'class="muted"');
edge([[470, 1450], [590, 1450]], 'course_id', 477, 1431, 'candidate', 'candidate', true);
edge([[270, 1522], [270, 1600]], 'course_id', 290, 1570, 'candidate', 'candidate', true);
edge([[1020, 1450], [1150, 1450]], 'id → subject_code', 1020, 1363, 'candidate', 'candidate', true);
edge([[1020, 1700], [1090, 1700], [1090, 1580], [1150, 1580]], 'semester_id', 1030, 1645, 'candidate', 'candidate', true);
edge([[1590, 1450], [1740, 1450]], 'schedid', 1630, 1431, 'candidate', 'candidate', true);
edge([[1590, 1530], [1660, 1530], [1660, 1690], [1740, 1690]], 'schedid', 1667, 1624, 'candidate', 'candidate', true);
card(hostTables, 'tbl_course', 70, 1370, 400, ['course_id', 'course_desc']);
card(hostTables, 'tbl_major', 70, 1600, 400, ['major_id', 'course_id', 'name']);
card(moduleTables, 'tbl_subjects', 590, 1370, 430, ['id', 'course_id', 'code', 'units']);
card(hostTables, 'tbl_semester', 590, 1600, 430, ['semester_id', 'semester_year', 'semester_number']);
card(hostTables, 'tbl_class_schedule', 1150, 1370, 440, ['schedid', 'subject_code', 'semester_id', 'cat_no', 'units']);
card(hostTables, 'tbl_registration', 1740, 1370, 430, ['registration_id', 'schedid']);
card(hostTables, 'tbl_grades', 1740, 1600, 430, ['grade_id', 'schedid']);
text(1150, 1715, 'subject_code is a numeric candidate subject ID.', 'font-size="17"');
text(1150, 1745, 'cat_no is the printable catalog number.', 'font-size="17"');
text(55, 1874, 'The latest-ID/status rule must be integrated into offering selection; historical schedules and their references remain intact.', 'font-size="19" font-weight="700"');

box(30, 1940, 2180, 335);
text(55, 1985, '03  Current import storage & remaining integration', 'class="heading"');
text(55, 2027, 'PDFs, raw extraction and reviewed manifests currently persist as private files. They are not additional database tables.', 'font-size="20"');
text(55, 2067, 'Eloquent publication is implemented but disabled by default; live migration and host integration remain pending.', 'font-size="20"');
text(55, 2114, '• Each new upload starts an independent V1. Panel 04 shows the pending publication table and constraint change.', 'font-size="19"');
text(55, 2153, '• Program/major mapping, unknown effective years, lecture/lab units and elective membership still require integration decisions.', 'font-size="19"');
text(55, 2192, '• Neither subjects nor schedules currently has major_id. No major-to-curriculum relationship is invented here.', 'font-size="19"');
text(55, 2231, 'Panels 01–02: previously applied schema. Panel 04: pending extension. Scheduling links remain unverified.', 'class="muted"');
box(30, 2290, 2180, 550, '#f7faf7');
text(55, 2330, '04  Eloquent publication extension — PENDING migration', 'class="heading"');
edge([[510, 2440], [750, 2440]], 'curriculum_id (unique)', 535, 2410, 'one', 'optional');
edge([[510, 2690], [650, 2690], [650, 2560], [750, 2560]], 'course_id', 540, 2660);
edge([[1900, 2535], [1900, 2730], [1450, 2730]], 'major_id: validated by service, no FK', 1510, 2700, 'candidate', 'candidate', true);
card(moduleTables, 'tbl_curriculum', 70, 2370, 440, ['id', 'code']);
card(moduleTables, 'tbl_course', 70, 2620, 440, ['course_id']);
card(moduleTables, 'curriculum_publications', 750, 2370, 700);
card(hostTables, 'tbl_major', 1640, 2370, 490, ['major_id', 'course_id']);
text(1510, 2580, 'subject_ids is JSON, not a foreign key.', 'font-size="18" font-weight="700"');
text(1510, 2614, 'Source-row order maps to created subject IDs.', 'font-size="17"');
text(1510, 2770, 'Pending migration removes program/year/version', 'font-size="17"');
text(1510, 2800, 'uniqueness; independent uploads can each be V1.', 'font-size="17"');
text(50, 2890, 'Sources: Eloquent models, original CAIS schema and October 7/12/19 migrations. No database writes performed.', 'font-size="17"');
parts.push('</svg>');
const svg = parts.join('\n');
const output = new URL('docs/diagrams/', root);
await mkdir(output, { recursive: true });
await writeFile(new URL('curriculum-module-erd.svg', output), svg);
const html = `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CAIS + curriculum module ERD</title>
<style>body{margin:0;background:#eef3ee;color:#24352b;font:14px Arial,sans-serif;height:100dvh;display:flex;flex-direction:column}header{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 18px;background:white;border-bottom:3px solid ${yellow}}h1{font-size:17px;margin:0 auto 0 0}button,a{border:1px solid #d6dfd9;border-radius:6px;padding:8px 13px;background:white;color:${green};font:inherit;text-decoration:none;cursor:pointer}button:focus-visible,a:focus-visible{outline:3px solid ${gold}}#canvas{overflow:auto;flex:1;min-height:0;padding:12px;box-sizing:border-box}svg{display:block;max-width:none;height:auto;box-shadow:0 3px 18px #0001}@media print{body{display:block;height:auto}header{display:none}#canvas{overflow:visible;padding:0}svg{width:100%!important;box-shadow:none}}</style>
<header><h1>CAIS + Curriculum module</h1><button id="out" aria-label="Zoom out">−</button><output id="zoom" aria-live="polite"></output><button id="in" aria-label="Zoom in">+</button><button id="fit">Fit width</button><button id="actual">100%</button><a href="curriculum-module-erd.svg" download>Download SVG</a><a href="cais-existing-erd.html">Original CAIS ERD</a></header><main id="canvas" aria-label="Scrollable curriculum module ERD">${svg}</main>
<script>const diagram=document.querySelector('svg'),canvas=document.getElementById('canvas');let scale=1;function setScale(value){scale=Math.max(.1,Math.min(2,value));diagram.style.width=(${width}*scale)+'px';document.getElementById('zoom').textContent=Math.round(scale*100)+'%'}document.getElementById('in').onclick=()=>setScale(scale*1.25);document.getElementById('out').onclick=()=>setScale(scale/1.25);document.getElementById('actual').onclick=()=>setScale(1);document.getElementById('fit').onclick=()=>setScale((canvas.clientWidth-24)/${width});setScale((canvas.clientWidth-24)/${width});</script></html>`;
await writeFile(new URL('curriculum-module-erd.html', output), html);
console.log('Created docs/diagrams/curriculum-module-erd.svg and .html');
