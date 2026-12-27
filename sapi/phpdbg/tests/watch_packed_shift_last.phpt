--TEST--
Test watchpoint on the last element of a short list with array_shift()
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
w $a[2]
c


q
--EXPECTF--
[Successful compilation of %s]
prompt> [Breakpoint #0 added at %s:4]
prompt> [Breakpoint #0 at %s:4, hits: 1]
>00004: array_shift($a);
 00005: $a[] = 'new';
 00006: unset($a);
prompt> [Added watchpoint #0 for $a[2]]
prompt> [Breaking on watchpoint $a[2]]
Old value: 3
New value: 
>00005: $a[] = 'new';
 00006: unset($a);
 00007: 
prompt> [Breaking on watchpoint $a[2]]
Old value: 
New value: new
>00006: unset($a);
 00007: 
prompt> [$a[2] has been removed, removing watchpoint]
>00007: 
prompt> 
--FILE--
<?php

$a = range(1, 3);
array_shift($a);
$a[] = 'new';
unset($a);
