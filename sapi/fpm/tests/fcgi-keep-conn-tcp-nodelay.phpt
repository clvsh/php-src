--TEST--
FPM: responses on a kept TCP connection are not held back by Nagle's algorithm
--SKIPIF--
<?php include "skipif.inc"; ?>
--FILE--
<?php

require_once "tester.inc";

$cfg = <<<EOT
[global]
error_log = {{FILE:LOG}}
[unconfined]
listen = {{ADDR}}
pm = static
pm.max_children = 1
EOT;

$code = <<<'EOT'
<?php
echo str_repeat('x', (int) $_GET['n']);
EOT;

$tester = new FPM\Tester($cfg, $code);
$tester->start();
$tester->expectLogStartNotices();

function medianRequestTime(FPM\Tester $tester, int $size): float
{
    $times = [];
    for ($i = 0; $i < 21; $i++) {
        $start = hrtime(true);
        $response = $tester->request("n=$size", connKeepAlive: true);
        $times[] = (hrtime(true) - $start) / 1e6;
        $response->expectBody(str_repeat('x', $size));
    }
    sort($times);
    return $times[10];
}

/* The small response fits into the FastCGI output buffer and leaves in one write. The large one
 * takes several writes. If Nagle's algorithm makes a later write wait for a delayed ACK, nearly
 * every large response takes at least 40 ms longer, no matter how fast the machine is. */
$small = medianRequestTime($tester, 100);
$large = medianRequestTime($tester, 20000);
if ($large - $small >= 30) {
    printf("Median request time: %.1f ms for 100 bytes, %.1f ms for 20000 bytes\n", $small, $large);
}

$tester->terminate();
$tester->expectLogTerminatingNotices();
$tester->close();

?>
Done
--EXPECT--
Done
--CLEAN--
<?php
require_once "tester.inc";
FPM\Tester::clean();
?>
