"""Extract table-based Program of Study sections; never infer official metadata."""
import argparse
import json
import re
import sys

import pdfplumber


def text(value):
    # Join PDF wrapping only; retain internal spaces, spelling, case and dash cells.
    return value.replace('\n', ' ').strip() if value is not None else None


def number(value):
    if value is not None and re.fullmatch(r'\d+(?:\.\d+)?', value.strip()):
        return float(value) if '.' in value else int(value)
    return None


ORDINALS = {'first': 1, 'second': 2, 'third': 3, 'fourth': 4, 'fifth': 5, 'sixth': 6}


def placement(value, kind):
    value = value.lower()
    if kind == 'semester' and re.search(r'\b(summer|midyear|mid-year)\b', value):
        return 3
    match = re.search(r'\b(first|second|third|fourth|fifth|sixth|[1-6](?:st|nd|rd|th)?)\s+' + kind, value)
    if not match:
        match = re.search(r'\b' + kind + r'\s+([1-6])\b', value)
    if match:
        return ORDINALS.get(match[1], int(match[1][0]) if match[1][0].isdigit() else None)
    return None


def header_map(row):
    mapping = {}
    for index, cell in enumerate(row):
        value = (text(cell) or '').lower()
        if re.search(r'(catalog|catalogue|course|subject).*(no\.?|number|code)', value) or value in ('code', 'catalogue', 'catalog'):
            mapping['code'] = index
        elif 'title' in value or value in ('description', 'course description', 'subject description'):
            mapping['title'] = index
        elif 'prereq' in value or 'pre-req' in value or 'pre req' in value:
            mapping['prerequisites'] = index
        elif 'total' in value and ('unit' in value or 'credit' in value):
            mapping['units'] = index
        elif re.fullmatch(r'(lec|lecture)(\.?| units?)?', value):
            mapping['lecture_units'] = index
        elif re.fullmatch(r'(lab|laboratory)(\.?| units?)?', value):
            mapping['laboratory_units'] = index
        elif value in ('units', 'credit units', 'credits'):
            mapping['units'] = index
    return mapping


def parse_tables(pages):
    subjects, totals, warnings, source_rows = [], [], [], []
    year = semester = group = None
    mapping = {}
    previous_width = None
    elective_mode = False
    for page_number, tables in pages:
        for rows in tables:
            if not rows:
                continue
            # Rebuild column positions from this table's headers, even on continuation pages.
            table_mapping = {}
            for raw in rows:
                detected = header_map(raw)
                if 'code' in detected and 'title' in detected:
                    table_mapping.update(detected)
                elif table_mapping and ('lecture_units' in detected or 'laboratory_units' in detected):
                    table_mapping.update(detected)
            if table_mapping:
                mapping = table_mapping
            elif previous_width != max(map(len, rows)):
                mapping = {}
            previous_width = max(map(len, rows))
            for raw in rows:
                cells = [text(cell) for cell in raw]
                joined = ' '.join(cell for cell in cells if cell)
                if not joined:
                    continue
                source_rows.append({'page': page_number, 'cells': raw})
                detected = header_map(raw)
                if ('code' in detected and 'title' in detected) or set(detected).issubset({'lecture_units', 'laboratory_units'}) and detected:
                    continue
                is_heading = sum(bool(cell) for cell in cells) <= 2
                new_year = placement(joined, 'year') if is_heading else None
                new_semester = placement(joined, 'semester') if is_heading else None
                if new_year or new_semester:
                    if new_year:
                        year, semester = new_year, None
                        elective_mode, group = False, None
                    if new_semester:
                        semester = new_semester
                    continue
                if re.search(r'\blist of\b.*\belectives?\b|^elective (options|courses)', joined, re.I):
                    elective_mode, group = True, joined
                    continue
                if elective_mode and sum(bool(cell) for cell in cells) == 1 and not re.search(r'\d', joined):
                    group = joined
                    continue
                if not {'code', 'title', 'units'}.issubset(mapping):
                    warnings.append({'page': page_number, 'message': 'Unrecognized table row: ' + joined[:180]})
                    continue

                def cell(field):
                    index = mapping.get(field)
                    return cells[index] if index is not None and index < len(cells) else None

                if re.search(r'\btotal\b', joined, re.I) and (not cell('code') or re.match(r'^(grand\s+)?total\b', cell('code'), re.I)):
                    if not elective_mode and number(cell('units')) is not None:
                        totals.append({'year_level': year, 'semester': semester, 'units': number(cell('units')), 'page': page_number})
                    continue
                if not cell('code') and cell('title') and subjects and all(not cell(field) for field in ['units', 'lecture_units', 'laboratory_units']):
                    subjects[-1]['title'] += ' ' + cell('title')
                    if cell('prerequisites'):
                        subjects[-1]['prerequisites'] = (subjects[-1]['prerequisites'] or '') + ' ' + cell('prerequisites')
                    continue
                if not cell('code') or not cell('title'):
                    warnings.append({'page': page_number, 'message': 'Row needs review and may need to be added manually: ' + joined[:180]})
                    continue
                entry_type = 'Elective option' if elective_mode else 'Checklist course'
                if not elective_mode and ('_' in cell('code') or re.fullmatch(r'\(?[\w ]*Elective\s+\d+\)?', cell('title'), re.I)):
                    entry_type = 'Elective slot'
                subject = {
                    'code': cell('code'), 'title': cell('title'),
                    'lecture_units': cell('lecture_units'), 'laboratory_units': cell('laboratory_units'),
                    'units': number(cell('units')), 'prerequisites': cell('prerequisites'),
                    'year_level': None if elective_mode else year,
                    'semester': None if elective_mode else semester,
                    'entry_type': entry_type, 'elective_group': group if elective_mode else None,
                    'source_page': page_number,
                }
                subjects.append(subject)
                if subject['units'] is None or (not elective_mode and (year is None or semester is None)):
                    warnings.append({'page': page_number, 'message': cell('code') + ': fill in missing units or year/semester before saving.'})
                lecture = number(subject['lecture_units'])
                laboratory = number(subject['laboratory_units'])
                if lecture is not None and laboratory is not None and lecture + laboratory != subject['units']:
                    warnings.append({'page': page_number, 'message': cell('code') + ': lecture plus laboratory units differ from the printed total. Printed values retained.'})
                if len(subjects) > 500:
                    raise ValueError('The selected section contains more than 500 rows. Select only the Program of Study pages.')
    for total in totals:
        actual = sum(row['units'] or 0 for row in subjects if row['entry_type'] != 'Elective option' and row['year_level'] == total['year_level'] and row['semester'] == total['semester'])
        if actual != total['units']:
            warnings.append({'page': total['page'], 'message': 'Extracted semester units do not match the printed subtotal. Check for missing rows.'})
    if not subjects:
        raise ValueError('No checklist rows were recognized. Select the Program of Study page range and use a PDF with selectable text and table columns.')
    return {'subjects': subjects, 'semester_totals': totals, 'review_notes': warnings, 'source_rows': source_rows}


