--TEST--
imagecopyresampled(): compare with a plain PHP implementation
--EXTENSIONS--
gd
--SKIPIF--
<?php
if (!GD_BUNDLED && version_compare(GD_VERSION, "2.3.2") <= 0) {
    die("skip test requires GD > 2.3.2");
}
?>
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

function pixels(GdImage $im): array
{
    $pixels = [];
    $clip = imagegetclip($im);
    imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
    for ($y = 0; $y < imagesy($im); $y++) {
        for ($x = 0; $x < imagesx($im); $x++) {
            $c = imagecolorat($im, $x, $y);
            if (!imageistruecolor($im)) {
                [$r, $g, $b, $a] = array_values(imagecolorsforindex($im, $c));
                $c = ($c == imagecolortransparent($im) ? 127 : $a) << 24 | $r << 16 | $g << 8 | $b;
            }
            $pixels[$y][$x] = $c;
        }
    }
    imagesetclip($im, ...$clip);
    return $pixels;
}

/* source position => weight, for one destination position */
function span(int $pos, int $src, int $dst): array
{
    $from = $pos * $src / $dst;
    $to = ($pos + 1) * $src / $dst;
    $span = [];
    for ($s = (int) floor($from); $s < $to; $s++) {
        $span[$s] = min($s + 1, $to) - max($s, $from);
    }
    return $span;
}

function reference(array $pixels, GdImage $dst, GdImage $src, $dx, $dy, $sx, $sy, $dw, $dh, $sw, $sh): array
{
    $from = pixels($src);
    [$sx1, $sy1, $sx2, $sy2] = imagegetclip($src);
    [$dx1, $dy1, $dx2, $dy2] = imagegetclip($dst);
    for ($y = max(0, $dy1 - $dy); $y < $dh && $y + $dy <= $dy2; $y++) {
        for ($x = max(0, $dx1 - $dx); $x < $dw && $x + $dx <= $dx2; $x++) {
            $red = $green = $blue = $alpha = $opacity = $area = 0;
            foreach (span($y, $sh, $dh) as $v => $wy) {
                foreach (span($x, $sw, $dw) as $u => $wx) {
                    $u += $sx;
                    $c = $u >= $sx1 && $u <= $sx2 && $v + $sy >= $sy1 && $v + $sy <= $sy2 ? $from[$v + $sy][$u] : 0;
                    $a = $c >> 24;
                    $w = $wx * $wy;
                    $red += ($c >> 16 & 255) * (127 - $a) * $w;
                    $green += ($c >> 8 & 255) * (127 - $a) * $w;
                    $blue += ($c & 255) * (127 - $a) * $w;
                    $alpha += $a * $w;
                    $opacity += (127 - $a) * $w;
                    $area += $w;
                }
            }
            $c = (int) min(127, $alpha / $area + 0.5) << 24;
            if ($opacity > 0) {
                $c |= (int) min(255, $red / $opacity + 0.5) << 16
                    | (int) min(255, $green / $opacity + 0.5) << 8
                    | (int) min(255, $blue / $opacity + 0.5);
            }
            $pixels[$y + $dy][$x + $dx] = $c;
        }
    }
    return $pixels;
}

/* The C code adds up floats, so single channels may be rounded differently. */
function compare(string $name, array $expected, array $actual, int $tolerance): void
{
    $max = 0;
    foreach ($expected as $y => $row) {
        foreach ($row as $x => $c) {
            foreach ([24, 16, 8, 0] as $shift) {
                $max = max($max, abs(($c >> $shift & 255) - ($actual[$y][$x] >> $shift & 255)));
            }
        }
    }
    echo $name, ": ", $max <= $tolerance ? "ok" : "differs by $max", "\n";
}

function check(string $name, GdImage $dst, GdImage $src, int ...$args): void
{
    $expected = reference(pixels($dst), $dst, $src, ...$args);
    imagecopyresampled($dst, $src, ...$args);
    compare($name, $expected, pixels($dst), 1);
}

foreach (["opaque", "alpha", "some transparent"] as $alpha => $name) {
    $src = image(37, 29, $alpha);
    check("$name, smaller", image(10, 7), $src, 0, 0, 0, 0, 10, 7, 37, 29);
    check("$name, half", image(18, 14), $src, 0, 0, 0, 0, 18, 14, 36, 28);
    check("$name, slightly smaller", image(36, 28), $src, 0, 0, 0, 0, 36, 28, 37, 29);
    check("$name, same size", image(37, 29), $src, 0, 0, 0, 0, 37, 29, 37, 29);
    check("$name, larger", image(50, 40), $src, 0, 0, 3, 5, 50, 40, 9, 7);
    check("$name, wider and lower", image(50, 5), $src, 0, 0, 0, 0, 50, 5, 37, 29);
    check("$name, to one pixel", image(3, 3), $src, 1, 1, 0, 0, 1, 1, 37, 29);
    check("$name, from one pixel", image(9, 9), $src, 1, 1, 36, 28, 7, 7, 1, 1);
}

