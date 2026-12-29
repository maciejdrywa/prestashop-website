<?php
declare(strict_types=1);

/**
 * Nazwa sklepu, polskie etykiety dostaw i usunięcie rozpoznanej demonstracji.
 *
 * Wywoływana przez configure-storefront.php jako pierwszy etap przygotowania katalogu.
 *
 * Zapisuje Configuration i Shop, lokalizuje Carrier oraz usuwa produkty o zgodnych sygnaturach instalatora.
 * Wyłącza demonstracyjne moduły strony głównej.
 */

namespace ShopInit;

use RuntimeException;

require_once __DIR__ . '/prestashop.php';

const PROJECT_SHOP_NAME = 'Twoje Drzwi do Sukcesu';

/**
 * Spolszcza nazwy i opisy metod instalatora z zachowaniem ich referencji i opłat.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @param bool $dryRun Przy true wykonywane są kontrole i raportowanie planu przed zapisami danego konfiguratora.
 * @return void
 * @throws \RuntimeException Przy niepoprawnym języku albo błędzie odczytu i zapisu etykiet przewoźników.
 */
function configureDeliveryLanguage(\Context $context, bool $dryRun = false): void
{
    $names = [
        'Click and collect'=>['name'=>'Odbiór osobisty', 'delay'=>'Odbiór w sklepie'],
        'My carrier'=>['name'=>'Dostawa kurierska', 'delay'=>'Dostawa następnego dnia!'],
        'My cheap carrier'=>['name'=>'Dostawa ekonomiczna', 'delay'=>'Kup więcej, aby zapłacić mniej!'],
        'My light carrier'=>['name'=>'Dostawa lekkich przesyłek', 'delay'=>'Im lżej, tym taniej!'],
    ];
    $delays = ['Buy more to pay less!'=>'Kup więcej, aby zapłacić mniej!',
        'The lighter the cheaper!'=>'Im lżej, tym taniej!',
        'Delivery next day!'=>'Dostawa następnego dnia!', 'Pick up in-store'=>'Odbiór w sklepie'];
    $languageId = (int) \Configuration::get('PS_LANG_DEFAULT');
    if ((new \Language($languageId))->iso_code !== 'pl') throw new RuntimeException('Delivery localization requires Polish as the default language.');
    $shopId = (int) $context->shop->id;
    $db = \Db::getInstance();
    $rows = $db->executeS('SELECT c.id_carrier,c.name,l.id_carrier AS language_row_id,l.delay FROM '
        . _DB_PREFIX_ . 'carrier c INNER JOIN ' . _DB_PREFIX_ . 'carrier_shop s ON s.id_carrier=c.id_carrier LEFT JOIN '
        . _DB_PREFIX_ . 'carrier_lang l ON l.id_carrier=c.id_carrier AND l.id_shop=s.id_shop AND l.id_lang='
        . $languageId . ' WHERE c.deleted=0 AND s.id_shop=' . $shopId . ' ORDER BY c.id_carrier');
    if ($rows === false) throw new RuntimeException('Cannot read delivery names.');
    $plans = [];
    foreach ($rows as $row) {
        $definition = $names[$row['name']] ?? null;
        if ($definition === null) {
            foreach ($names as $candidate) {
                if ($candidate['name'] === $row['name']) { $definition = $candidate; break; }
            }
        }
        if ($definition === null) continue;
        $delay = $row['delay'] ?? '';
        $plans[] = ['row'=>$row, 'name'=>$definition['name'], 'delay'=>$delay === '' ? $definition['delay'] : ($delays[$delay] ?? $delay)];
    }
    if ($dryRun) {
        foreach ($plans as $plan) echo 'PLAN DELIVERY: ' . $plan['row']['name'] . ' -> ' . $plan['name'] . '; ' . $plan['delay'] . PHP_EOL;
        return;
    }
    transaction(function () use ($db,$plans,$shopId,$languageId): void {
        foreach ($plans as $plan) {
            $row = $plan['row'];
            $id = (int) $row['id_carrier'];
            // Zmieniamy nazwy, zachowując ID, referencje, opłaty i ograniczenia dostaw.
            if ($row['name'] !== $plan['name'] && !$db->update('carrier',['name'=>pSQL($plan['name'])],'id_carrier=' . $id)) {
                throw new RuntimeException('Cannot translate delivery name: ' . $id);
            }
            if ($row['language_row_id'] === null) {
                if (!$db->insert('carrier_lang',['id_carrier'=>$id,'id_shop'=>$shopId,'id_lang'=>$languageId,'delay'=>pSQL($plan['delay'])])) {
                    throw new RuntimeException('Cannot create Polish delivery description: ' . $id);
                }
            } elseif ($row['delay'] !== $plan['delay'] && !$db->update('carrier_lang',['delay'=>pSQL($plan['delay'])],
                'id_carrier=' . $id . ' AND id_shop=' . $shopId . ' AND id_lang=' . $languageId)) {
                throw new RuntimeException('Cannot translate delivery description: ' . $id);
            }
            echo 'DELIVERY: ' . $plan['name'] . ' — ' . $plan['delay'] . PHP_EOL;
        }
    });
    \Tools::clearSmartyCache();
}

