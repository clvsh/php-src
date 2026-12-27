--TEST--
imageconvolution(): compare truecolor images with a plain PHP implementation
--EXTENSIONS--
gd
--FILE--
<?php
mt_srand(42);

/* $alpha: 0 = opaque, 1 = every alpha value, 2 = opaque with some transparent pixels */
function image(int $w, int $h, int $alpha = 0): GdImage
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $a = [0, mt_rand(0, 127), mt_rand(0, 3) ? 0 : 127][$alpha];
            imagesetpixel($im, $x, $y, $a << 24 | mt_rand(0, 0xffffff));
        }
    }
    return $im;
}

/* The filters used here only need sums that a float can hold, so there is no rounding. */
function reference(GdImage $im, array $filter, float $div, float $offset, int $effect): GdImage
{
    $w = imagesx($im);
    $h = imagesy($im);
    [$x1, $y1, $x2, $y2] = imagegetclip($im);
    $result = imagecreatetruecolor($w, $h);
    imagealphablending($result, false);
    $in = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $inside = $x >= $x1 && $x <= $x2 && $y >= $y1 && $y <= $y2;
            imagesetclip($im, 0, 0, $w - 1, $h - 1);
            $c = imagecolorat($im, $x, $y);
            imagesetclip($im, $x1, $y1, $x2, $y2);
            imagesetpixel($result, $x, $y, $c);
            if (!$inside) {
                $c = 0;
            }
            if ($c == imagecolortransparent($im) || ($c >> 24 & 127) == 127) {
                $c = 127 << 24;
            }
            $in[$y][$x] = $c;
        }
    }
    imagesetclip($result, $x1, $y1, $x2, $y2);
    imagelayereffect($result, $effect);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $color = $in[$y][$x] >> 24;
            foreach ([16, 8, 0] as $shift) {
                $sum = 0;
                for ($j = -1; $j <= 1; $j++) {
                    for ($i = -1; $i <= 1; $i++) {
                        $c = $in[max(0, min($h - 1, $y + $j))][max(0, min($w - 1, $x + $i))];
                        $sum += ($c >> $shift & 255) * $filter[$j + 1][$i + 1];
                    }
                }
                $value = fdiv($sum, $div) + $offset;
                $color = $color << 8 | (is_nan($value) ? 0 : (int) max(0, min(255, $value)));
            }
            imagesetpixel($result, $x, $y, $color);
        }
    }
    imagesetclip($result, 0, 0, $w - 1, $h - 1);
    return $result;
}

function check(string $name, GdImage $im, array $filter, float $div, float $offset, int $effect = IMG_EFFECT_REPLACE): void
{
    $expected = reference($im, $filter, $div, $offset, $effect);
    imagelayereffect($im, $effect);
    if (!imageconvolution($im, $filter, $div, $offset)) {
        echo "$name: failed\n";
    }
    imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
    $wrong = 0;
    for ($y = 0; $y < imagesy($im); $y++) {
        for ($x = 0; $x < imagesx($im); $x++) {
            $wrong += imagecolorat($im, $x, $y) !== imagecolorat($expected, $x, $y);
        }
    }
    echo $name, ": ", $wrong ? "$wrong wrong pixels" : "ok", "\n";
}

$sharpen = [[-1, -1, -1], [-1, 16, -1], [-1, -1, -1]];
$uneven = [[1, -2, 3], [4, 5, -6], [0.5, 8, -9]];

foreach ([[1, 1], [2, 1], [1, 9], [7, 3], [8, 8], [9, 2], [15, 5], [17, 13], [40, 31]] as [$w, $h]) {
    check("{$w}x$h, sharpen", image($w, $h), $sharpen, 8, 0);
    check("{$w}x$h, uneven", image($w, $h), $uneven, -4, 90.5);
}

foreach (["replace", "alpha blend", "normal", "overlay", "multiply"] as $effect => $name) {
    foreach (["opaque", "alpha", "some transparent"] as $alpha => $kind) {
        check("$name, $kind", image(21, 11, $alpha), $uneven, 8, 3, $effect);
    }
}

$im = image(21, 11, 1);
imagecolortransparent($im, imagecolorat($im, 12, 5));
check("transparent color", $im, $uneven, 8, 3);

$sides = ["left" => [1, 0, 20, 10], "top" => [0, 1, 20, 10], "right" => [0, 0, 19, 10], "bottom" => [0, 0, 20, 9]];
foreach ($sides as $side => $clip) {
    $im = image(21, 11);
    imagesetclip($im, ...$clip);
    check("clipped $side", $im, $uneven, 8, 3);
}

/* The built-in filters use the same code. */
$filters = [
    "edge detect" => [IMG_FILTER_EDGEDETECT, [[-1, 0, -1], [0, 4, 0], [-1, 0, -1]], 1, 127],
    "gaussian blur" => [IMG_FILTER_GAUSSIAN_BLUR, [[1, 2, 1], [2, 4, 2], [1, 2, 1]], 16, 0],
    "smooth, divides by zero" => [IMG_FILTER_SMOOTH, [[1, 1, 1], [1, -8, 1], [1, 1, 1]], 0, 0, -8],
];
foreach ($filters as $name => $args) {
    [$id, $filter, $div, $offset] = $args;
    $im = image(21, 11);
    imagefilledrectangle($im, 0, 0, 4, 4, 0x00ff00);
    $expected = reference($im, $filter, $div, $offset, IMG_EFFECT_ALPHABLEND);
    imagelayereffect($im, IMG_EFFECT_ALPHABLEND);
    imagefilter($im, $id, ...array_slice($args, 4));
    $wrong = 0;
    for ($y = 0; $y < 11; $y++) {
        for ($x = 0; $x < 21; $x++) {
            $wrong += imagecolorat($im, $x, $y) !== imagecolorat($expected, $x, $y);
        }
    }
    echo $name, ": ", $wrong ? "$wrong wrong pixels" : "ok", "\n";
}
?>
--EXPECT--
1x1, sharpen: ok
1x1, uneven: ok
2x1, sharpen: ok
2x1, uneven: ok
1x9, sharpen: ok
1x9, uneven: ok
7x3, sharpen: ok
7x3, uneven: ok
8x8, sharpen: ok
8x8, uneven: ok
9x2, sharpen: ok
9x2, uneven: ok
15x5, sharpen: ok
15x5, uneven: ok
17x13, sharpen: ok
17x13, uneven: ok
40x31, sharpen: ok
40x31, uneven: ok
replace, opaque: ok
replace, alpha: ok
replace, some transparent: ok
alpha blend, opaque: ok
alpha blend, alpha: ok
alpha blend, some transparent: ok
normal, opaque: ok
normal, alpha: ok
normal, some transparent: ok
overlay, opaque: ok
overlay, alpha: ok
overlay, some transparent: ok
multiply, opaque: ok
multiply, alpha: ok
multiply, some transparent: ok
transparent color: ok
clipped left: ok
clipped top: ok
clipped right: ok
clipped bottom: ok
edge detect: ok
gaussian blur: ok
smooth, divides by zero: ok
