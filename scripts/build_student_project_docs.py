from __future__ import annotations

import re
from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
SOURCE_DIR = ROOT / "docs" / "student-projects"
OUTPUT_DIR = SOURCE_DIR / "word"

ACCENT = RGBColor(8, 127, 140)
ACCENT_DARK = RGBColor(16, 72, 82)
INK = RGBColor(27, 48, 54)
MUTED = RGBColor(96, 118, 123)
LIGHT_FILL = "E8F2F3"
TABLE_BORDER = "B9CED1"


def set_run_font(run, size=None, color=None, bold=None):
    run.font.name = "Calibri"
    run._element.get_or_add_rPr().rFonts.set(qn("w:eastAsia"), "Microsoft YaHei")
    if size is not None:
        run.font.size = Pt(size)
    if color is not None:
        run.font.color.rgb = color
    if bold is not None:
        run.bold = bold


def set_cell_margins(cell, top=80, start=120, bottom=80, end=120):
    tc = cell._tc
    tc_pr = tc.get_or_add_tcPr()
    tc_mar = tc_pr.first_child_found_in("w:tcMar")
    if tc_mar is None:
        tc_mar = OxmlElement("w:tcMar")
        tc_pr.append(tc_mar)
    for margin, value in (("top", top), ("start", start), ("bottom", bottom), ("end", end)):
        node = tc_mar.find(qn(f"w:{margin}"))
        if node is None:
            node = OxmlElement(f"w:{margin}")
            tc_mar.append(node)
        node.set(qn("w:w"), str(value))
        node.set(qn("w:type"), "dxa")


def set_table_geometry(table, widths):
    table.autofit = False
    table.alignment = WD_TABLE_ALIGNMENT.LEFT
    tbl_pr = table._tbl.tblPr

    tbl_w = tbl_pr.first_child_found_in("w:tblW")
    tbl_w.set(qn("w:w"), "9360")
    tbl_w.set(qn("w:type"), "dxa")

    tbl_ind = tbl_pr.first_child_found_in("w:tblInd")
    if tbl_ind is None:
        tbl_ind = OxmlElement("w:tblInd")
        tbl_pr.append(tbl_ind)
    tbl_ind.set(qn("w:w"), "120")
    tbl_ind.set(qn("w:type"), "dxa")

    borders = tbl_pr.first_child_found_in("w:tblBorders")
    if borders is None:
        borders = OxmlElement("w:tblBorders")
        tbl_pr.append(borders)
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        border = OxmlElement(f"w:{edge}")
        border.set(qn("w:val"), "single")
        border.set(qn("w:sz"), "5")
        border.set(qn("w:color"), TABLE_BORDER)
        borders.append(border)

    grid = table._tbl.tblGrid
    for child in list(grid):
        grid.remove(child)
    for width in widths:
        col = OxmlElement("w:gridCol")
        col.set(qn("w:w"), str(width))
        grid.append(col)

    for row in table.rows:
        for index, cell in enumerate(row.cells):
            tc_w = cell._tc.get_or_add_tcPr().first_child_found_in("w:tcW")
            tc_w.set(qn("w:w"), str(widths[index]))
            tc_w.set(qn("w:type"), "dxa")
            set_cell_margins(cell)
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER


