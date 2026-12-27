--TEST--
levenshtein() with default costs gives the same distance as the general algorithm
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

function check(string $a, string $b): void {
    // Other costs than 1 use the general algorithm.
    $expected = intdiv(levenshtein($a, $b, 2, 2, 2), 2);
    if (levenshtein($a, $b) !== $expected || levenshtein($b, $a) !== $expected) {
        echo "Wrong distance, expected $expected: ", bin2hex($a), " ", bin2hex($b), "\n";
    }
}

$alphabets = ["a", "ab", "abcdefghijklmnopqrstuvwxyz", "\0\x7f\x80\xff", implode('', array_map('chr', range(0, 255)))];
$lengths = [0, 1, 2, 31, 32, 33, 63, 64, 65, 127, 128, 129, 200];
foreach ($alphabets as $chars) {
    foreach ($lengths as $len1) {
        $a = random_string($chars, $len1);
        // One replacement and one deletion.
        check($a, substr($a, 0, intdiv($len1, 2)) . 'x' . substr($a, intdiv($len1, 2) + 2));
        foreach ($lengths as $len2) {
            check($a, random_string($chars, $len2));
        }
    }
    check(random_string($chars, 1), random_string($chars, 5000));
    check(random_string($chars, 65), random_string($chars, 5000));
}

$long = str_repeat('abcdefghij', 1000);
var_dump(levenshtein($long, $long));
var_dump(levenshtein($long, "x$long"));
var_dump(levenshtein($long, substr($long, 1) . 'a'));
var_dump(levenshtein($long, str_repeat('x', 10000)));
var_dump(levenshtein($long, ''));
?>
--EXPECT--
int(0)
int(1)
int(2)
int(10000)
int(10000)
