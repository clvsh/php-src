--TEST--
levenshtein() with default costs reports an exceeded memory limit
--INI--
memory_limit=16M
--SKIPIF--
<?php
if (getenv("USE_ZEND_ALLOC") === "0") die("skip Zend MM disabled");
?>
--FILE--
<?php
// The strings fit into the limit. The workspace, as long as the shorter string, does not.
$a = str_repeat('a', 5 * 1024 * 1024);
$b = str_repeat('b', 5 * 1024 * 1024);
echo "Strings created\n";
var_dump(levenshtein($a, $b));
?>
--EXPECTF--
Strings created

Fatal error: Allowed memory size of %d bytes exhausted %S(tried to allocate %d bytes) in %s on line 6
