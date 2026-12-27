--TEST--
Memory held by the stacks of finished fibers
--EXTENSIONS--
zend_test
--INI--
fiber.stack_size=2M
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== "Linux" || !is_readable("/proc/self/smaps_rollup")) die("skip Linux only");
if (!function_exists("zend_test_zend_call_stack_get")) die("skip no stack limit");
if (getenv("SKIP_ASAN")) die("skip measures memory");
?>
--FILE--
<?php

function memory(string $file, string $key): int // in MB
{
    preg_match("/^$key:\s+(\d+) kB$/m", file_get_contents("/proc/self/$file"), $match);
    return intdiv((int) $match[1], 1024);
}

function start(callable $function): array
{
    $fibers = [];
    for ($i = 0; $i < 32; $i++) {
        $fibers[] = $fiber = new Fiber($function);
        $fiber->start();
    }
    return $fibers;
}

function finish(array $fibers): void
{
    foreach ($fibers as $fiber) {
        $fiber->resume();
    }
}

function recurse(): void
{
    array_map("recurse", [0]);
}

echo "Stacks of another size are unmapped:\n";
$before = memory("status", "VmSize");
ini_set("fiber.stack_size", "8M");
finish(start(function (): void {
    Fiber::suspend();
}));
ini_set("fiber.stack_size", "2M");
(new Fiber(function (): void {}))->start();
$kept = memory("status", "VmSize") - $before;
var_dump($kept < 100 ?: $kept);

echo "Stacks that were used up to the limit are not kept in memory:\n";
$fibers = start(function (): void {
    try {
        recurse();
    } catch (Error $e) {
        Fiber::suspend();
    }
});
$before = memory("smaps_rollup", "Rss");
finish($fibers);
$released = $before - memory("smaps_rollup", "Rss");
var_dump($released > 40 ?: $released);

?>
--EXPECT--
Stacks of another size are unmapped:
bool(true)
Stacks that were used up to the limit are not kept in memory:
bool(true)