$src = image(20, 20);
check("source area partly outside", image(16, 16), $src, 0, 0, -5, 11, 16, 16, 40, 30);
check("source area left and above", image(16, 16), $src, 0, 0, -12, -9, 16, 16, 24, 24);
check("source area all outside", image(8, 8), $src, 0, 0, 50, 0, 8, 8, 20, 20);
check("destination partly outside", image(16, 16), $src, -3, -2, 0, 0, 10, 10, 20, 20);
check("destination too large", image(8, 8), $src, 3, 2, 0, 0, 10, 10, 20, 20);
$dst = image(16, 16);
imagesetclip($dst, 2, 3, 9, 12);
check("destination clipped", $dst, $src, 0, 0, 0, 0, 16, 16, 20, 20);
imagesetclip($src, 4, 0, 15, 17);
check("source clipped", image(16, 16), $src, 0, 0, 0, 0, 16, 16, 20, 20);
check("inside the clipped source", image(9, 9), $src, 0, 0, 4, 0, 9, 9, 12, 18);
check("one pixel too far left", image(9, 9), $src, 0, 0, 3, 0, 9, 9, 12, 18);
check("one pixel too far right", image(9, 9), $src, 0, 0, 4, 0, 9, 9, 13, 18);
check("one pixel too far down", image(9, 9), $src, 0, 0, 4, 0, 9, 9, 12, 19);
imagesetclip($src, 4, 2, 15, 17);
check("one pixel too far up", image(9, 9), $src, 0, 0, 4, 1, 9, 9, 12, 17);

$src = image(20, 20);
imagetruecolortopalette($src, false, 32);
imagecolortransparent($src, imagecolorat($src, 7, 7));
check("palette source", image(13, 9), $src, 0, 0, 0, 0, 13, 9, 20, 20);

/* Copying within one image is the same as copying from another one, unless the areas overlap. */
$one = image(30, 20, 1);
$two = imagecreatetruecolor(30, 20);
imagealphablending($two, false);
imagecopy($two, $one, 0, 0, 0, 0, 30, 20);
imagecopyresampled($two, $one, 20, 3, 0, 0, 10, 9, 19, 17);
imagecopyresampled($one, $one, 20, 3, 0, 0, 10, 9, 19, 17);
compare("same image", pixels($two), pixels($one), 0);

/* Pixels that were already written are read again. */
$im = image(12, 12);
$expected = pixels($im);
for ($y = 0; $y < 9; $y++) {
    for ($x = 0; $x < 10; $x++) {
        $expected[$y + 3][$x + 2] = $expected[$y][$x];
    }
}
imagecopyresampled($im, $im, 2, 3, 0, 0, 10, 9, 10, 9);
compare("same image, overlapping", $expected, pixels($im), 0);

/* Blending must be what imagesetpixel() does with the resampled colors. */
foreach ([IMG_EFFECT_REPLACE, IMG_EFFECT_ALPHABLEND, IMG_EFFECT_NORMAL, IMG_EFFECT_OVERLAY, IMG_EFFECT_MULTIPLY] as $effect) {
    foreach ([0, 1, 2] as $alpha) {
        $src = image(21, 17, $alpha);
        $dst = image(12, 11, 2 - $alpha);
        $expected = imagecreatetruecolor(12, 11);
        imagealphablending($expected, false);
        imagecopy($expected, $dst, 0, 0, 0, 0, 12, 11);
        $colors = image(12, 11);
        imagecopyresampled($colors, $src, 0, 0, 0, 0, 12, 11, 21, 17);
        imagelayereffect($expected, $effect);
        for ($y = 0; $y < 11; $y++) {
            for ($x = 0; $x < 12; $x++) {
                imagesetpixel($expected, $x, $y, imagecolorat($colors, $x, $y));
            }
        }
        imagelayereffect($dst, $effect);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, 12, 11, 21, 17);
        compare("effect $effect, alpha $alpha", pixels($expected), pixels($dst), 0);
    }
}
?>
--EXPECT--
opaque, smaller: ok
opaque, half: ok
opaque, slightly smaller: ok
opaque, same size: ok
opaque, larger: ok
opaque, wider and lower: ok
opaque, to one pixel: ok
opaque, from one pixel: ok
alpha, smaller: ok
alpha, half: ok
alpha, slightly smaller: ok
alpha, same size: ok
alpha, larger: ok
alpha, wider and lower: ok
alpha, to one pixel: ok
alpha, from one pixel: ok
some transparent, smaller: ok
some transparent, half: ok
some transparent, slightly smaller: ok
some transparent, same size: ok
some transparent, larger: ok
some transparent, wider and lower: ok
some transparent, to one pixel: ok
some transparent, from one pixel: ok
source area partly outside: ok
source area left and above: ok
source area all outside: ok
destination partly outside: ok
destination too large: ok
destination clipped: ok
source clipped: ok
inside the clipped source: ok
one pixel too far left: ok
one pixel too far right: ok
one pixel too far down: ok
one pixel too far up: ok
palette source: ok
same image: ok
same image, overlapping: ok
effect 0, alpha 0: ok
effect 0, alpha 1: ok
effect 0, alpha 2: ok
effect 1, alpha 0: ok
effect 1, alpha 1: ok
effect 1, alpha 2: ok
effect 2, alpha 0: ok
effect 2, alpha 1: ok
effect 2, alpha 2: ok
effect 3, alpha 0: ok
effect 3, alpha 1: ok
effect 3, alpha 2: ok
effect 4, alpha 0: ok
effect 4, alpha 1: ok
effect 4, alpha 2: ok