/**
 * Zapisuje nazwę projektu i sprawdza efekt aktualizacji konfiguracji.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @param bool $dryRun Przy true wykonywane są kontrole i raportowanie planu przed zapisami danego konfiguratora.
 * @return void
 * @throws \RuntimeException Przy błędzie zapisu nazwy w Configuration lub Shop albo rozbieżności odczytu kontrolnego.
 */
function configureShopName(\Context $context, bool $dryRun = false): void
{
    if ($dryRun) {
        echo 'PLAN SHOP NAME: ' . PROJECT_SHOP_NAME . PHP_EOL;
        return;
    }
    transaction(function () use ($context): void {
        if (!\Configuration::updateValue('PS_SHOP_NAME', PROJECT_SHOP_NAME, false,
            (int) $context->shop->id_shop_group, (int) $context->shop->id)) {
            throw new RuntimeException('Cannot save shop name configuration.');
        }
        if ($context->shop->name !== PROJECT_SHOP_NAME) {
            $context->shop->name = PROJECT_SHOP_NAME;
            if (!$context->shop->update()) throw new RuntimeException('Cannot save the shop record name.');
        }
    });
    $savedName = \Db::getInstance()->getValue('SELECT name FROM ' . _DB_PREFIX_ . 'shop WHERE id_shop=' . (int) $context->shop->id);
    if ($savedName !== PROJECT_SHOP_NAME || \Configuration::get('PS_SHOP_NAME') !== PROJECT_SHOP_NAME) {
        throw new RuntimeException('Shop name verification failed.');
    }
    \Tools::clearSmartyCache();
    echo 'SHOP NAME: ' . PROJECT_SHOP_NAME . PHP_EOL;
}

/**
 * Zwraca referencje i nazwy produktów demonstracyjnych przypiętej wersji instalatora.
 *
 * @return array<string, string> Oryginalne nazwy produktów według referencji instalatora.
 */
function demoProductSignatures(): array
{
    return [
        'demo_1' => 'Hummingbird printed t-shirt',
        'demo_3' => 'Hummingbird printed sweater',
        'demo_6' => "The best is yet to come' Framed poster",
        'demo_5' => 'The adventure begins Framed poster',
        'demo_7' => 'Today is a good day Framed poster',
        'demo_11' => 'Mug The best is yet to come',
        'demo_12' => 'Mug The adventure begins',
        'demo_13' => 'Mug Today is a good day',
        'demo_15' => 'Mountain fox cushion',
        'demo_16' => 'Brown bear cushion',
        'demo_17' => 'Hummingbird cushion',
        'demo_18' => 'Mountain fox - Vector graphics',
        'demo_19' => 'Brown bear - Vector graphics',
        'demo_20' => 'Hummingbird - Vector graphics',
        'demo_21' => 'Pack Mug + Framed poster',
        'demo_8' => 'Mountain fox notebook',
        'demo_9' => 'Brown bear notebook',
        'demo_10' => 'Hummingbird notebook',
        'demo_14' => 'Customizable mug',
    ];
}

/**
 * Rozpoznaje produkt demonstracyjny przez zgodną parę referencji i nazwy.
 *
 * @param string $reference Trwała referencja produktu w formacie pandomu-ID.
 * @param string $name Nazwa wyszukiwanego obiektu w języku domyślnym sklepu.
 * @return bool Zgodność referencji i nazwy z sygnaturą produktu demonstracyjnego.
 */
function isInstallerDemoProduct(string $reference, string $name): bool
{
    return (demoProductSignatures()[$reference] ?? null) === $name;
}

/**
 * Przygotowuje listę rozpoznanych produktów demonstracyjnych do usunięcia.
 *
 * Do usunięcia kwalifikuje jedynie zgodne pary oryginalnej referencji i nazwy instalatora. Zmieniona nazwa
 * przy referencji demo jest raportowana i zachowana, a duplikat referencji przerywa operację.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @return list<array> Rekordy id_product, reference i name kwalifikujące się do usunięcia.
 * @throws \RuntimeException Przy nieudanym odczycie lub wieloznacznej referencji produktu demonstracyjnego.
 */
