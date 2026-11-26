"""Extract the architecture document to plain text. Read-only: the .docx is never written.

Paragraphs and tables keep document order. Headings are prefixed with '#', list items with '-',
table rows are one line with ' | ' between cells, figures become '[FIGURE image1.png]'.

    docker run --rm -v "$PWD":/w:ro -w /w python:3.12-slim sh -c \
      "pip install -q python-docx==1.2.0 && python3 -I scripts/planning/extract_docx.py docs/architecture/<file>.docx" \
      > storage/app/private/arch.txt

Summary and problems go to stderr. Exit code 1 if any text in the document is missing from the output.
"""
import hashlib
import re
import sys

import docx
from docx.oxml.ns import qn
from docx.table import Table
from docx.text.paragraph import Paragraph

NUMBERED = re.compile(r"^\d+(?:\.\d+)*(?:\.|–\d+(?:\.\d+)*)? \S")


def paragraph_text(p, document):
    parts = []
    for node in p._p.iter():
        if node.tag == qn("w:t"):
            parts.append(node.text or "")
        elif node.tag == qn("w:tab") and node.getparent().tag == qn("w:r"):
            parts.append("\t")
        elif node.tag in (qn("w:br"), qn("w:cr")):
            parts.append("\n")
        elif node.tag == qn("w:noBreakHyphen"):
            parts.append("-")
        elif node.tag == qn("a:blip"):
            rel = node.get(qn("r:embed"))
            parts.append(f"[FIGURE {document.part.rels[rel].target_part.partname.rsplit('/', 1)[1]}]")
    return "".join(parts).strip()


def blocks(parent, document):
    """Yield Paragraph and Table objects of a body or content control, in document order."""
    for child in parent.iterchildren():
        if child.tag == qn("w:p"):
            yield Paragraph(child, document)
        elif child.tag == qn("w:tbl"):
            yield Table(child, document)
        elif child.tag in (qn("w:sdt"), qn("w:sdtContent")):
            yield from blocks(child, document)


def cell_text(cell, document):
    out = []
    for block in blocks(cell._tc, document):
        if isinstance(block, Table):
            out += [" / ".join(cell_text(c, document) for c in row.cells) for row in block.rows]
        else:
            text = paragraph_text(block, document)
            if text:
                out.append(text.replace("\n", " "))
    return " ; ".join(out)


def row_cells(row):
    """Cells of a row, with a merged cell listed once."""
    seen = []
    for cell in row.cells:
        if not any(cell._tc is other._tc for other in seen):
            seen.append(cell)
    return seen


def main(path):
    with open(path, "rb") as handle:
        before = hashlib.sha256(handle.read()).hexdigest()
    document = docx.Document(path)
    lines, sections, figures, paragraphs, tables = [], [], 0, 0, 0
    for block in blocks(document.element.body, document):
        if isinstance(block, Table):
            tables += 1
            lines.append(f"[TABLE {tables}]")
            lines += [" | ".join(cell_text(c, document) for c in row_cells(row)) for row in block.rows]
            lines.append(f"[/TABLE {tables}]")
            continue
        text = paragraph_text(block, document)
        if not text:
            continue
        paragraphs += 1
        figures += text.count("[FIGURE ")
        style = (block._p.pPr.pStyle.val if block._p.pPr is not None and block._p.pPr.pStyle is not None else "")
        heading = re.fullmatch(r"Heading(\d)", style)
        if heading:
            lines += ["", "#" * int(heading.group(1)) + " " + text]
            if NUMBERED.match(text):
                sections.append(text)
        elif block._p.pPr is not None and block._p.pPr.numPr is not None:
            lines.append("- " + text)
        else:
            lines.append(text)
    output = "\n".join(lines) + "\n"
    print(output)

    squash = lambda s: re.sub(r"\s+", "", s)
    flat = squash(re.sub(r"\[FIGURE [^\]]+\]", "", output))
    missing = []
    for p in document.element.body.iter(qn("w:p")):
        text = squash("".join(t.text or "" for t in p.iter(qn("w:t"))))
        if text and text not in flat:
            missing.append(text[:80])
    with open(path, "rb") as handle:
        after = hashlib.sha256(handle.read()).hexdigest()
    say = lambda *a: print(*a, file=sys.stderr)
    say(f"sha256 before: {before}")
    say(f"sha256 after:  {after}")
    say(f"paragraphs={paragraphs} tables={tables} figures={figures} numbered_sections={len(sections)} "
        f"unique_numbered_sections={len(set(sections))} words={len(output.split())}")
    say(f"paragraphs missing from the output: {len(missing)}")
    for item in missing:
        say("  missing:", item)
    return 0 if not missing and before == after else 1


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit("usage: extract_docx.py <document.docx>")
    sys.exit(main(sys.argv[1]))
