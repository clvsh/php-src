--TEST--
ksort() on a packed array does not move the position of a running iteration
--FILE--
<?php

function visit(string $label, bool $sortedBefore): void {
    $a = range(0, 7);
    if ($sortedBefore) {
        ksort($a);
    }
    $keys = [];
    foreach ($a as $k => &$v) {
        $keys[] = $k;
        if ($k === 3) {
            unset($a[1]);
            ksort($a);
        }
    }
    echo str_pad("$label:", 24), implode(' ', $keys), "\n";
}

visit('by reference', false);
visit('by reference, sorted', true);

foreach ([false, true] as $sortedBefore) {
    $object = new ArrayObject(range(0, 7));
    if ($sortedBefore) {
        $object->ksort();
    }
    $keys = [];
    foreach ($object as $k => $v) {
        $keys[] = $k;
        if ($k === 3) {
            unset($object[1]);
            $object->ksort();
        }
    }
    echo str_pad($sortedBefore ? 'ArrayObject, sorted:' : 'ArrayObject:', 24), implode(' ', $keys), "\n";
}

?>
--EXPECT--
by reference:           0 1 2 3 4 5 6 7
by reference, sorted:   0 1 2 3 4 5 6 7
ArrayObject:            0 1 2 3 4 5 6 7
ArrayObject, sorted:    0 1 2 3 4 5 6 7
