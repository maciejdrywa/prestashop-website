<?php
declare(strict_types=1);

/**
 * Test naprawy ścieżek ikon reassurance (//modules/... czytane jako host „modules”).
 *
 * Wywołanie jako www-data w kontenerze z zainstalowanym sklepem:
 * php /opt/shop/init/tests/theme-content-test.php
 *
 * Zmiany w bazie wykonuje w transakcji, którą na końcu cofa.
 * Kod zakończenia 0 oznacza spełnienie asercji, a 1 nieudany scenariusz.
 */

require_once __DIR__ . '/../lib/prestashop.php';
require_once __DIR__ . '/../lib/theme-content.php';

try {
    ShopInit\boot();
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'psreassurance';
    $db->execute('START TRANSACTION');
    try {
        $id = (int) $db->getValue("SELECT MIN(id_psreassurance) FROM {$table}", false);
        if (!$id) throw new RuntimeException('Reassurance blocks are required.');
        $db->execute("UPDATE {$table} SET icon='//modules/test/icon.svg', custom_icon='https://cdn.test/a.svg'
            WHERE id_psreassurance={$id}");
        ShopInit\repairReassuranceIconPaths();
        ShopInit\repairReassuranceIconPaths();
        $row = $db->getRow("SELECT icon, custom_icon FROM {$table} WHERE id_psreassurance={$id}", false);
        if ($row['icon'] !== '/modules/test/icon.svg' || $row['custom_icon'] !== 'https://cdn.test/a.svg') {
            throw new RuntimeException('Icon paths were not repaired correctly.');
        }
    } finally {
        $db->execute('ROLLBACK');
    }
    echo "OK: reassurance icon paths repaired once, other URLs kept. Database changes rolled back.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'TEST FAILED: '.$error->getMessage().PHP_EOL);
    exit(1);
}