def shade_cell(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def add_page_number(paragraph):
    paragraph.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    run = paragraph.add_run("第 ")
    set_run_font(run, size=9, color=MUTED)
    fld = OxmlElement("w:fldSimple")
    fld.set(qn("w:instr"), "PAGE")
    paragraph._p.append(fld)
    run = paragraph.add_run(" 页")
    set_run_font(run, size=9, color=MUTED)


def configure_document(doc):
    section = doc.sections[0]
    section.top_margin = Inches(0.78)
    section.bottom_margin = Inches(0.78)
    section.left_margin = Inches(1)
    section.right_margin = Inches(1)
    section.header_distance = Inches(0.35)
    section.footer_distance = Inches(0.35)

    normal = doc.styles["Normal"]
    normal.font.name = "Calibri"
    normal._element.rPr.rFonts.set(qn("w:eastAsia"), "Microsoft YaHei")
    normal.font.size = Pt(11)
    normal.font.color.rgb = INK
    normal.paragraph_format.space_before = Pt(0)
    normal.paragraph_format.space_after = Pt(6)
    normal.paragraph_format.line_spacing = 1.25

    heading_tokens = {
        "Heading 1": (16, 18, 10, ACCENT_DARK),
        "Heading 2": (13, 14, 7, ACCENT),
        "Heading 3": (12, 10, 5, ACCENT_DARK),
    }
    for style_name, (size, before, after, color) in heading_tokens.items():
        style = doc.styles[style_name]
        style.font.name = "Calibri"
        style._element.rPr.rFonts.set(qn("w:eastAsia"), "Microsoft YaHei")
        style.font.size = Pt(size)
        style.font.bold = True
        style.font.color.rgb = color
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)
        style.paragraph_format.keep_with_next = True

    for style_name in ("List Bullet", "List Number"):
        style = doc.styles[style_name]
        style.font.name = "Calibri"
        style._element.rPr.rFonts.set(qn("w:eastAsia"), "Microsoft YaHei")
        style.font.size = Pt(11)
        style.paragraph_format.left_indent = Inches(0.375)
        style.paragraph_format.first_line_indent = Inches(-0.188)
        style.paragraph_format.space_after = Pt(4)
        style.paragraph_format.line_spacing = 1.25

    header = section.header
    p = header.paragraphs[0]
    p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    p.paragraph_format.space_after = Pt(0)
    run = p.add_run("鲸贝AI+  ·  大学生新媒体创业实践")
    set_run_font(run, size=9, color=MUTED, bold=True)

    footer = section.footer
    add_page_number(footer.paragraphs[0])


def add_formatted_text(paragraph, text, *, base_size=11, base_color=INK):
    parts = re.split(r"(\*\*.+?\*\*)", text)
    for part in parts:
        if not part:
            continue
        bold = part.startswith("**") and part.endswith("**")
        value = part[2:-2] if bold else part
        run = paragraph.add_run(value)
        set_run_font(run, size=base_size, color=base_color, bold=bold)


def add_title_block(doc, title, subtitle):
    kicker = doc.add_paragraph()
    kicker.paragraph_format.space_before = Pt(10)
    kicker.paragraph_format.space_after = Pt(7)
    set_run_font(kicker.add_run("鲸贝AI+项目执行书"), size=10, color=ACCENT, bold=True)

    title_p = doc.add_paragraph()
    title_p.paragraph_format.space_before = Pt(0)
    title_p.paragraph_format.space_after = Pt(8)
    title_p.paragraph_format.keep_with_next = True
    set_run_font(title_p.add_run(title), size=24, color=ACCENT_DARK, bold=True)

    subtitle_p = doc.add_paragraph()
    subtitle_p.paragraph_format.space_after = Pt(18)
    set_run_font(subtitle_p.add_run(subtitle), size=11, color=MUTED)

    rule = doc.add_paragraph()
    rule.paragraph_format.space_after = Pt(10)
    p_pr = rule._p.get_or_add_pPr()
    p_bdr = OxmlElement("w:pBdr")
    bottom = OxmlElement("w:bottom")
    bottom.set(qn("w:val"), "single")
    bottom.set(qn("w:sz"), "12")
    bottom.set(qn("w:color"), "087F8C")
    p_bdr.append(bottom)
    p_pr.append(p_bdr)


