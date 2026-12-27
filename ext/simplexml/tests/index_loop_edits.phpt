--TEST--
SimpleXML: reading a list by index between changes made through SimpleXML
--EXTENSIONS--
simplexml
--FILE--
<?php
/* Compares access by index with foreach. */
function check(string $what, SimpleXMLElement $x, ?string $name = 'item', ?string $ns = null, bool $isPrefix = false): void {
    $list = function () use ($x, $name, $ns, $isPrefix) {
        $children = $x->children($ns, $isPrefix);
        return $name === null ? $children : $children->$name;
    };
    $expected = $actual = $backwards = [];
    foreach ($list() as $e) {
        $expected[] = $e->getName() . $e->attributes()['id'];
    }
    for ($i = 0; $i < count($list()); $i++) {
        $actual[] = $list()[$i]->getName() . $list()[$i]->attributes()['id'];
    }
    for ($i = count($list()) - 1; $i >= 0; $i--) {
        $backwards[] = $list()[$i]->getName() . $list()[$i]->attributes()['id'];
    }
    $ok = $expected === $actual && $expected === array_reverse($backwards) && !isset($list()[count($expected)]);
    echo $what, ': ', count($expected), ' ', $ok ? 'ok' : 'WRONG', "\n";
}

$xml = '<r xmlns:p="urn:p">';
for ($i = 0; $i < 30; $i++) {
    $xml .= "\n <item id='$i'><sub/></item><!-- c --><other id='$i'/><p:item id='$i'/>";
}
$x = simplexml_load_string($xml . '</r>');

check('start', $x);
check('other', $x, 'other');
check('children()', $x, null);
check('namespace', $x, 'item', 'urn:p');
check('prefix', $x, 'item', 'p', true);

/* Every change is made while a position after it is remembered. */
$read = fn() => [$x->item[25], count($x->item), $x->other[25], count($x->other)];

$read(); unset($x->item[3]);
check('unset() by index', $x);
$read(); unset($x->item[25]);
check('unset() of the last read one', $x);
$read(); unset($x->item[count($x->item) - 1]);
check('unset() of the last one', $x);
$read(); $x->item[] = 'new';
check('append with []', $x);
$read(); $x->item[count($x->item)] = 'new';
check('append by index', $x);
$read(); $x->item[count($x->item)]->sub = 'new';
check('append by using it', $x);
$read(); $x->addChild('item', 'new');
check('addChild()', $x);
$read(); $x->addChild('p:item', 'new', 'urn:p');
check('addChild() with a namespace', $x);
check('addChild() with a namespace', $x, 'item', 'urn:p');
$read(); $x->item[25] = 'text';
check('write by index', $x);
$read(); $x->item[20]->sub = 'text';
$read(); $x->item[20]['id'] = 'changed';
check('write a child and an attribute', $x);
$read(); unset($x->item[20]['id'], $x->item[21]->sub);
check('unset() a child and an attribute', $x);
$read(); unset($x->other);
check('unset() by name', $x);
check('unset() by name', $x, 'other');

/* The element is created before the error is thrown. */
count($x->children());
try {
    $x->created['a'] = [];
} catch (TypeError $e) {
    echo $e->getMessage(), "\n";
}
check('failed write', $x, null);

/* An error handler can read the list right before the element is added. */
set_error_handler(function ($no, $message) use ($read) {
    echo $message, "\n";
    $read();
    return true;
});
$x->item[count($x->item) + 5] = 'far';
check('write after a warning', $x);
$x->item[count($x->item) + 5]->sub = 'far';
check('use after a warning', $x);
restore_error_handler();

echo "-- loops which change the list --\n";
$seen = 0;
for ($i = 0; $i < count($x->item); $i++) {
    $seen++;
    if ($i % 3 == 1) {
        unset($x->item[$i]);
    } elseif ($i % 7 == 0 && $i < 30) {
        $x->addChild('item');
    }
}
var_dump($seen);
check('after the loop', $x);
while (isset($x->item[17])) {
    unset($x->item[17]);
}
check('while isset()', $x);
for ($i = count($x->item) - 1; $i >= 0; $i--) {
    unset($x->item[$i]);
}
check('all removed', $x);
?>
--EXPECT--
start: 30 ok
other: 30 ok
children(): 60 ok
namespace: 30 ok
prefix: 30 ok
unset() by index: 29 ok
unset() of the last read one: 28 ok
unset() of the last one: 27 ok
append with []: 28 ok
append by index: 29 ok
append by using it: 30 ok
addChild(): 31 ok
addChild() with a namespace: 31 ok
addChild() with a namespace: 31 ok
write by index: 31 ok
write a child and an attribute: 31 ok
unset() a child and an attribute: 31 ok
unset() by name: 31 ok
unset() by name: 0 ok
It's not possible to assign a complex type to attributes, array given
failed write: 32 ok
main(): Cannot add element item number 36 when only 31 such elements exist
write after a warning: 32 ok
main(): Cannot add element item number 37 when only 32 such elements exist
use after a warning: 33 ok
-- loops which change the list --
int(27)
after the loop: 27 ok
while isset(): 17 ok
all removed: 0 ok
