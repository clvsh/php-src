--TEST--
print_r() indents nested arrays and objects by 8 spaces per level
--FILE--
<?php
function expected(mixed $value, int $indent = 0): string {
    if (!is_array($value) && !is_object($value)) {
        return (string) $value;
    }
    $result = is_array($value) ? "Array\n" : "stdClass Object\n";
    $result .= str_repeat(' ', $indent) . "(\n";
    foreach ((array) $value as $key => $item) {
        $result .= str_repeat(' ', $indent + 4) . "[$key] => " . expected($item, $indent + 8) . "\n";
    }
    return $result . str_repeat(' ', $indent) . ")\n";
}

$value = 'innermost';
for ($depth = 1; $depth <= 100; $depth++) {
    $value = $depth % 3 ? [$value, 'depth' => $depth, 'empty' => []] : (object) ['item' => $value];
    $expected = expected($value);
    if (print_r($value, true) !== $expected) {
        echo "Wrong result at depth $depth\n";
    }
    ob_start();
    print_r($value);
    if (ob_get_clean() !== $expected) {
        echo "Wrong output at depth $depth\n";
    }
}

print_r([[], [1, 'a' => (object) ['b' => 2]]]);
?>
--EXPECT--
Array
(
    [0] => Array
        (
        )

    [1] => Array
        (
            [0] => 1
            [a] => stdClass Object
                (
                    [b] => 2
                )

        )

)