def add_table(doc, rows):
    column_count = len(rows[0])
    if column_count == 3:
        widths = [1700, 3500, 4160]
    elif column_count == 4:
        widths = [1300, 2600, 2730, 2730]
    else:
        widths = [9360 // column_count] * column_count
        widths[-1] += 9360 - sum(widths)

    table = doc.add_table(rows=len(rows), cols=column_count)
    table.rows[0]._tr.get_or_add_trPr().append(OxmlElement("w:tblHeader"))
    for row_index, row in enumerate(rows):
        for column_index, value in enumerate(row):
            cell = table.cell(row_index, column_index)
            cell.text = ""
            p = cell.paragraphs[0]
            p.paragraph_format.space_before = Pt(0)
            p.paragraph_format.space_after = Pt(0)
            p.paragraph_format.line_spacing = 1.15
            add_formatted_text(
                p,
                value,
                base_size=9.5 if column_count >= 3 else 10,
                base_color=ACCENT_DARK if row_index == 0 else INK,
            )
            if row_index == 0:
                for run in p.runs:
                    run.bold = True
                shade_cell(cell, LIGHT_FILL)
    set_table_geometry(table, widths)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def add_image(doc, image_path, alt_text):
    paragraph = doc.add_paragraph()
    paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
    paragraph.paragraph_format.space_before = Pt(6)
    paragraph.paragraph_format.space_after = Pt(4)
    paragraph.add_run().add_picture(str(image_path), width=Inches(6.15))

    caption = doc.add_paragraph()
    caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    caption.paragraph_format.space_after = Pt(10)
    set_run_font(caption.add_run(f"图：{alt_text}"), size=9, color=MUTED)


def parse_table(lines, start):
    rows = []
    index = start
    while index < len(lines) and lines[index].strip().startswith("|"):
        cells = [cell.strip() for cell in lines[index].strip().strip("|").split("|")]
        if not all(re.fullmatch(r":?-{3,}:?", cell) for cell in cells):
            rows.append(cells)
        index += 1
    return rows, index


def markdown_to_docx(source_path, output_path):
    lines = source_path.read_text(encoding="utf-8").splitlines()
    doc = Document()
    configure_document(doc)

    source_title = lines[0].lstrip("# ").strip()
    subtitle = "学生可直接阅读和执行的项目说明 · 试行版"
    add_title_block(doc, source_title, subtitle)

    index = 1
    while index < len(lines):
        raw = lines[index]
        text = raw.strip()
        if not text:
            index += 1
            continue
        if text.startswith("|"):
            rows, index = parse_table(lines, index)
            add_table(doc, rows)
            continue
        image_match = re.fullmatch(r"!\[(.+?)\]\((.+?)\)", text)
        if image_match:
            image_path = (source_path.parent / image_match.group(2)).resolve()
            add_image(doc, image_path, image_match.group(1))
            index += 1
            continue
        if text.startswith("### "):
            p = doc.add_paragraph(style="Heading 3")
            add_formatted_text(p, text[4:], base_size=12, base_color=ACCENT_DARK)
        elif text.startswith("## "):
            p = doc.add_paragraph(style="Heading 1")
            add_formatted_text(p, text[3:], base_size=16, base_color=ACCENT_DARK)
        elif re.match(r"^\d+\.\s+", text):
            value = re.sub(r"^\d+\.\s+", "", text)
            p = doc.add_paragraph(style="List Number")
            add_formatted_text(p, value)
        elif text.startswith("- "):
            p = doc.add_paragraph(style="List Bullet")
            add_formatted_text(p, text[2:])
        else:
            p = doc.add_paragraph()
            add_formatted_text(p, text)
        index += 1

    doc.core_properties.title = source_title
    doc.core_properties.subject = "鲸贝AI+大学生新媒体创业实践"
    doc.core_properties.author = "鲸贝AI+项目团队"
    doc.save(output_path)


def main():
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)
    for source in sorted(SOURCE_DIR.glob("*.md")):
        output = OUTPUT_DIR / f"{source.stem}.docx"
        markdown_to_docx(source, output)
        print(output)


if __name__ == "__main__":
    main()