function demoProductPlan(\Context $context): array
{
    $references = implode(',', array_map(fn (string $reference): string => "'" . pSQL($reference) . "'", array_keys(demoProductSignatures())));
    $query = new \DbQuery();
    $query->select('p.id_product, p.reference, pl.name');
    $query->from('product', 'p');
    $query->innerJoin('product_shop', 'ps', 'ps.id_product=p.id_product AND ps.id_shop=' . (int) $context->shop->id);
    $query->innerJoin('product_lang', 'pl', 'pl.id_product=p.id_product AND pl.id_shop=ps.id_shop AND pl.id_lang=' . (int) \Configuration::get('PS_LANG_DEFAULT'));
    $query->where('p.reference IN (' . $references . ')');
    $query->orderBy('p.id_product');
    $rows = \Db::getInstance()->executeS($query);
    if ($rows === false) {
        throw new RuntimeException('Cannot identify installer demo products.');
    }
    $plan = [];
    $seen = [];
    foreach ($rows as $row) {
        // Sama referencja demo nie uprawnia do usunięcia rekordu po ręcznej edycji.
        // Sygnatura nazwy ogranicza automatyczne czyszczenie do rozpoznanego instalatora.
        if (!isInstallerDemoProduct($row['reference'], $row['name'])) {
            echo 'WARNING: preserving modified demo reference: ' . $row['reference'] . ' (product ' . $row['id_product'] . ').' . PHP_EOL;
            continue;
        }
        if (isset($seen[$row['reference']])) {
            throw new RuntimeException('Ambiguous demo reference: ' . $row['reference']);
        }
        $seen[$row['reference']] = true;
        $plan[] = $row;
    }
    return $plan;
}

/**
 * Zwraca sygnatury kategorii demonstracyjnych instalatora: slug, dopuszczalne nazwy i początek opisu.
 *
 * @return array<string, array{names: list<string>, description: string}> Sygnatury według link_rewrite.
 */
function demoCategorySignatures(): array
{
    return [
        'clothes' => ['names' => ['Clothes'], 'description' => 'Discover our favorites fashionable discoveries,'],
        'men' => ['names' => ['Men'], 'description' => "T-shirts, sweaters, hoodies and men's accessories."],
        'women' => ['names' => ['Women'], 'description' => "T-shirts, sweaters, hoodies and women's accessories."],
        // Polska paczka językowa tłumaczy nazwę Accessories, zachowując slug i opis.
        'accessories' => ['names' => ['Accessories', 'Produkty powiązane'], 'description' => 'Items and accessories for your desk, kitchen or living room.'],
        'stationery' => ['names' => ['Stationery'], 'description' => 'Notebooks, agendas, office accessories and more.'],
        'home-accessories' => ['names' => ['Home Accessories'], 'description' => 'Details matter! Liven up your interior'],
        'art' => ['names' => ['Art'], 'description' => 'Framed poster and vector images,'],
    ];
}

/**
 * Wybiera puste kategorie demonstracyjne, które można usunąć bez naruszenia innych danych.
 *
 * Wymaga zgodnego slugu, nazwy i opisu instalatora, braku produktów i tego, by każda podkategoria również
 * kwalifikowała się do usunięcia. Samo ID nie ma znaczenia.
 *
 * @param list<array> $rows Kategorie z polami id_category, id_parent, level_depth, name, link_rewrite, description, products.
 * @return list<array> Kategorie do usunięcia, od najgłębszych.
 */
function removableDemoCategories(array $rows): array
{
    usort($rows, fn (array $a, array $b): int => (int) $b['level_depth'] <=> (int) $a['level_depth']
        ?: (int) $a['id_category'] <=> (int) $b['id_category']);
    $children = [];
    foreach ($rows as $row) $children[(int) $row['id_parent']][] = (int) $row['id_category'];
    $plan = [];
    foreach ($rows as $row) {
        $id = (int) $row['id_category'];
        $signature = demoCategorySignatures()[$row['link_rewrite']] ?? null;
        if ($signature === null || !in_array($row['name'], $signature['names'], true)
            || !str_starts_with(trim(strip_tags((string) $row['description'])), $signature['description'])
            || (int) $row['products'] !== 0
            || array_diff($children[$id] ?? [], array_keys($plan)) !== []) continue;
        $plan[$id] = $row;
    }
    return array_values($plan);
}

/**
 * Odczytuje drzewo sklepu i zwraca puste kategorie demonstracyjne instalatora.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @return list<array> Wynik removableDemoCategories dla bieżącego sklepu.
 * @throws \RuntimeException Przy nieudanym odczycie kategorii.
 */
function demoCategoryPlan(\Context $context): array
{
    $shopId = (int) $context->shop->id;
    $rows = \Db::getInstance()->executeS('SELECT c.id_category,c.id_parent,c.level_depth,l.name,l.link_rewrite,l.description,'
        . '(SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'category_product cp WHERE cp.id_category=c.id_category)'
        . '+(SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'product_shop p WHERE p.id_category_default=c.id_category) AS products FROM '
        . _DB_PREFIX_ . 'category c LEFT JOIN ' . _DB_PREFIX_ . 'category_lang l ON l.id_category=c.id_category AND l.id_shop='
        . $shopId . ' AND l.id_lang=' . (int) \Configuration::get('PS_LANG_DEFAULT'), true, false);
    if ($rows === false) throw new RuntimeException('Cannot identify installer demo categories.');
    $protected = [(int) $context->shop->id_category, (int) \Configuration::get('PS_HOME_CATEGORY'), (int) \Configuration::get('PS_ROOT_CATEGORY')];
    return array_values(array_filter(removableDemoCategories($rows),
        fn (array $row): bool => !in_array((int) $row['id_category'], $protected, true)));
}

