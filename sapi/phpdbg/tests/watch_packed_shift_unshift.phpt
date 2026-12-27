--TEST--
Test watchpoint on an element of a long list with array_shift() and array_unshift()
--SKIPIF--
<?php
if (getenv('SKIP_ASAN')) {
    die("skip intentionally causes segfaults");
}
?>
--INI--
opcache.optimization_level=0
--PHPDBG--
b 4
r
w $a[0]
c



q
--EXPECTF--
[Successful compilation of %s]
prompt> [Breakpoint #0 added at %s:4]
prompt> [Breakpoint #0 at %s:4, hits: 1]
>00004: array_shift($a);
 00005: array_unshift($a, 'new');
 00006: $a[0] = 'last';
prompt> [Added watchpoint #0 for $a[0]]
prompt> [Breaking on watchpoint $a[0]]
Old value: 1
New value: 2
>00005: array_unshift($a, 'new');
 00006: $a[0] = 'last';
 00007: unset($a);
prompt> [Breaking on watchpoint $a[0]]
Old value: 2
New value: new
>00006: $a[0] = 'last';
 00007: unset($a);
 00008: 
prompt> [Breaking on watchpoint $a[0]]
Old value: new
New value: last
>00007: unset($a);
 00008: 
prompt> [$a[0] has been removed, removing watchpoint]
>00008: 
prompt> 
--FILE--
<?php

$a = range(1, 100);
array_shift($a);
array_unshift($a, 'new');
$a[0] = 'last';
unset($a);
