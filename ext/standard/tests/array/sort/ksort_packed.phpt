--TEST--
ksort() on packed arrays, whose keys are already in order
--FILE--
<?php

function show(string $label, array $array): void {
    echo str_pad("$label:", 28), json_encode($array, JSON_FORCE_OBJECT), "\n";
}

echo "-- Order, values and next key --\n";
$a = [];
var_dump(ksort($a));
show('empty', $a);

$a = ['c', 'b', 'a'];
var_dump(ksort($a));
var_dump(array_is_list($a));
$a[] = 'next';
show('list', $a);

$a = ['a', 'b', 'c', 'd', 'e'];
unset($a[0], $a[2], $a[4]);
var_dump(ksort($a));
$a[] = 'next';
$a[2] = 'refilled';
show('holes', $a);
ksort($a);
show('no longer packed', $a);

// The list becomes a hash, which never lowers the next key.
$a = ['a', 'b', 'c', 'd'];
ksort($a);
unset($a[2], $a[3]);
$a[2] = 'refilled';
$a[] = 'next';
show('removed at the end', $a);

echo "-- Internal pointer --\n";
$a = [1, 2, 3];
end($a);
ksort($a);
var_dump(key($a));

$a = [1, 2, 3];
unset($a[0]);
end($a);
ksort($a);
var_dump(key($a));

// With a single element there is nothing to sort and the pointer stays where it is.
$a = [1];
next($a);
ksort($a);
var_dump(key($a));

echo "-- Copies and references --\n";
$a = [1, 2, 3];
next($a);
$copy = $a;
ksort($a);
var_dump(key($a), key($copy));
$a[0] = 'changed';
show('copy', $copy);

$value = 'x';
$a = [1, &$value];
$ref = &$a;
ksort($ref);
$value = 'y';
show('references', $a);

echo "-- Flags --\n";
$list = range(0, 11);
$flags = [
    'SORT_REGULAR' => SORT_REGULAR,
    'SORT_NUMERIC' => SORT_NUMERIC,
    'SORT_STRING' => SORT_STRING,
    'SORT_STRING|SORT_FLAG_CASE' => SORT_STRING | SORT_FLAG_CASE,
    'SORT_NATURAL' => SORT_NATURAL,
    'unknown' => 12345,
];
foreach ($flags as $name => $flag) {
    $a = $list;
    ksort($a, $flag);
    echo str_pad("$name:", 28), implode(' ', array_keys($a)), "\n";
}
$a = $list;
ksort(flags: SORT_STRING, array: $a);
echo str_pad('named arguments:', 28), implode(' ', array_keys($a)), "\n";

echo "-- Arguments --\n";
$a = [2, 1];
foreach ([[], [&$a, 0, 0], [&$a, 'x'], [&$a, []]] as $args) {
    try {
        ksort(...$args);
    } catch (Error $e) {
        echo $e::class, ': ', $e->getMessage(), "\n";
    }
}
$notArray = 'string';
try {
    ksort($notArray);
} catch (TypeError $e) {
    echo $e::class, ': ', $e->getMessage(), "\n";
}
var_dump(call_user_func('ksort', [2, 1]));

?>
--EXPECTF--
-- Order, values and next key --
bool(true)
empty:                      {}
bool(true)
bool(true)
list:                       {"0":"c","1":"b","2":"a","3":"next"}
bool(true)
holes:                      {"1":"b","3":"d","5":"next","2":"refilled"}
no longer packed:           {"1":"b","2":"refilled","3":"d","5":"next"}
removed at the end:         {"0":"a","1":"b","2":"refilled","4":"next"}
-- Internal pointer --
int(0)
int(1)
NULL
-- Copies and references --
int(0)
int(1)
copy:                       {"0":1,"1":2,"2":3}
references:                 {"0":1,"1":"y"}
-- Flags --
SORT_REGULAR:               0 1 2 3 4 5 6 7 8 9 10 11
SORT_NUMERIC:               0 1 2 3 4 5 6 7 8 9 10 11
SORT_STRING:                0 1 10 11 2 3 4 5 6 7 8 9
SORT_STRING|SORT_FLAG_CASE: 0 1 10 11 2 3 4 5 6 7 8 9
SORT_NATURAL:               0 1 2 3 4 5 6 7 8 9 10 11
unknown:                    0 1 2 3 4 5 6 7 8 9 10 11
named arguments:            0 1 10 11 2 3 4 5 6 7 8 9
-- Arguments --
ArgumentCountError: ksort() expects at least 1 argument, 0 given
ArgumentCountError: ksort() expects at most 2 arguments, 3 given
TypeError: ksort(): Argument #2 ($flags) must be of type int, string given
TypeError: ksort(): Argument #2 ($flags) must be of type int, array given
TypeError: ksort(): Argument #1 ($array) must be of type array, string given

Warning: ksort(): Argument #1 ($array) must be passed by reference, value given in %s on line %d
bool(true)
