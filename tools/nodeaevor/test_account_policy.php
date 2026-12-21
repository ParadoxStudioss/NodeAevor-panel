<?php
require __DIR__.'/../../app/Services/NodeAevor/AccountPolicy.php';
use Pterodactyl\Services\NodeAevor\AccountPolicy as P;
$checks = [
    P::bounded('10', 3, 1, 20) === 10,
    P::bounded(20, 3, 1, 20) === 20,
    P::bounded('0', 3, 1, 20) === 3,
    P::bounded('21', 3, 1, 20) === 3,
    P::bounded('5.5', 3, 1, 20) === 3,
    P::bounded(true, 3, 1, 20) === 3,
    P::bounded([], 3, 1, 20) === 3,
    P::bounded(null, 3, 1, 20) === 3,
    P::bounded('10x', 3, 1, 20) === 3,
    P::validPassword('abcdefgh', 8),
    !P::validPassword('abcdefg', 8),
    P::validPassword(str_repeat('a',72), 8),
    !P::validPassword(str_repeat('a',73), 8),
    P::validPassword(str_repeat('é',36), 8),
    !P::validPassword(str_repeat('é',37), 8),
    !P::validPassword(str_repeat('a',8)."\0", 8),
    !P::validPassword(str_repeat('a',8)."\xff", 8),
    P::validPassword('longer password here', 16),
    !P::validPassword('abcdefgh', 16),
];
foreach ($checks as $index => $ok) { if (!$ok) { throw new RuntimeException('Account policy check '.($index+1).' failed'); } }
echo count($checks)." account policy checks passed\n";
