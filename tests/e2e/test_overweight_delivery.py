"""Zamówienie powyżej 50 kg: tylko odbiór osobisty i komunikat wyjaśniający brak dostawy."""

from helpers.cart import (
    CART_URL,
    WAIT_UNTIL,
    Product,
    add_product_to_cart,
    open_product,
)
from helpers.catalog import open_source_product
from helpers.checkout import register_customer, save_address, start_checkout
from helpers.steps import step
from playwright.sync_api import Page, expect

MAX_WEIGHT_KG = 50
# Ciężkie produkty bez wariantów: źródłowe ID, fraza wyszukiwania i waga sztuki w kg.
HEAVY_PRODUCTS = [
    (703, "Kanister metalowy 10L", 3.5),
    (700, "Kanister metalowy 5L", 2.5),
    (735, "Klamka zewnętrzna czarna 72 LEWA", 3.0),
    (528, "ANTABA UCHWYT POCHWYT 300", 2.0),
]


def test_overweight_order_offers_only_pickup(page: Page):
    """Powyżej limitu widać wagę koszyka, znikają kurierzy, a odbiór osobisty pozwala przejść do płatności."""
    with step("Fill the cart above the weight limit"):
        weight = 0.0
        for source_id, query, unit_weight in HEAVY_PRODUCTS:
            if weight > MAX_WEIGHT_KG:
                break
            open_source_product(page, source_id, query)
            product_id, name, available, stock = open_product(page, page.url)
            if not available or not stock:
                continue
            add_product_to_cart(page, Product(product_id, name, page.url, int(stock)))
            weight += unit_weight * int(stock)
        assert weight > MAX_WEIGHT_KG, f"Not enough heavy products in stock: {weight} kg"

    with step("Open the delivery step"):
        page.goto(CART_URL, wait_until=WAIT_UNTIL)
        start_checkout(page)
        save_address(page, register_customer(page))

    with step("Verify the notice and that only pickup is offered"):
        delivery = page.locator("#checkout-delivery-step")
        notice = delivery.locator(".js-overweight-notice")
        expect(notice).to_be_visible()
        expect(notice).to_contain_text(f"waży {weight:g} kg".replace(".", ","))
        expect(notice).to_contain_text(f"limit {MAX_WEIGHT_KG} kg")
        expect(delivery.locator(".carrier-name")).to_have_text(["Odbiór osobisty"])

    with step("Continue to payment with pickup"):
        delivery.locator('button[name="confirmDeliveryOption"]').click()
        expect(page.locator("#checkout-payment-step.-current")).to_be_visible(timeout=15_000)
