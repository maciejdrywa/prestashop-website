<?php
declare(strict_types=1);

/**
 * Test hierarchii menu, kolejności rodzeństwa i walidacji źródłowych ścieżek.
 *
 * Wywołanie jako www-data w kontenerze z danymi wymaganymi przez scenariusz
 * php /opt/shop/init/tests/menu-test.php
 *
 * Korzysta z lokalnego categories.json oraz błędnych fixture w pamięci.
 * Kod zakończenia 0 oznacza spełnienie asercji, a 1 nieudany scenariusz.
 */

require_once __DIR__ . '/../lib/menu.php';

/**
 * Wymaga spełnienia warunku testu, a przy błędzie zgłasza podany komunikat.
 *
 * @param bool $value Wynik warunku, który musi być prawdziwy w scenariuszu menu.
 * @param string $message Komunikat zgłaszany po niespełnieniu asercji.
 * @return void
 * @throws \RuntimeException Gdy warunek asercji jest fałszywy.
 */
function menuAssert(bool $value, string $message): void
{
    if (!$value) throw new RuntimeException($message);
}
/**
 * Sprawdza, że błędne drzewo kategorii zostanie odrzucone przez walidator menu.
 *
 * @param array $categories Niepoprawne definicje kategorii, które plan menu powinien odrzucić.
 * @return void
 * @throws \RuntimeException Gdy oczekiwany błąd walidacji nie wystąpi.
 */
function menuReject(array $categories): void
{
    try { ShopInit\mainMenuPlan($categories); } catch (RuntimeException $error) { return; }
    throw new RuntimeException('Invalid menu source was accepted.');
}
try {
    // Rodzeństwo ma celowo kolejność różną od alfabetu, a ta sama nazwa liścia
    // występuje pod dwoma rodzicami. Asercje sprawdzają obie własności planu.
    $fixture = array_map(fn ($name) => ['category_path'=>[$name]], array_reverse(ShopInit\mainMenuRoots()));
    $root = ShopInit\mainMenuRoots()[0];
    $fixture[] = ['category_path'=>[$root, 'Second alphabetically']];
    $fixture[] = ['category_path'=>[$root, 'First alphabetically']];
    $fixture[] = ['category_path'=>[$root, 'Second alphabetically', 'Same leaf']];
    $fixture[] = ['category_path'=>[$root, 'First alphabetically', 'Same leaf']];
    $fixture[] = ['category_path'=>['Produkty polecane']];
    $plan = ShopInit\mainMenuPlan($fixture);
    menuAssert(count($plan['categories']) === 10, 'Non-navigation branch leaked into menu');
    menuAssert(array_map(fn ($key) => $plan['categories'][$key]['name'], $plan['roots']) === ShopInit\mainMenuRoots(), 'Root source order was lost');
    $children = array_values(array_filter($plan['categories'], fn ($entry) => count($entry['path']) === 2));
    menuAssert(array_column($children, 'position') === [0,1], 'Source sibling order was lost');
    menuAssert(count(array_filter($plan['categories'], fn ($entry) => $entry['name'] === 'Same leaf')) === 2, 'Repeated leaf names lost parent identity');
    $sparse = ShopInit\mainMenuPlan([...$fixture,
        ['category_path'=>[$root, 'Empty leaf'], 'product_ids'=>[]],
        ['category_path'=>[$root, 'Empty parent'], 'product_ids'=>[]],
        ['category_path'=>[$root, 'Empty parent', 'Filled child'], 'product_ids'=>['1']]]);
    $names = array_column($sparse['categories'], 'name');
    menuAssert(!in_array('Empty leaf', $names, true), 'Empty source category entered the menu plan');
    menuAssert(in_array('Empty parent', $names, true) && count($sparse['categories']) === 12, 'Parent of a filled category was dropped');
    menuReject([]);
    menuReject(array_slice($fixture,1));
    menuReject([...$fixture,$fixture[0]]);
    menuReject([...$fixture,['category_path'=>[$root,'Missing parent','Leaf']]]);
    menuReject([...$fixture,['category_path'=>[$root,'']]]);
    echo "OK: root order, source sibling order, nested paths, repeated names, excluded merchandising branch and invalid source checks. No database changes.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'TEST FAILED: '.$error->getMessage().PHP_EOL);
    exit(1);
}
