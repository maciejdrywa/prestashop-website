<?php
declare(strict_types=1);

/**
 * Test rozpoznawania produktów demonstracyjnych i kolejności czyszczenia katalogu.
 *
 * Wywołanie jako www-data w kontenerze z danymi wymaganymi przez scenariusz
 * php /opt/shop/init/tests/storefront-test.php
 *
 * Sprawdza definicje i plan etapów bez uruchamiania konfiguratorów.
 * Kod zakończenia 0 oznacza spełnienie asercji, a 1 nieudany scenariusz.
 */

require_once __DIR__ . '/../lib/storefront.php';
require_once __DIR__ . '/../lib/initialization.php';

try {
    $signatures = ShopInit\demoProductSignatures();
    if (count($signatures) !== 19) {
        throw new RuntimeException('Unexpected demo signature list.');
    }
    foreach ($signatures as $reference => $name) {
        if (!ShopInit\isInstallerDemoProduct($reference, $name)
            || ShopInit\isInstallerDemoProduct('pandomu-5', $name)
            || ShopInit\isInstallerDemoProduct($reference, 'Custom product')
            || ShopInit\isInstallerDemoProduct('demo_9999', $name)) {
            throw new RuntimeException('Demo identification does not protect other products.');
        }
    }
    $demo = fn (int $id, int $parent, int $depth, string $name, string $slug, string $text, int $products = 0): array =>
        ['id_category' => $id, 'id_parent' => $parent, 'level_depth' => $depth, 'name' => $name, 'link_rewrite' => $slug,
            'description' => '<p>' . $text . ' more text</p>', 'products' => $products];
    $clothes = 'Discover our favorites fashionable discoveries,';
    $men = "T-shirts, sweaters, hoodies and men's accessories.";
    $art = 'Framed poster and vector images,';
    $removed = fn (array $rows): array => array_column(ShopInit\removableDemoCategories($rows), 'id_category');
    if ($removed([$demo(30, 2, 2, 'Clothes', 'clothes', $clothes), $demo(40, 30, 3, 'Men', 'men', $men)]) !== [40, 30]) {
        throw new RuntimeException('Empty demo categories are not removed children first, independently of ID.');
    }
    if ($removed([$demo(3, 2, 2, 'Art', 'art', 'My own gallery'), $demo(4, 2, 2, 'Sztuka', 'art', $art),
        $demo(5, 2, 2, 'Art', 'art', $art, 1), $demo(6, 2, 2, 'Clothes', 'clothes', $clothes),
        $demo(7, 6, 3, 'Moje', 'moje', 'Own'), $demo(8, 2, 2, 'Clothes', 'clothes', $clothes),
        $demo(9, 8, 3, 'Men', 'men', $men, 2)]) !== []) {
        throw new RuntimeException('Edited, used or user-extended categories must be preserved.');
    }
    $order = fn (int $id, string $reference, string $key, string $email): array =>
        ['id_order' => $id, 'reference' => $reference, 'secure_key' => $key, 'email' => $email];
    $key = ShopInit\DEMO_ORDER_SECURE_KEY;
    $email = ShopInit\DEMO_CUSTOMER_EMAIL;
    if (ShopInit\removableDemoOrders([$order(9, 'XKBKNABJK', $key, $email), $order(1, 'ABCDEFGHI', $key, $email),
        $order(2, 'OHSATSERP', str_repeat('a', 32), $email), $order(3, 'UOYEVOLI', $key, 'klient@example.com')]) !== [9]) {
        throw new RuntimeException('Only installer demo orders may be removed.');
    }
    $texts = ShopInit\demoPartnerSignatures()['Manufacturer']['descriptions'];
    $partner = fn (int $id, string $name, string $text = '', int $products = 0, int $texts = 0, ?string $aliases = null): array =>
        ['id' => $id, 'name' => $name, 'description' => '<p>' . $text . ' </p>', 'products' => $products, 'texts' => $texts, 'aliases' => $aliases];
    $studio = $texts['Studio Design'];
    $brands = [$partner(1, 'Studio Design', $studio, 1), $partner(2, 'Studio Design', $studio, 0, 1), $partner(3, 'PORTA'),
        $partner(4, 'Studio Design', $studio, 0, 0, 'Biuro'), $partner(5, 'Studio Design', 'Własny opis'),
        $partner(7, 'Studio Design', $studio, 0, 0, 'manufacturer'), $partner(8, 'Graphic Corner', $texts['Graphic Corner'])];
    $suppliers = [$partner(5, 'Fashion supplier', '', 0, 0, 'supplier'), $partner(6, 'Studio Design', $studio), $partner(7, 'Accessories supplier', 'Własny opis')];
    if (array_column(ShopInit\removableDemoPartners('Manufacturer', $brands), 'id') !== [7, 8]
        || array_column(ShopInit\removableDemoPartners('Supplier', $suppliers), 'id') !== [5]) {
        throw new RuntimeException('Only unused and unedited installer brands and suppliers may be removed.');
    }
    $option = fn (int $id, string $name, array $values, int $uses = 0): array => ['id' => $id, 'name' => $name, 'uses' => $uses, 'values' => $values];
    $ids = fn (array $rows): array => array_column($rows, 'id');
    $colors = array_map(fn (array $names): string => $names[count($names) - 1], ShopInit\demoOptionSignatures()['AttributeGroup'][1]['values']);
    if ($ids(ShopInit\removableDemoOptions('AttributeGroup', [$option(1, 'Rozmiar', ['XL', 'S', 'M', 'L']), $option(2, 'Kolor', $colors),
            $option(3, 'Rozmiar', ['S', 'M', 'L', 'XL'], 1), $option(4, 'Rozmiar', ['S', 'M', 'L', 'XL', 'XXL']),
            $option(5, 'Dimension', ['40x60cm', '60x90cm']), $option(6, 'Dimension', ['40x60cm', '60x90cm', '90x200cm']),
            $option(7, 'WYBIERZ KOLOR', $colors)])) !== [1, 2]
        || $ids(ShopInit\removableDemoOptions('Feature', [$option(1, 'Property', ['Long sleeves', 'Short sleeves', 'Removable cover', '120 pages']),
            $option(2, 'Composition', ['Drewno'])])) !== [1]) {
        throw new RuntimeException('Only unused and unedited installer attributes and features may be removed.');
    }
    $store = fn (int $id, string $address, string $city, string $extra = '', string $weekday = '09:00 - 19:00'): array =>
        ['id' => $id, 'name' => 'Dade County', 'hours' => ' ' . json_encode([...array_fill(0, 5, [$weekday]), ['10:00 - 16:00'], ['10:00 - 16:00']]), 'address1' => $address, 'postcode' => '33135', 'city' => $city, 'extra' => $extra];
    if ($ids(ShopInit\removableDemoStores([$store(1, '3030 SW 8th St Miami', 'Miami'), $store(2, 'Własna 1', 'Miami'),
        $store(3, '3030 SW 8th St Miami', 'Gdańsk'), $store(4, '3030 SW 8th St Miami', 'Miami', 'sklep@example.com'),
        $store(5, '3030 SW 8th St Miami', 'Miami', '', '08:00 - 16:00')])) !== [1]) {
        throw new RuntimeException('Only unedited installer stores may be removed.');
    }
    if (ShopInit\initializationStages()[0]['script'] !== 'configure-storefront.php') {
        throw new RuntimeException('Storefront cleanup must precede catalog import.');
    }
    echo "OK: 19 installer signatures, protection of imported/custom products and initialization ordering. No database changes.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'TEST FAILED: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
