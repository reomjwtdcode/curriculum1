import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

const root = new URL('../../', import.meta.url);
const source = await readFile(new URL('docs/cais-existing-erd.md', root), 'utf8');
const paletteSource = await readFile(new URL('resources/css/app.css', root), 'utf8');
const token = name => {
    const value = paletteSource.match(new RegExp(`--color-${name}:\\s*(#[0-9a-f]{6})`, 'i'))?.[1];
    if (!value) throw new Error(`Missing shared brand token: ${name}`);
    return value;
};
const green = token('cobra-green');
const gold = token('clsu-gold');
const yellow = token('clsu-yellow');
const gray = token('brand-gray');
const panels = [...source.matchAll(/```mermaid\s+([\s\S]*?)```/g)].map(match => {
    const entities = new Map();
    for (const block of match[1].matchAll(/^    (tbl_\w+) \{\r?\n([\s\S]*?)^    \}/gm)) {
        const fields = [...block[2].matchAll(/^        (\w+) (\w+)(?: (PK))?(?: "([^"]+)")?/gm)]
            .map(field => ({ type: field[1], name: field[2], pk: Boolean(field[3]), note: field[4] ?? '' }));
        entities.set(block[1], fields);
    }
    return entities;
});
if (panels.length !== 3) throw new Error('Expected three source ERDs.');
const escape = text => String(text).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');
const parts = [];
const text = (x, y, value, options = '') => parts.push(`<text x="${x}" y="${y}" ${options}>${escape(value)}</text>`);
const box = (x, y, w, h, fill, stroke = 'none', radius = 12) => parts.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${radius}" fill="${fill}" stroke="${stroke}"/>`);
const card = (panel, name, x, y, w) => {
    const fields = panels[panel].get(name);
    if (!fields) throw new Error(`Missing source entity ${name}`);
    const h = 44 + fields.length * 26 + 12;
    box(x, y, w, h, '#fff', '#d6dfd9', 10);
    box(x, y, w, 44, green, 'none', 10);
    parts.push(`<rect x="${x}" y="${y + 28}" width="${w}" height="16" fill="${green}"/>`);
    text(x + 16, y + 29, name, 'class="table-title"');
    fields.forEach((field, i) => {
        const rowY = y + 44 + i * 26;
        if (i % 2 === 1) parts.push(`<rect x="${x + 1}" y="${rowY}" width="${w - 2}" height="26" fill="#f5f8f5"/>`);
        if (field.pk) text(x + 12, rowY + 19, 'PK', `class="key" fill="${green}"`);
        text(x + 42, rowY + 19, field.name, 'class="field"');
        text(x + w - 14, rowY + 19, field.type, `class="type" text-anchor="end" fill="${gray}"`);
        parts.push(`<title>${escape(name + '.' + field.name + (field.note ? ': ' + field.note : ''))}</title>`);
    });
    return { x, y, w, h };
};
const edge = (points, label, lx, ly) => {
    const path = points.map((p, i) => `${i ? 'L' : 'M'}${p[0]} ${p[1]}`).join(' ');
    parts.push(`<path d="${path}" fill="none" stroke="${gray}" stroke-width="2" stroke-dasharray="6 5" marker-start="url(#optional-one)" marker-end="url(#optional-many)"/>`);
    const width = label.length * 7.8 + 16;
    box(lx - 8, ly - 16, width, 23, '#f7faf7', 'none', 4);
    text(lx, ly, label, `class="edge-label" fill="${green}"`);
};

parts.push(`<svg xmlns="http://www.w3.org/2000/svg" width="2120" height="2340" viewBox="0 0 2120 2340" role="img" aria-labelledby="title description">
<title id="title">Pre-existing CAIS tables — crow's foot ERD</title>
<desc id="description">Fifteen original CAIS tables, grouped into program and scheduling, student and schedule references, and tables without confirmed joins. All dotted relationship lines are candidate joins without declared foreign keys. Module additions are excluded.</desc>
<defs>
<marker id="optional-one" markerWidth="34" markerHeight="24" refX="0" refY="12" orient="auto" markerUnits="userSpaceOnUse"><path d="M8 3 V21" fill="none" stroke="${gray}" stroke-width="2"/><circle cx="23" cy="12" r="5" fill="#fff" stroke="${gray}" stroke-width="2"/></marker>
<marker id="optional-many" markerWidth="38" markerHeight="26" refX="38" refY="13" orient="auto" markerUnits="userSpaceOnUse"><circle cx="8" cy="13" r="5" fill="#fff" stroke="${gray}" stroke-width="2"/><path d="M21 13 L38 2 M21 13 L38 13 M21 13 L38 24" fill="none" stroke="${gray}" stroke-width="2"/></marker>
</defs>
<style>text{font-family:Arial,Helvetica,sans-serif;fill:#24352b}.table-title{fill:white;font-size:19px;font-weight:700}.field{font-size:16px}.type{font-size:14px}.key{font-size:11px;font-weight:700}.edge-label{font-size:14px}.heading{font-size:25px;font-weight:700}.muted{font-size:17px;fill:${gray}}</style>`);
box(0, 0, 2120, 2340, '#eef3ee', 'none', 0);
box(0, 0, 2120, 8, yellow, 'none', 0);
text(50, 58, 'CAIS / PRE-EXISTING DATABASE', `font-size="14" font-weight="700" fill="${green}" letter-spacing="2"`);
text(50, 103, 'Programs, subjects & class schedules', `font-size="36" font-weight="700" fill="${green}"`);
text(50, 135, '15 original tables • relevant columns • crow’s foot notation • reviewed 10 October 2026', 'class="muted"');
box(1410, 35, 660, 110, '#fff', '#d6dfd9');
parts.push(`<path d="M1430 66 H1490" stroke="${gray}" stroke-width="2" stroke-dasharray="6 5"/>`);
text(1505, 72, 'Candidate join — no declared FK', 'font-size="17" font-weight="700"');
text(1430, 102, 'o|  zero or one     o<  zero or many     PK  primary key', 'font-size="16"');
text(1430, 127, 'Parent references may be missing or unmatched.', 'font-size="15"');

box(30, 165, 2060, 970, '#f7faf7', '#d6dfd9');
text(55, 203, '01  Programs, majors & scheduled offerings', 'class="heading"');
// Draw routes first so table cards remain above connector lines.
edge([[390, 274], [550, 274]], 'college_id', 430, 261);
edge([[225, 354], [225, 470]], 'college_id', 240, 418);
edge([[725, 458], [725, 610]], 'course_id', 741, 533);
edge([[550, 406], [470, 406], [470, 908], [390, 908]], 'course_id', 412, 852);
edge([[550, 699], [435, 699], [435, 986], [390, 986]], 'major_id', 442, 967);
edge([[900, 354], [985, 354], [985, 510], [1050, 510]], 'course_id', 914, 392);
edge([[390, 560], [415, 560], [415, 806], [1010, 806], [1010, 680], [1050, 680]], 'dept_id', 798, 795);
edge([[1450, 560], [1600, 560]], 'id → subject_code', 1459, 546);
edge([[900, 274], [945, 274], [945, 230], [1520, 230], [1520, 638], [1600, 638]], 'course_id', 1170, 220);
edge([[1820, 406], [1820, 470]], 'semester_id', 1840, 442);

card(0, 'tbl_college', 60, 220, 330);
card(0, 'tbl_department', 60, 470, 330);
card(0, 'tbl_course', 550, 220, 350);
card(0, 'tbl_major', 550, 610, 350);
card(0, 'tbl_course_file', 60, 870, 330);
card(0, 'tbl_subjects', 1050, 470, 400);
card(0, 'tbl_class_schedule', 1600, 470, 440);
card(0, 'tbl_semester', 1600, 220, 440);
box(550, 904, 900, 164, '#fff', '#d6dfd9');
text(575, 940, 'Important distinctions', 'font-size="19" font-weight="700"');
text(575, 971, '• subject_code is numeric; cat_no holds the printable catalog number.', 'font-size="17"');
text(575, 999, '• Neither subjects nor schedules has a major_id column.', 'font-size="17"');
text(575, 1027, '• A curriculum semester position differs from an actual academic term.', 'font-size="17"');
text(575, 1055, '• tbl_major and tbl_course_file use MyISAM.', 'font-size="17"');

box(30, 1160, 2060, 620, '#f7faf7', '#d6dfd9');
text(55, 1201, '02  Student program/major & schedule references', 'class="heading"');
text(55, 1232, 'Repeated tables provide context. Student identity joins are outside this diagram.', 'class="muted"');
edge([[410, 1324], [570, 1324]], 'course_id', 449, 1312);
edge([[410, 1516], [490, 1516], [490, 1428], [570, 1428]], 'major_id', 428, 1466);
edge([[1430, 1324], [1560, 1324]], 'schedid', 1462, 1312);
edge([[1430, 1376], [1480, 1376], [1480, 1585], [1560, 1585]], 'schedid', 1489, 1533);
card(1, 'tbl_course', 60, 1270, 350);
card(1, 'tbl_major', 60, 1450, 350);
card(1, 'tbl_profile', 570, 1270, 390);
card(1, 'tbl_class_schedule', 1050, 1270, 380);
card(1, 'tbl_registration', 1560, 1270, 480);
card(1, 'tbl_grades', 1560, 1510, 480);
text(570, 1570, 'Historical schedule IDs must remain stable', 'font-size="20" font-weight="700"');
text(570, 1604, 'Registrations and grades may reference existing offerings.', 'class="muted"');
text(570, 1634, 'Publishing a curriculum revision must preserve those references.', 'class="muted"');

box(30, 1805, 2060, 450, '#f7faf7', '#d6dfd9');
text(55, 1848, '03  Original tables without confirmed joins', 'class="heading"');
text(55, 1880, 'The original curriculum table has no subject FK. The target of section-list section_id is unconfirmed.', 'class="muted"');
card(2, 'tbl_curriculum', 60, 1920, 400);
card(2, 'tbl_section', 570, 1920, 400);
card(2, 'tbl_section_subjects', 1050, 1920, 400);
card(2, 'tbl_section_subjects_list', 1560, 1920, 480);
text(55, 2205, 'No relationship line is drawn where choosing a target would require an unsupported assumption.', 'class="muted"');

parts.push(`<path d="M50 2283 H2070" stroke="${gold}" stroke-width="2"/>`);
text(50, 2318, 'Original schema only. Excludes curriculum_versions, effective_curricula and the added tbl_subjects.curriculum_id.', 'font-size="17"');
text(2070, 2318, 'CLSU', `text-anchor="end" font-size="18" font-weight="700" fill="${green}"`);
parts.push('</svg>');
const svg = parts.join('\n');
const outputDir = new URL('docs/diagrams/', root);
await mkdir(outputDir, { recursive: true });
await writeFile(new URL('cais-existing-erd.svg', outputDir), svg);
const html = `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CAIS — Original tables ERD</title>
<style>body{margin:0;background:#eef3ee;color:#24352b;font:14px Arial,sans-serif}header{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 18px;background:white;border-bottom:3px solid ${yellow}}h1{font-size:17px;margin:0 auto 0 0}button,a{border:1px solid #d6dfd9;border-radius:6px;padding:8px 13px;background:white;color:${green};font:inherit;text-decoration:none;cursor:pointer}button:focus-visible,a:focus-visible{outline:3px solid ${gold}}#canvas{overflow:auto;height:calc(100dvh - 64px);padding:12px;box-sizing:border-box}svg{display:block;max-width:none;height:auto;box-shadow:0 3px 18px #0001}#hint{color:${gray}}@media print{header{display:none}#canvas{height:auto;overflow:visible;padding:0}svg{width:100%!important;box-shadow:none}}</style>
<header><h1>CAIS / Original tables</h1><span id="hint">Scroll to explore • dotted joins are candidates</span><button id="out" aria-label="Zoom out">−</button><output id="zoom" aria-live="polite"></output><button id="in" aria-label="Zoom in">+</button><button id="fit">Fit width</button><button id="actual">100%</button><a href="cais-existing-erd.svg" download>Download SVG</a></header><main id="canvas" aria-label="Scrollable ERD">${svg}</main>
<script>const diagram=document.querySelector('svg'),canvas=document.getElementById('canvas');let scale=1;function setScale(value){scale=Math.max(.25,Math.min(2,value));diagram.style.width=(2120*scale)+'px';document.getElementById('zoom').textContent=Math.round(scale*100)+'%'}document.getElementById('in').onclick=()=>setScale(scale*1.25);document.getElementById('out').onclick=()=>setScale(scale/1.25);document.getElementById('actual').onclick=()=>setScale(1);document.getElementById('fit').onclick=()=>setScale((canvas.clientWidth-24)/2120);setScale((canvas.clientWidth-24)/2120);</script></html>`;
await writeFile(new URL('cais-existing-erd.html', outputDir), html);
console.log(`Created SVG and HTML viewer in ${fileURLToPath(outputDir)}`);