/**
 * Usuwa puste kategorie demonstracyjne przez PrestaShop. Wywołanie po usunięciu produktów demo.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @param bool $dryRun Przy true wypisywany jest tylko plan.
 * @return void
 * @throws \RuntimeException Przy nieudanym usunięciu kategorii.
 */
function cleanDemoCategories(\Context $context, bool $dryRun = false): void
{
    $plan = demoCategoryPlan($context);
    echo 'Empty demo categories found: ' . count($plan) . PHP_EOL;
    foreach ($plan as $row) {
        $label = $row['name'] . ' (category ' . $row['id_category'] . ')';
        if ($dryRun) {
            echo 'PLAN DELETE CATEGORY: ' . $label . PHP_EOL;
            continue;
        }
        $category = new \Category((int) $row['id_category']);
        if (!\Validate::isLoadedObject($category) || !$category->delete()) {
            throw new RuntimeException('Cannot delete demo category ' . $label);
        }
        echo 'DELETED CATEGORY: ' . $label . PHP_EOL;
    }
    if (!$dryRun && $plan !== []) \Tools::clearSmartyCache();
}

/** Referencje przykładowych zamówień instalatora. */
const DEMO_ORDER_REFERENCES = ['XKBKNABJK', 'OHSATSERP', 'UOYEVOLI', 'FFATNOMMJ', 'KHWLILZLL'];
/** Klucz zapisany przez instalator w każdym przykładowym zamówieniu; zamówienia ze sklepu mają losowy klucz klienta. */
const DEMO_ORDER_SECURE_KEY = 'b44a6d9efd7a0076a0fbce6b15eaf3b1';
const DEMO_CUSTOMER_EMAIL = 'pub@prestashop.com';

/**
 * Wybiera przykładowe zamówienia instalatora. Wymaga zgodnej referencji, klucza i e-maila klienta demo.
 *
 * @param list<array> $rows Zamówienia z polami id_order, reference, secure_key i email.
 * @return list<int> ID zamówień do usunięcia.
 */
function removableDemoOrders(array $rows): array
{
    return array_map(fn (array $row): int => (int) $row['id_order'], array_values(array_filter($rows,
        fn (array $row): bool => in_array($row['reference'], DEMO_ORDER_REFERENCES, true)
            && $row['secure_key'] === DEMO_ORDER_SECURE_KEY && $row['email'] === DEMO_CUSTOMER_EMAIL)));
}

/**
 * Usuwa przykładowe zamówienia i klienta instalatora. Klient z innymi zamówieniami pozostaje.
 *
 * PrestaShop nie ma pełnego usuwania zamówień, dlatego powiązane tabele czyścimy bezpośrednio, w transakcji.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @param bool $dryRun Przy true wypisywany jest tylko plan.
 * @return void
 * @throws \RuntimeException Przy nieudanym odczycie lub usunięciu; transakcja cofa wtedy zmiany.
 */
function cleanDemoOrders(\Context $context, bool $dryRun = false): void
{
    $db = \Db::getInstance();
    $p = _DB_PREFIX_;
    $rows = $db->executeS("SELECT o.id_order,o.reference,o.secure_key,c.email FROM {$p}orders o"
        . " INNER JOIN {$p}customer c ON c.id_customer=o.id_customer WHERE o.id_shop=" . (int) $context->shop->id, true, false);
    $customers = $db->executeS("SELECT id_customer FROM {$p}customer WHERE email='" . pSQL(DEMO_CUSTOMER_EMAIL)
        . "' AND firstname='John' AND lastname='DOE' AND is_guest=0", true, false);
    if ($rows === false || $customers === false) throw new RuntimeException('Cannot identify installer demo orders.');
    $orders = removableDemoOrders($rows);
    echo 'Demo orders found: ' . count($orders) . ', demo customers: ' . count($customers) . PHP_EOL;
    if ($dryRun || ($orders === [] && $customers === [])) return;
    transaction(function () use ($db, $p, $orders, $customers): void {
        $run = function (string $sql) use ($db): void {
            if (!$db->execute($sql)) throw new RuntimeException('Cannot delete installer demo orders.');
        };
        if ($orders !== []) {
            $ids = implode(',', $orders);
            $children = [
                'order_detail_tax' => ['id_order_detail', 'order_detail'],
                'order_invoice_tax' => ['id_order_invoice', 'order_invoice'],
                'order_slip_detail' => ['id_order_slip', 'order_slip'],
                'order_return_detail' => ['id_order_return', 'order_return'],
                'customer_message' => ['id_customer_thread', 'customer_thread'],
            ];
            foreach ($children as $table => [$key, $parent]) {
                $run("DELETE FROM {$p}{$table} WHERE {$key} IN (SELECT {$key} FROM {$p}{$parent} WHERE id_order IN ({$ids}))");
            }
            $run("DELETE FROM {$p}order_payment WHERE order_reference IN (SELECT reference FROM {$p}orders WHERE id_order IN ({$ids}))");
            $run("DELETE FROM {$p}cart_product WHERE id_cart IN (SELECT id_cart FROM {$p}orders WHERE id_order IN ({$ids}))");
            $run("DELETE FROM {$p}cart WHERE id_cart IN (SELECT id_cart FROM {$p}orders WHERE id_order IN ({$ids}))");
            foreach (['order_invoice_payment', 'order_invoice', 'order_detail', 'order_history', 'order_carrier', 'order_slip',
                'order_return', 'order_cart_rule', 'message', 'customer_thread', 'orders'] as $table) {
                $run("DELETE FROM {$p}{$table} WHERE id_order IN ({$ids})");
            }
        }
        foreach ($customers as $row) {
            $id = (int) $row['id_customer'];
            if ((int) $db->getValue("SELECT COUNT(*) FROM {$p}orders WHERE id_customer={$id}", false) > 0) {
                echo 'PRESERVED: demo customer has other orders (customer ' . $id . ').' . PHP_EOL;
                continue;
            }
            $run("DELETE FROM {$p}connections WHERE id_guest IN (SELECT id_guest FROM {$p}guest WHERE id_customer={$id})");
            $run("DELETE FROM {$p}guest WHERE id_customer={$id}");
            $customer = new \Customer($id);
            if (!\Validate::isLoadedObject($customer) || !$customer->delete()) {
                throw new RuntimeException('Cannot delete installer demo customer.');
            }
            echo 'DELETED CUSTOMER: installer demo (customer ' . $id . ').' . PHP_EOL;
        }
    });
    echo 'DELETED ORDERS: ' . count($orders) . PHP_EOL;
}

