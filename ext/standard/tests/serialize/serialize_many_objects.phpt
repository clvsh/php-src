--TEST--
serialize(): Many shared, temporary and referenced values
--FILE--
<?php

const N = 3000;

class Small { public $id; public $other; }
class Medium { public $id, $other, $a, $b, $c, $d, $e, $f, $g, $h; }
class Large extends Medium { public $i, $j, $k, $l, $m, $n, $o, $p, $q, $r, $s, $t, $u, $v, $w, $x, $y, $z; }

class Temporary {
    public static $destroyed = [];
    public function __construct(public int $id) {}
    public function __destruct() { self::$destroyed[] = $this->id; }
}
class CreatesTemporary {
    public function __construct(public int $id) {}
    public function __serialize(): array { return [new Temporary($this->id)]; }
    public function __unserialize(array $data): void { $this->id = $data[0]->id; }
}

echo "Shared objects:\n";
$objects = [];
for ($i = 0; $i < N; $i++) {
    $objects[$i] = new (['Small', 'Medium', 'Large'][$i % 3]);
    $objects[$i]->id = $i;
}
for ($i = 0; $i < N; $i++) {
    $objects[$i]->other = $objects[($i * 7 + 1) % N];
}
$result = unserialize(serialize($objects));
$errors = 0;
for ($i = 0; $i < N; $i++) {
    $errors += $result[$i]->id !== $i || $result[$i]->other !== $result[($i * 7 + 1) % N];
}
var_dump($errors);

echo "References:\n";
$values = $refs = [];
for ($i = 0; $i < N; $i++) {
    $values[$i] = $i;
    $refs[$i] = &$values[$i];
}
[$values2, $refs2] = unserialize(serialize([$values, $refs]));
$errors = 0;
for ($i = 0; $i < N; $i++) {
    $values2[$i] = "new $i";
    $errors += $refs2[$i] !== "new $i";
}
var_dump($errors);

echo "Temporary objects:\n";
$objects = [];
for ($i = 0; $i < N; $i++) {
    $objects[$i] = new CreatesTemporary($i);
}
$serialized = serialize($objects);
/* No temporary object may be mistaken for an earlier one that used the same memory */
var_dump(str_contains($serialized, 'r:'));
/* They are destroyed in the order in which they were serialized */
var_dump(Temporary::$destroyed === range(0, N - 1));
$errors = 0;
foreach (unserialize($serialized) as $i => $object) {
    $errors += $object->id !== $i;
}
var_dump($errors);

?>
--EXPECT--
Shared objects:
int(0)
References:
int(0)
Temporary objects:
bool(false)
bool(true)
int(0)
