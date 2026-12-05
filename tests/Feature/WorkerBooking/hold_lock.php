<?php

/*
| Helper process for BookingConcurrencyTest (F21). Not a test itself.
|
| Plays "another request" in a SEPARATE PHP process, so it can commit while the test's own request is still
| waiting for a lock (a single PHP process cannot do both at once). It reads a JSON job from STDIN:
|   {"dsn": "...", "username": "...", "password": "...", "hold_ms": 1500, "statements": [["SQL", [bindings]], ...]}
| runs BEGIN and the statements, prints "LOCKED", waits hold_ms, COMMITs, and prints "COMMITTED".
| The connection details come from the test's own (krishibondhu_test) configuration.
*/

$job = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

$pdo = new PDO($job['dsn'], $job['username'], $job['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction();
foreach ($job['statements'] as [$sql, $bindings]) {
    $pdo->prepare($sql)->execute($bindings);
}

echo "LOCKED\n";
flush();

usleep($job['hold_ms'] * 1000);
$pdo->commit();
echo "COMMITTED\n";
