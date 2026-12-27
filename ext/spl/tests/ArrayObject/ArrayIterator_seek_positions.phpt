--TEST--
ArrayIterator::seek() finds the same elements as stepping with next()
--FILE--
<?php

#[AllowDynamicProperties]
class Props
{
    public $a = 1;
    protected $b = 2;
    private $c = 3;
    public $d = 4;
    public $e = 5;
}

class Overridden extends ArrayIterator
{
    public function rewind(): void { echo "rewind\n"; parent::rewind(); }
    public function next(): void { echo "next\n"; parent::next(); }
    public function valid(): bool { echo "valid\n"; return parent::valid(); }
}

function state(ArrayIterator $it): string
{
    return json_encode([$it->valid(), $it->key(), $it->current()]);
}

function check(string $name, ArrayIterator $it): void
{
    $expected = [];
    for ($it->rewind(); $it->valid(); $it->next()) {
        $expected[] = state($it);
    }
    $count = count($expected);

    $positions = array_merge(range(0, $count + 2), range($count, 0), [$count + 1000, -1]);
    foreach ($positions as $position) {
        $before = state($it);
        try {
            $it->seek($position);
            $ok = $position < $count && state($it) === $expected[$position];
            $it->next();
            $ok = $ok && state($it) === ($expected[$position + 1] ?? '[false,null,null]');
        } catch (OutOfBoundsException $e) {
            $ok = ($position < 0 || $position >= $count)
                && $e->getMessage() === "Seek position $position is out of range"
                && state($it) === ($position < 0 ? $before : '[false,null,null]');
        }
        if (!$ok) {
            echo "$name: wrong result for position $position: ", state($it), "\n";
        }
    }
    echo "$name: $count elements checked\n";
}

$list = range(10, 19);
$hash = array_combine(range('a', 'j'), $list);

$listWithHoles = $list;
unset($listWithHoles[0], $listWithHoles[4], $listWithHoles[5], $listWithHoles[9]);
$hashWithHoles = $hash;
unset($hashWithHoles['a'], $hashWithHoles['e'], $hashWithHoles['f'], $hashWithHoles['j']);

$object = new Props;
$object->dynamic = 6;
unset($object->d);

check('empty', new ArrayIterator([]));
check('list', new ArrayIterator($list));
check('hash', new ArrayIterator($hash));
check('list with holes', new ArrayIterator($listWithHoles));
check('hash with holes', new ArrayIterator($hashWithHoles));
check('getIterator()', (new ArrayObject($list))->getIterator());
check('object', @new ArrayIterator($object));
check('nested array', @new ArrayIterator(new ArrayObject(new ArrayIterator($hash))));
check('nested object', @new ArrayIterator(new ArrayObject($object)));
check('recursive', new RecursiveArrayIterator($hash));

echo "\nOverridden methods are not called:\n";
$it = new Overridden($list);
$it->seek(3);
var_dump($it->current());

echo "\nChanges after seek():\n";
$it = new ArrayIterator($hash);
$it->seek(3);
unset($it['d']);
echo state($it), "\n";
$it->seek(3);
echo state($it), "\n";
$it['k'] = 20;
$it->seek(9);
echo state($it), "\n";

$it = new ArrayIterator($list);
try {
    $it->seek(10);
} catch (OutOfBoundsException $e) {
    echo $e->getMessage(), "\n";
}
echo state($it), "\n";
$it[] = 20;
echo state($it), "\n";

try {
    $it->seek(PHP_INT_MAX);
} catch (OutOfBoundsException $e) {
    var_dump($e->getMessage() === 'Seek position ' . PHP_INT_MAX . ' is out of range');
}
echo state($it), "\n";

echo "\nIterators over the same array are independent:\n";
$ao = new ArrayObject($list);
$it1 = $ao->getIterator();
$it2 = $ao->getIterator();
$it1->seek(2);
$it2->seek(7);
echo state($it1), ' ', state($it2), "\n";

echo "\nA lazy object is initialised even if the position turns out to be invalid:\n";
foreach ([-1, 'x', 1] as $position) {
    $lazy = (new ReflectionClass(Props::class))->newLazyGhost(function () { echo 'initialised, '; });
    $it = @new ArrayIterator($lazy);
    echo json_encode($position), ': ';
    try {
        $it->seek($position);
        echo $it->key(), "\n";
    } catch (OutOfBoundsException | TypeError $e) {
        echo $e::class, "\n";
    }
}

echo "\nLimitIterator:\n";
$it = new ArrayIterator($list);
foreach ([0, 4, 8, 4] as $offset) {
    echo json_encode(iterator_to_array(new LimitIterator($it, $offset, 4))), "\n";
}

?>
--EXPECT--
empty: 0 elements checked
list: 10 elements checked
hash: 10 elements checked
list with holes: 6 elements checked
hash with holes: 6 elements checked
getIterator(): 10 elements checked
object: 3 elements checked
nested array: 10 elements checked
nested object: 3 elements checked
recursive: 10 elements checked

Overridden methods are not called:
int(13)

Changes after seek():
[true,"e",14]
[true,"e",14]
[true,"k",20]
Seek position 10 is out of range
[false,null,null]
[true,10,20]
bool(true)
[false,null,null]

Iterators over the same array are independent:
[true,2,12] [true,7,17]

A lazy object is initialised even if the position turns out to be invalid:
-1: initialised, OutOfBoundsException
"x": initialised, TypeError
1: initialised, d

LimitIterator:
[10,11,12,13]
{"4":14,"5":15,"6":16,"7":17}
{"8":18,"9":19}
{"4":14,"5":15,"6":16,"7":17}
