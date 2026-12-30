"""Kontrola pobranej faktury VAT w formacie PDF."""

import re
from io import BytesIO

from pypdf import PdfReader


def assert_invoice_pdf(content: bytes, reference: str, filename: str) -> int:
    """Sprawdza PDF ze stronami, referencją zamówienia i numerem faktury z nazwy pliku; zwraca liczbę stron."""
    # PrestaShop nazywa plik numerem faktury: prefiks i co najmniej 6 cyfr, np. FV000001.pdf.
    match = re.fullmatch(r"([^\s.]*[0-9]{6,})\.pdf", filename, re.I)
    assert match, f"Invoice file name does not contain an invoice number: {filename!r}"
    number = match.group(1)
    assert content, "Invoice file is empty"
    # Sklep zgłasza brak faktury zwykłym tekstem, więc najpierw sprawdzamy sygnaturę pliku.
    assert content.startswith(b"%PDF-"), f"Invoice is not a PDF file, it starts with: {content[:80]!r}"
    assert b"%%EOF" in content[-1024:], "Invoice PDF is truncated: missing end-of-file marker"
    try:
        reader = PdfReader(BytesIO(content))
        page_count = len(reader.pages)
        text = "\n".join(page.extract_text() or "" for page in reader.pages)
    except Exception as error:  # pypdf zgłasza różne typy wyjątków dla uszkodzonych plików.
        raise AssertionError(f"Invoice PDF cannot be read: {error}") from error
    assert page_count >= 1, "Invoice PDF has no pages"
    assert text.strip(), "Invoice PDF contains no text"
    # Ekstrakcja tekstu może rozdzielać znaki odstępami, dlatego porównujemy bez białych znaków.
    compact = re.sub(r"\s+", "", text)
    assert reference in compact, f"Invoice PDF does not mention order {reference}"
    # Na fakturze numer ma separatory (#FV/000001), których nazwa pliku nie zawiera.
    assert number in compact.replace("/", ""), f"Invoice PDF does not mention invoice number {number}"
    return page_count
