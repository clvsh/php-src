--TEST--
array_shift() and array_unshift() on long lists that keep free slots in front of the first element
--FILE--
<?php

/* A list of $n elements, of which 10 more have been shifted off before. */
function shifted(int $n): array {
    $a = range(-10, $n - 1);
    for ($i = -10; $i < 0; $i++) {
        assert(array_shift($a) === $i);
    }
    return $a;
}

function check(string $label, array $actual, array $expected): void {
    echo str_pad("$label:", 34), $actual === $expected && array_is_list($actual) === array_is_list($expected)
        ? "ok" : "FAILED " . json_encode($actual), "\n";
}

$list = range(0, 99);
check('shift', shifted(100), $list);

// Appending uses up the slots behind the last element, then those in front, then the table grows
$a = shifted(100);
for ($i = 100; $i < 300; $i++) {
    $a[] = $i;
}
check('append', $a, range(0, 299));

$a = shifted(100);
array_push($a, ...range(100, 299));
check('array_push()', $a, range(0, 299));

// Queue that moves through the table many times
$a = range(0, 99);
for ($i = 100; $i < 2000; $i++) {
    $a[] = $i;
    assert(array_shift($a) === $i - 100);
}
check('queue', $a, range(1900, 1999));

// The same from the other end
$a = range(0, 99);
for ($i = 1; $i < 2000; $i++) {
    assert(array_unshift($a, -$i) === 101);
    assert(array_pop($a) === 100 - $i);
}
check('reverse queue', $a, range(-1999, -1900));

// Alternate between both ends
$a = [];
for ($i = 1; $i <= 500; $i++) {
    array_unshift($a, -$i);
    $a[] = $i;
}
check('grow at both ends', $a, [...range(-500, -1), ...range(1, 500)]);

// Several values, more than there are free slots in front, and none
$a = shifted(100);
var_dump(array_unshift($a, 'a', 'b', 'c'));
check('unshift 3', $a, ['a', 'b', 'c', ...$list]);
$a = shifted(100);
var_dump(array_unshift($a, ...range(-50, -1)));
check('unshift 50', $a, range(-50, 99));
var_dump(array_unshift($a));
check('unshift nothing', $a, range(-50, 99));

// Drain completely and reuse
$a = shifted(100);
while ($a) {
    array_shift($a);
}
var_dump(array_shift($a), $a);
$a[] = 'new';
check('drained', $a, ['new']);

// The table is far too big for the remaining elements
$a = range(0, 1999);
for ($i = 0; $i < 1900; $i++) {
    array_shift($a);
}
array_unshift($a, 'first');
check('unshift after shrinking', $a, ['first', ...range(1900, 1999)]);

echo "-- Lookups --\n";
$a = shifted(100);
var_dump($a[0], $a[99], $a['5'], isset($a[100]), isset($a[-1]), isset($a['x']), isset($a['']), $a['05'] ?? null);
$found = 0;
for ($i = 0; $i < 5000; $i++) {
    $found += isset($a["key$i"]) + array_key_exists("key$i", $a);
}
var_dump($found);

echo "-- Changes to a shifted list --\n";
$a = shifted(100);
$a['key'] = 'value';
check('string key', $a, $list + ['key' => 'value']);

$a = shifted(100);
$a[110] = 'gap';
$a[] = 'next';
check('gap', $a, $list + [110 => 'gap', 111 => 'next']);

$a = shifted(100);
$a[100000] = 'far';
$a[-5] = 'negative';
check('far index', $a, $list + [100000 => 'far', -5 => 'negative']);

$a = shifted(100);
unset($a[0], $a[50], $a[99]);
check('unset', $a, array_diff_key($list, [0 => 1, 50 => 1, 99 => 1]));
var_dump(array_shift($a), count($a), array_key_last($a));
check('shift with holes', $a, array_values(array_diff($list, [0, 1, 50, 99])));
var_dump(array_shift($a));

$a = shifted(100);
$copy = $a;
array_shift($a);
array_unshift($copy, 'first');
check('copy, shift', $a, range(1, 99));
check('copy, unshift', $copy, ['first', ...$list]);

$a = shifted(100);
$value = 1;
$a[0] = &$value;
$a[1] = &$value;
var_dump(array_shift($a));
$value = 2;
var_dump($a[0]);

$a = shifted(100);
rsort($a);
check('rsort()', $a, range(99, 0));
$a = shifted(100);
check('array_splice(), removed', array_splice($a, 10, 80, ['x']), range(10, 89));
check('array_splice()', $a, [...range(0, 9), 'x', ...range(90, 99)]);
$a = shifted(100);
check('spread', [...$a, ...$a], [...$list, ...$list]);
check('array_merge()', array_merge($a, $a), array_merge($list, $list));
check('unserialize(serialize())', unserialize(serialize($a)), $list);

echo "-- Internal pointer --\n";
$a = shifted(100);
end($a);
array_shift($a);
var_dump(key($a), current($a));
end($a);
array_unshift($a, 'first');
var_dump(key($a), current($a), next($a));

echo "-- Iteration by reference --\n";
$a = shifted(100);
$seen = [];
foreach ($a as $k => &$v) {
    $seen[] = $v;
    if ($v === 1) {
        array_shift($a);
    } elseif ($v === 5) {
        $a[] = 'added';
    }
}
unset($v);
check('visited', $seen, [...$list, 'added']);
check('result', $a, [...range(1, 99), 'added']);

echo "-- Objects --\n";
class Item {
    public $self;
    function __construct(public int $id) {}
    function __destruct() { echo "destroyed $this->id\n"; }
}
$a = shifted(100);
$a[0] = new Item(1);
$a[1] = new Item(2);
$a[99] = new Item(3);
$a[99]->self = &$a;
array_shift($a);
echo "shifted\n";
$first = array_shift($a);
array_unshift($a, new Item(4));
unset($first);
unset($a);
gc_collect_cycles();
echo "done\n";

?>
--EXPECT--
shift:                            ok
append:                           ok
array_push():                     ok
queue:                            ok
reverse queue:                    ok
grow at both ends:                ok
int(103)
unshift 3:                        ok
int(150)
unshift 50:                       ok
int(150)
unshift nothing:                  ok
NULL
array(0) {
}
drained:                          ok
unshift after shrinking:          ok
-- Lookups --
int(0)
int(99)
int(5)
bool(false)
bool(false)
bool(false)
bool(false)
NULL
int(0)
-- Changes to a shifted list --
string key:                       ok
gap:                              ok
far index:                        ok
unset:                            ok
int(1)
int(96)
int(95)
shift with holes:                 ok
int(2)
copy, shift:                      ok
copy, unshift:                    ok
int(1)
int(2)
rsort():                          ok
array_splice(), removed:          ok
array_splice():                   ok
spread:                           ok
array_merge():                    ok
unserialize(serialize()):         ok
-- Internal pointer --
int(0)
int(1)
int(0)
string(5) "first"
int(1)
-- Iteration by reference --
visited:                          ok
result:                           ok
-- Objects --
destroyed 1
shifted
destroyed 2
destroyed 3
destroyed 4
done