/**
 * Usuwa puste stany magazynowe pozostałe po produktach instalatora, które już nie istnieją.
 *
 * @param bool $dryRun Przy true wypisywana jest tylko liczba rekordów.
 * @return void
 * @throws \RuntimeException Przy nieudanym usunięciu rekordów.
 */
function cleanDemoStock(bool $dryRun = false): void
{
    // Instalator nadaje swoim produktom kolejne ID od 1; istniejący produkt o takim ID zachowuje stan.
    $where = ' FROM ' . _DB_PREFIX_ . 'stock_available WHERE id_product BETWEEN 1 AND ' . count(demoProductSignatures())
        . ' AND quantity=0 AND id_product NOT IN (SELECT id_product FROM ' . _DB_PREFIX_ . 'product)';
    $count = (int) \Db::getInstance()->getValue('SELECT COUNT(*)' . $where, false);
    echo 'Orphaned demo stock records found: ' . $count . PHP_EOL;
    if ($dryRun || $count === 0) return;
    if (!\Db::getInstance()->execute('DELETE' . $where)) throw new RuntimeException('Cannot delete orphaned demo stock records.');
}

/**
 * Zwraca opisy przykładowych marek i dostawców instalatora według nazwy oraz aliasy ich adresów.
 *
 * @return array<string, array{descriptions: array<string, string>, aliases: list<string>}> Sygnatury według klasy PrestaShop.
 */
function demoPartnerSignatures(): array
{
    return [
        'Manufacturer' => ['descriptions' => [
            'Studio Design' => 'Studio Design offers a range of items from ready-to-wear collections to contemporary objects. The brand has been presenting new ideas and trends since its creation in 2012.',
            'Graphic Corner' => 'Since 2010, Graphic Corner offers a large choice of quality posters, available on paper and many other formats.',
        ], 'aliases' => ['manufacturer']],
        'Supplier' => ['descriptions' => ['Fashion supplier' => '', 'Accessories supplier' => ''], 'aliases' => ['supplier', 'accessories_supplier']],
    ];
}

/**
 * Wybiera marki lub dostawców instalatora, których nie używa żaden produkt i których nikt nie zmienił.
 *
 * @param string $class Manufacturer albo Supplier.
 * @param list<array> $rows Rekordy z polami id, name, products, description, texts (liczba innych wypełnionych opisów) i aliases (lista po przecinku).
 * @return list<array> Rekordy do usunięcia.
 */
function removableDemoPartners(string $class, array $rows): array
{
    $signature = demoPartnerSignatures()[$class];
    return array_values(array_filter($rows, fn (array $row): bool => isset($signature['descriptions'][$row['name']])
        && trim(strip_tags((string) $row['description'])) === $signature['descriptions'][$row['name']]
        && (int) $row['products'] === 0 && (int) $row['texts'] === 0
        && array_diff(array_filter(explode(',', (string) $row['aliases'])), $signature['aliases']) === []));
}

/**
 * Usuwa przykładowe marki i dostawców instalatora razem z ich adresami. Wywołanie po usunięciu produktów demo.
 *
 * @param bool $dryRun Przy true wypisywany jest tylko plan.
 * @return void
 * @throws \RuntimeException Przy nieudanym odczycie lub usunięciu rekordu.
 */
