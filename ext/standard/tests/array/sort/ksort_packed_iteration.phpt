--TEST--
ksort() on a packed array that is being iterated
--FILE--
<?php

function visit(string $label, bool $holes, bool $copy = false): void {
    $a = range(0, 7);
    $keys = [];
    foreach ($a as $k => &$v) {
        $keys[] = $k;
        if ($k === 1) {
            if ($holes) {
                unset($a[0], $a[3]);
            }
            if ($copy) {
                $b = $a;
            }
            ksort($a);
            $a[] = 'new';
        }
    }
    echo str_pad("$label:", 30), implode(' ', $keys), "\n";
}

visit('foreach by reference', false);
visit('foreach by reference, holes', true);
visit('foreach by reference, copy', false, true);
visit('foreach by reference, both', true, true);

foreach ([false, true] as $holes) {
    $a = range(0, 7);
    $keys = [];
    array_walk($a, function ($v, $k) use (&$a, &$keys, $holes) {
        $keys[] = $k;
        if ($k === 1) {
            if ($holes) {
                unset($a[0], $a[3]);
            }
            ksort($a);
        }
    });
    echo str_pad($holes ? 'array_walk(), holes:' : 'array_walk():', 30), implode(' ', $keys), "\n";
}

$object = new ArrayObject(range(0, 7));
$keys = [];
foreach ($object as $k => $v) {
    $keys[] = $k;
    if ($k === 1) {
        $object->ksort();
    }
}
echo str_pad('ArrayObject:', 30), implode(' ', $keys), "\n";

?>
--EXPECT--
foreach by reference:         0 1 2 3 4 5 6 7 8
foreach by reference, holes:  0 1 2 4 5 6 7 8
foreach by reference, copy:   0 1 2 3 4 5 6 7 8
foreach by reference, both:   0 1 2 4 5 6 7 8
array_walk():                 0 1 2 3 4 5 6 7
array_walk(), holes:          0 1 2 4 5 6 7
ArrayObject:                  0 1 2 3 4 5 6 7
