<?php
// Dependency-free check: php tests/smoke.php
spl_autoload_register(function ($c) {
    $p = 'Hashim\\Zatca\\';
    if (str_starts_with($c, $p)) require __DIR__ . '/../src/' . str_replace('\\', '/', substr($c, strlen($p))) . '.php';
});
use Hashim\Zatca\Phase1Qr;
$fail = 0;
function check(string $n, bool $ok) { global $fail; echo ($ok ? "PASS " : "FAIL ") . $n . "\n"; if (!$ok) $fail++; }

$q = Phase1Qr::make('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', 1000, 150);
check('known sample vector', $q->toBase64() === 'AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==');
$d = Phase1Qr::decode($q->toBase64());
check('round trip', $d->sellerName === 'Bobs Records' && $d->total === '1000.00' && $d->vat === '150.00');
$ar = Phase1Qr::make('شركة الاختبار', '300000000000003', new DateTimeImmutable('2024-01-15 13:30:00', new DateTimeZone('Asia/Riyadh')), '115', 15);
check('arabic round trip', Phase1Qr::decode($ar->toBase64())->sellerName === 'شركة الاختبار');
check('riyadh -> utc', $ar->timestamp === '2024-01-15T10:30:00Z');
try { Phase1Qr::make('X', '12345', 'now', 1, 1); check('bad vat rejected', false); } catch (InvalidArgumentException) { check('bad vat rejected', true); }
try { Phase1Qr::decode('!!!'); check('bad base64 rejected', false); } catch (InvalidArgumentException) { check('bad base64 rejected', true); }
exit($fail ? 1 : 0);
