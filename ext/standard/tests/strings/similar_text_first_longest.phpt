--TEST--
similar_text() uses the first of the longest common substrings in each step
--FILE--
<?php
mt_srand(1);

function random_string(string $chars, int $len): string {
    $s = '';
    for ($i = 0; $i < $len; $i++) {
        $s .= $chars[mt_rand(0, strlen($chars) - 1)];
    }
    return $s;
}

function reference(string $a, string $b): int {
    $max = $pos1 = $pos2 = 0;
    for ($i = 0; $i + $max < strlen($a); $i++) {
        while ($i + $max < strlen($a) && ($pos = strpos($b, substr($a, $i, $max + 1))) !== false) {
            $max++;
            $pos1 = $i;
            $pos2 = $pos;
        }
    }
    if ($max === 0) {
        return 0;
    }
    return $max + reference(substr($a, 0, $pos1), substr($b, 0, $pos2))
        + reference(substr($a, $pos1 + $max), substr($b, $pos2 + $max));
}

function check(string $a, string $b): void {
    foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
        $expected = reference($x, $y);
        if (similar_text($x, $y) !== $expected) {
            echo "Wrong result, expected $expected: ", bin2hex($x), " ", bin2hex($y), "\n";
        }
    }
}

foreach (["ab", "abc", "abcdefghijklmnopqrstuvwxyz ", "\0\x7f\x80\xff"] as $chars) {
    foreach ([1, 2, 5, 15, 16, 17, 40, 255, 256, 300] as $len) {
        $a = random_string($chars, $len);
        $b = random_string($chars, $len);
        check($a, $b);
        check($a, substr($b, 0, 20));
        // An edited copy
        $b = $a;
        for ($i = mt_rand(0, 9); $i < $len; $i += mt_rand(1, 40)) {
            $b[$i] = '#';
        }
        check($a, $b);
        check($a, substr($a, intdiv($len, 2)) . substr($a, 0, intdiv($len, 2)));
    }
}
check(str_repeat('ax', 60), str_repeat('ay', 60));
check(str_repeat('a', 99) . 'c', 'b' . str_repeat('a', 98) . 'd');
check(str_repeat('aaab', 30), str_repeat('aaac', 30));

// Many matches of the same length
$a = random_string('abcdefghijklmnopqrstuvwxyz', 2200);
$b = $a;
for ($i = 10; $i < 2200; $i += 11) {
    $b[$i] = '#';
}
var_dump(similar_text($a, $b, $percent), round($percent, 2));

// Each match is longer than all matches before it
$a = $b = '';
for ($i = 1; $i <= 60; $i++) {
    $match = random_string('abcdefghijklmnopqrstuvwxyz', $i);
    $a .= $match . '%';
    $b .= $match . '#';
}
var_dump(similar_text($a, $b));
?>
--EXPECT--
int(2000)
float(90.91)
int(1830)
