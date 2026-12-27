--TEST--
FPM: pm = ondemand starts a child for every connection that waits
--SKIPIF--
<?php
include "skipif.inc";
if (!in_array(PHP_OS_FAMILY, ['Linux', 'BSD', 'Darwin'])) {
    die('skip ondemand requires epoll or kqueue');
}
?>
--FILE--
<?php

require_once "tester.inc";

$cfg = <<<EOT
[global]
pid = {{FILE:PID}}
error_log = {{FILE:LOG}}
[unconfined]
listen = {{ADDR}}
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 300s
pm.status_path = /status
EOT;

// Every request waits until the given number of requests runs at the same time
$code = <<<'EOT'
<?php
$file = __DIR__ . "/pm-ondemand-burst.{$_GET['n']}.log";
file_put_contents($file, 'x', FILE_APPEND);
for ($i = 0; $i < 1000 && filesize($file) < $_GET['n']; $i++) {
    usleep(10000);
    clearstatcache();
}
echo filesize($file), " running";
EOT;

$tester = new FPM\Tester($cfg, $code);
$tester->start();
$tester->expectLogStartNotices();

// A single request needs a single child
$tester->request('n=1')->expectBody('1 running');
usleep(200000);
$tester->status(['total processes' => 1], formats: 'plain');

// The connections arrive while the master is stopped, so it gets a single event for all of them
$tester->signal('STOP');
exec('(sleep 1; kill -CONT ' . $tester->getPid() . ') > /dev/null 2>&1 &');
foreach ($tester->multiRequest(array_fill(0, 5, ['query' => 'n=5']), readTimeout: 20000) as $response) {
    $response->expectBody('5 running');
}
usleep(200000);
$tester->status(['total processes' => 5], formats: 'plain');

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
@unlink(__DIR__ . '/pm-ondemand-burst.1.log');
@unlink(__DIR__ . '/pm-ondemand-burst.5.log');
?>
