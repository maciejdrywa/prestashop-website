from typing import List, Optional

from parser_classes.ProductVariant import ProductVariant
from pydantic import BaseModel, Field


class ProductFeature(BaseModel):
    name: str
    value: str


class Product(BaseModel):
    """Opisuje eksport produktu zgodny z kontraktem importera PrestaShop."""
    product_id: str = Field(min_length=1)
    product_url: str
    name: str = Field(min_length=1)
    description: str = Field(min_length=1)
    description_short: str = ""
    breadcrumbs: List[str]
    category_paths: List[List[str]] = Field(default_factory=list)
    category_source_urls: List[str] = Field(default_factory=list)
    price_brutto: float = Field(gt=0)
    price_netto: float = Field(gt=0)
    vat_rate: float
    weight: Optional[float] = None
    images: List[str]
    cover_image: Optional[str] = None
    source_placeholder: Optional[str] = None
    variants: List[ProductVariant] = Field(default_factory=list)
    stock: Optional[int] = None
    features: List[ProductFeature] = Field(default_factory=list)