function cleanDemoPartners(bool $dryRun = false): void
{
    $db = \Db::getInstance();
    $p = _DB_PREFIX_;
    foreach (array_keys(demoPartnerSignatures()) as $class) {
        $table = strtolower($class);
        $key = 'id_' . $table;
        $short = $class === 'Manufacturer' ? " OR l.short_description<>''" : '';
        $links = $class === 'Supplier' ? "+(SELECT COUNT(*) FROM {$p}product_supplier s WHERE s.{$key}=m.{$key})" : '';
        $rows = $db->executeS("SELECT m.{$key} AS id,m.name,(SELECT COUNT(*) FROM {$p}product x WHERE x.{$key}=m.{$key}){$links} AS products,"
            . "(SELECT GROUP_CONCAT(DISTINCT l.description) FROM {$p}{$table}_lang l WHERE l.{$key}=m.{$key}) AS description,"
            . "(SELECT COUNT(*) FROM {$p}{$table}_lang l WHERE l.{$key}=m.{$key} AND (l.meta_title<>'' OR l.meta_description<>''{$short})) AS texts,"
            . "(SELECT GROUP_CONCAT(a.alias) FROM {$p}address a WHERE a.{$key}=m.{$key} AND a.deleted=0) AS aliases"
            . " FROM {$p}{$table} m ORDER BY m.{$key}", true, false);
        if ($rows === false) throw new RuntimeException('Cannot identify installer demo ' . $table . 's.');
        $plan = removableDemoPartners($class, $rows);
        echo 'Unused demo ' . $table . 's found: ' . count($plan) . PHP_EOL;
        foreach ($plan as $row) {
            $id = (int) $row['id'];
            $label = $row['name'] . ' (' . $table . ' ' . $id . ')';
            if ($dryRun) {
                echo 'PLAN DELETE: ' . $label . PHP_EOL;
                continue;
            }
            // Supplier::delete nie usuwa adresu, dlatego adresy obu rodzajów usuwamy najpierw.
            $addresses = $db->executeS("SELECT id_address FROM {$p}address WHERE {$key}={$id} AND deleted=0", true, false);
            if ($addresses === false) throw new RuntimeException('Cannot read addresses of demo ' . $label);
            foreach ($addresses as $address) {
                if (!(new \Address((int) $address['id_address']))->delete()) throw new RuntimeException('Cannot delete address of demo ' . $label);
            }
            $partner = new $class($id);
            if (!\Validate::isLoadedObject($partner) || !$partner->delete()) throw new RuntimeException('Cannot delete demo ' . $label);
            echo 'DELETED: ' . $label . PHP_EOL;
        }
    }
}

/**
 * Zwraca nazwy i wartości przykładowych grup atrybutów i cech instalatora.
 *
 * Paczka językowa tłumaczy tylko część nazw, dlatego każda nazwa ma listę dopuszczalnych brzmień.
 *
 * @return array<string, list<array{names: list<string>, values: list<list<string>>}>> Sygnatury według klasy PrestaShop.
 */
function demoOptionSignatures(): array
{
    return [
        'AttributeGroup' => [
            ['names' => ['Size', 'Rozmiar'], 'values' => [['S'], ['M'], ['L'], ['XL']]],
            ['names' => ['Color', 'Kolor'], 'values' => [['Grey', 'Szary'], ['Taupe', 'Szarobrązowy'], ['Beige', 'Beżowy'],
                ['White', 'Biały'], ['Off White', 'Złamana biel'], ['Red', 'Czerwony'], ['Black', 'czarny'], ['Camel', 'Wielbłąd'],
                ['Orange', 'Pomarańczowy'], ['Blue', 'Niebieski'], ['Green', 'Zielony'], ['Yellow', 'Żółty'], ['Brown', 'Brązowy'], ['Pink', 'Różowy']]],
            ['names' => ['Dimension'], 'values' => [['40x60cm'], ['60x90cm'], ['80x120cm']]],
            ['names' => ['Paper Type'], 'values' => [['Ruled'], ['Plain'], ['Squarred'], ['Doted']]],
        ],
        'Feature' => [
            ['names' => ['Composition'], 'values' => [['Polyester', 'Poliester'], ['Wool', 'Wełna'], ['Ceramic'], ['Cotton', 'Bawełna'],
                ['Recycled cardboard'], ['Matt paper']]],
            ['names' => ['Property'], 'values' => [['Long sleeves'], ['Short sleeves'], ['Removable cover'], ['120 pages']]],
        ],
    ];
}

/**
 * Wybiera nieużywane grupy atrybutów lub cechy, których nazwa i komplet wartości są takie jak po instalacji.
 *
 * Dodana, usunięta lub zmieniona wartość oznacza ręczną edycję i chroni cały zestaw.
 *
 * @param string $class AttributeGroup albo Feature.
 * @param list<array> $rows Rekordy z polami id, name, uses (liczba użyć w produktach) i values (lista nazw wartości).
 * @return list<array> Rekordy do usunięcia.
 */