def extract(path, start=None, end=None, max_pages=150):
    with pdfplumber.open(path) as pdf:
        if len(pdf.pages) > max_pages:
            raise ValueError(f'This PDF exceeds the {max_pages}-page limit.')
        if start and (start < 1 or end < start or end > len(pdf.pages)):
            raise ValueError('The page range is outside this PDF. Use PDF page numbers, starting at 1.')
        selected = []
        started = bool(start)
        section = None
        for index, page in enumerate(pdf.pages):
            page_number = index + 1
            if start and not start <= page_number <= end:
                continue
            content = page.extract_text() or ''
            if not started:
                heading = re.search(r'^\s*(\d+(?:\.\d+)*\.?)?\s*Program\s+of\s+Study\s*$', content, re.I | re.M)
                if not heading:
                    continue
                section = heading[1].rstrip('.') if heading[1] else None
                started = True
            elif not start:
                # Stop at the next numbered document section, not at a page break.
                headings = re.findall(r'^\s*(\d+\.(?:\d+\.?)*)(?:\s+)[A-Za-z]', content, re.M)
                if section and any(item.rstrip('.') != section for item in headings):
                    break
            tables = []
            previous_bottom = 0
            for table in page.find_tables():
                # Some programs print year/semester headings above, rather than inside, the grid.
                heading_rows = []
                if table.bbox[1] > previous_bottom:
                    gap = page.crop((0, previous_bottom, page.width, table.bbox[1])).extract_text() or ''
                    for line in gap.splitlines():
                        if placement(line, 'year') or placement(line, 'semester') or re.search(r'^((list of .*|professional )electives|major in)\b', line, re.I):
                            heading_rows.append([line])
                tables.append(heading_rows + table.extract())
                previous_bottom = table.bbox[3]
            if not tables and selected and not start:
                break
            if tables:
                selected.append((page_number, tables))
        if not started:
            raise ValueError('Program of Study was not found. Enter its PDF page range. Scanned PDFs need a selectable text layer before import.')
        result = parse_tables(selected)
        result['pages'] = [page for page, _ in selected]
        result['page_count'] = len(pdf.pages)
        return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('pdf')
    parser.add_argument('--start', type=int)
    parser.add_argument('--end', type=int)
    parser.add_argument('--max-pages', type=int, default=150)
    args = parser.parse_args()
    try:
        result = extract(args.pdf, args.start, args.end, args.max_pages)
        print(json.dumps(result, ensure_ascii=True))
    except ValueError as error:
        print(json.dumps({'error': str(error)}))
        sys.exit(2)
    except Exception:
        print(json.dumps({'error': 'This PDF could not be read. Check that it is a valid, unencrypted PDF with selectable text.'}))
        sys.exit(3)
