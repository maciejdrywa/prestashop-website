"""Regresja filtrów kategorii: filtr dostępności nie może kończyć się błędem 504."""

import re
from time import monotonic

from helpers.cart import get_category_url
from helpers.steps import step
from playwright.sync_api import Page, expect

CATEGORY = "Klamki do drzwi"
# Z pustą pamięcią filtrów odpowiedź trwa kilka sekund; nginx zwraca 504 po 60 s.
FILTER_TIMEOUT_MS = 30_000


def test_unavailable_filter_in_category(page: Page):
    """Filtr „Dostępność: Niedostępne” odpowiada 200 w limicie czasu i zawęża listę produktów."""
    product_count = page.locator("#js-product-list-top .total-products")
    with step("Open the category and find the unavailable filter"):
        page.goto(get_category_url(page, CATEGORY), wait_until="domcontentloaded")
        expect(page.locator("body#category")).to_be_attached()
        total = int(re.search(r"\d+", product_count.inner_text()).group())
        link = page.locator('#search_filters a.js-search-link[href*="Niedost"]').first
        expect(link, "Filter for unavailable products is missing").to_be_attached()
        url = link.get_attribute("href")

    with step("Apply the filter"):
        start = monotonic()
        response = page.goto(url, wait_until="domcontentloaded", timeout=FILTER_TIMEOUT_MS)
        print(f"Unavailable filter: {monotonic() - start:.1f} s", flush=True)
        assert response is not None and response.status == 200, f"Filter returned HTTP {response and response.status}"
        expect(page.locator("#js-active-search-filters")).to_contain_text("Niedostępne")
        expect(page.locator("#js-product-list .product-miniature").first).to_be_visible()
        filtered = int(re.search(r"\d+", product_count.inner_text()).group())
        assert 0 < filtered < total, f"Filter did not narrow the list: {filtered} of {total}"