function removableDemoOptions(string $class, array $rows): array
{
    return array_values(array_filter($rows, function (array $row) use ($class): bool {
        foreach (demoOptionSignatures()[$class] as $signature) {
            if ((int) $row['uses'] !== 0 || !in_array($row['name'], $signature['names'], true)
                || count($row['values']) !== count($signature['values'])) continue;
            $missing = array_filter($signature['values'], fn (array $names): bool => array_intersect($names, $row['values']) === []);
            if ($missing === []) return true;
        }
        return false;
    }));
}

/** Adresy pięciu przykładowych sklepów instalatora: nazwa, ulica i kod pocztowy. */
const DEMO_STORES = [
    ['Dade County', '3030 SW 8th St Miami', '33135'],
    ['E Fort Lauderdale', '1000 Northeast 4th Ave Fort Lauderdale', '33304'],
    ['Pembroke Pines', '11001 Pines Blvd Pembroke Pines', '33026'],
    ['Coconut Grove', '2999 SW 32nd Avenue', '33133'],
    ['N Miami/Biscayne', '12055 Biscayne Blvd', '33181'],
];
/** Godziny otwarcia zapisane przez instalator, zależnie od języka danych. */
const DEMO_STORE_HOURS = [['09:00 - 19:00', '10:00 - 16:00'], ['09:00AM - 07:00PM', '10:00AM - 04:00PM']];
/** Aliasy wyszukiwania instalatora: wpisywane słowo i jego zamiennik. */
const DEMO_ALIASES = [['bloose', 'blouse'], ['blues', 'blouse']];

/**
 * Wybiera sklepy stacjonarne instalatora, których adresu, godzin i danych kontaktowych nikt nie zmienił.
 *
 * @param list<array> $rows Sklepy z polami id, name, address1, postcode, city, hours (JSON) i extra (połączone pola puste po instalacji).
 * @return list<array> Rekordy do usunięcia.
 */
function removableDemoStores(array $rows): array
{
    $hours = array_map(fn (array $day): array => [...array_fill(0, 5, [$day[0]]), ...array_fill(0, 2, [$day[1]])], DEMO_STORE_HOURS);
    return array_values(array_filter($rows, fn (array $row): bool => $row['city'] === 'Miami' && trim((string) $row['extra']) === ''
        && in_array(json_decode((string) $row['hours'], true), $hours, true)
        && in_array([$row['name'], $row['address1'], $row['postcode']], DEMO_STORES, true)));
}

/**
 * Usuwa przykładowe sklepy, aliasy oraz nieużywane atrybuty i cechy instalatora. Wywołanie po usunięciu produktów demo.
 *
 * @param bool $dryRun Przy true wypisywany jest tylko plan.
 * @return void
 * @throws \RuntimeException Przy nieudanym odczycie lub usunięciu rekordu.
 */
function cleanDemoDictionaries(bool $dryRun = false): void
{
    $db = \Db::getInstance();
    $p = _DB_PREFIX_;
    $lang = (int) \Configuration::get('PS_LANG_DEFAULT');
    $read = function (string $sql) use ($db): array {
        $rows = $db->executeS($sql, true, false);
        if ($rows === false) throw new RuntimeException('Cannot identify installer demo dictionaries.');
        return $rows;
    };
    $groups = $read("SELECT g.id_attribute_group AS id,l.name,(SELECT COUNT(*) FROM {$p}product_attribute_combination c"
        . " INNER JOIN {$p}attribute a ON a.id_attribute=c.id_attribute WHERE a.id_attribute_group=g.id_attribute_group) AS uses"
        . " FROM {$p}attribute_group g INNER JOIN {$p}attribute_group_lang l ON l.id_attribute_group=g.id_attribute_group AND l.id_lang={$lang}");
    foreach ($groups as &$row) {
        $row['values'] = array_column($read("SELECT l.name FROM {$p}attribute a LEFT JOIN {$p}attribute_lang l"
            . " ON l.id_attribute=a.id_attribute AND l.id_lang={$lang} WHERE a.id_attribute_group=" . (int) $row['id']), 'name');
    }
    unset($row);
    $features = $read("SELECT f.id_feature AS id,l.name,(SELECT COUNT(*) FROM {$p}feature_product x WHERE x.id_feature=f.id_feature) AS uses"
        . " FROM {$p}feature f INNER JOIN {$p}feature_lang l ON l.id_feature=f.id_feature AND l.id_lang={$lang}");
    foreach ($features as &$row) {
        $row['values'] = array_column($read("SELECT l.value FROM {$p}feature_value v LEFT JOIN {$p}feature_value_lang l"
            . " ON l.id_feature_value=v.id_feature_value AND l.id_lang={$lang} WHERE v.id_feature=" . (int) $row['id']), 'value');
    }
    unset($row);
    $stores = $read("SELECT s.id_store AS id,l.name,l.address1,s.postcode,s.city,l.hours,CONCAT_WS('',l.address2,l.note,s.phone,s.fax,s.email) AS extra"
        . " FROM {$p}store s INNER JOIN {$p}store_lang l ON l.id_store=s.id_store AND l.id_lang={$lang}");
    $aliases = array_filter($read("SELECT id_alias AS id,alias AS name,search FROM {$p}alias"),
        fn (array $row): bool => in_array([$row['name'], $row['search']], DEMO_ALIASES, true));
    $plans = [
        'AttributeGroup' => removableDemoOptions('AttributeGroup', $groups),
        'Feature' => removableDemoOptions('Feature', $features),
        'Store' => removableDemoStores($stores),
        'Alias' => array_values($aliases),
    ];
    foreach ($plans as $class => $plan) {
        echo 'Installer demo ' . $class . ' records found: ' . count($plan) . PHP_EOL;
        foreach ($plan as $row) {
            $label = $row['name'] . ' (' . $class . ' ' . $row['id'] . ')';
            if ($dryRun) {
                echo 'PLAN DELETE: ' . $label . PHP_EOL;
                continue;
            }
            $object = new $class((int) $row['id']);
            if (!\Validate::isLoadedObject($object) || !$object->delete()) throw new RuntimeException('Cannot delete demo ' . $label);
            // Store::delete zostawia zdjęcie sklepu w img/st.
            if ($class === 'Store' && !$object->deleteImage(true)) throw new RuntimeException('Cannot delete image of demo ' . $label);
            echo 'DELETED: ' . $label . PHP_EOL;
        }
    }
}

/**
 * Usuwa pozostałe dane instalatora: puste kategorie, zamówienia, klienta, marki, dostawców, słowniki i osierocone stany.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @param bool $dryRun Przy true wypisywany jest tylko plan.
 * @return void
 */
function cleanDemoRecords(\Context $context, bool $dryRun = false): void
{
    cleanDemoCategories($context, $dryRun);
    cleanDemoOrders($context, $dryRun);
    cleanDemoPartners($dryRun);
    cleanDemoDictionaries($dryRun);
    cleanDemoStock($dryRun);
}

/**
 * Usuwa rozpoznane produkty demonstracyjne i wyłącza przykładowe moduły strony głównej.
 *
 * Usuwa rozpoznane produkty przez Product::delete i wyłącza trzy moduły demonstracyjne. Usuwanie produktu
 * może obejmować wiele zapisów i pliki obrazów, dlatego błąd wymaga oceny częściowo wykonanego wyniku.
 *
 * @param \Context $context Kontekst PrestaShop wyznaczający sklep i zakres operacji.
 * @param bool $dryRun Przy true wykonywane są kontrole i raportowanie planu przed zapisami danego konfiguratora.
 * @return void
 * @throws \RuntimeException Przy nieudanym usunięciu produktu, wyłączeniu modułu lub rozbieżności kontroli końcowej.
 */
function cleanDemoStorefront(\Context $context, bool $dryRun = false): void
{
    echo "[1/3] Identifying installer demo products...\n";
    $plan = demoProductPlan($context);
    echo 'Demo products found: ' . count($plan) . PHP_EOL;
    echo "[2/3] Removing demo products through PrestaShop...\n";
    foreach ($plan as $row) {
        if ($dryRun) {
            echo 'PLAN DELETE: ' . $row['reference'] . ', ' . $row['name'] . PHP_EOL;
            continue;
        }
        $product = new \Product((int) $row['id_product'], false, null, (int) $context->shop->id);
        $product->id_shop_list = [(int) $context->shop->id];
        if (!\Validate::isLoadedObject($product) || !$product->delete()) {
            throw new RuntimeException('Cannot delete demo product ' . $row['reference'] . '. Removal may be partial; inspect the product before retrying.');
        }
        echo 'DELETED: ' . $row['reference'] . ', product ID ' . $row['id_product'] . PHP_EOL;
    }
    // W trybie próbnym produkty demo nadal istnieją, więc ich kategorie nie są jeszcze puste.
    cleanDemoRecords($context, $dryRun);
    echo "[3/3] Disabling demonstration slides, promotional banner and text block...\n";
    foreach (['ps_imageslider', 'ps_banner', 'ps_customtext'] as $name) {
        if ($dryRun) {
            echo 'PLAN DISABLE: ' . $name . PHP_EOL;
            continue;
        }
        $module = \Module::getInstanceByName($name);
        if ($module === false || !$module->id) {
            echo 'ABSENT: ' . $name . PHP_EOL;
            continue;
        }
        if (!$module->disable()) {
            throw new RuntimeException('Cannot disable demonstration module: ' . $name);
        }
        \Cache::clean('Module::isEnabled' . $name);
        if (\Module::isEnabled($name)) {
            throw new RuntimeException('Demonstration module remains enabled: ' . $name);
        }
        echo 'DISABLED: ' . $name . PHP_EOL;
    }
    if (!$dryRun) {
        if (demoProductPlan($context) !== []) {
            throw new RuntimeException('Installer demo products remain in the current shop.');
        }
        \Tools::clearSmartyCache();
    }
    echo $dryRun ? "OK: dry run; no changes.\n" : "OK: installer demo products removed; demonstration slides, promotional banner and text block disabled.\n";
}
