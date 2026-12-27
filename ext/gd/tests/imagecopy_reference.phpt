--TEST--
imagecopy(): compare truecolor copies with copying pixel by pixel
--EXTENSIONS--
gd
--FILE--
<?php
mt_srand(42);

/* Returns two equal images. $kind: "opaque", "alpha" (every alpha value), "holes" (some fully
   transparent pixels) or "negative" (some negative values, which only a file can contain) */
function images(int $w, int $h, string $kind): array
{
    $file = __DIR__ . "/imagecopy_reference.gd";
    $data = pack("nnnCN", 0xfffe, $w, $h, 1, -1);
    for ($i = 0; $i < $w * $h; $i++) {
        $color = mt_rand(0, 0xffffff);
        $rare = mt_rand(0, 19) == 0;
        $data .= pack("N", match ($kind) {
            "opaque" => $color,
            "alpha" => mt_rand(0, 127) << 24 | $color,
            "holes" => $rare ? 127 << 24 | $color : $color,
            "negative" => $rare ? mt_rand(-9, -1) : $color,
        });
    }
    file_put_contents($file, $data);
    $images = [imagecreatefromgd($file), imagecreatefromgd($file)];
    unlink($file);
    foreach ($images as $im) {
        imagesetstyle($im, [0x123456, 0x654321]);
    }
    return $images;
}

function wrong_pixels(GdImage $a, GdImage $b): int
{
    $wrong = 0;
    foreach ([$a, $b] as $im) {
        imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
    }
    for ($y = 0; $y < imagesy($a); $y++) {
        for ($x = 0; $x < imagesx($a); $x++) {
            $wrong += imagecolorat($a, $x, $y) !== imagecolorat($b, $x, $y);
        }
    }
    return $wrong;
}

function check(string $name, array $dst, array $src, int $dx, int $dy, int $sx, int $sy, int $w, int $h): void
{
    [$result, $expected] = $dst;
    [$x1, $y1, $x2, $y2] = imagegetclip($src[1]);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if ($dx + $x < 0 || $dy + $y < 0 || $dx + $x >= imagesx($expected) || $dy + $y >= imagesy($expected)) {
                continue;
            }
            /* pixels outside of the source or its clipping rectangle are read as 0 */
            $inside = $sx + $x >= $x1 && $sx + $x <= $x2 && $sy + $y >= $y1 && $sy + $y <= $y2;
            $color = $inside ? imagecolorat($src[1], $sx + $x, $sy + $y) : 0;
            if ($color != imagecolortransparent($src[1])) {
                imagesetpixel($expected, $dx + $x, $dy + $y, $color);
            }
        }
    }
    imagecopy($result, $src[0], $dx, $dy, $sx, $sy, $w, $h);
    $wrong = wrong_pixels($result, $expected);
    echo $name, ": ", $wrong ? "$wrong wrong pixels" : "ok", "\n";
}

foreach ([[1, 1], [7, 3], [8, 2], [9, 2], [16, 1], [31, 9]] as [$w, $h]) {
    check("{$w}x$h", images($w, $h, "alpha"), images($w, $h, "opaque"), 0, 0, 0, 0, $w, $h);
}

$effects = ["replace", "alpha blend", "normal", "overlay", "multiply"];
foreach ($effects as $effect => $name) {
    foreach (["opaque", "alpha", "holes", "negative"] as $kind) {
        $dst = images(45, 17, "alpha");
        foreach ($dst as $im) {
            imagelayereffect($im, $effect);
        }
        check("$name, $kind", $dst, images(40, 15, $kind), 3, 1, 2, 1, 37, 13);
    }
}

/* the transparent color is not copied */
foreach (["opaque", "alpha"] as $kind) {
    $src = images(40, 15, $kind);
    foreach ($src as $im) {
        imagefilledrectangle($im, 11, 3, 11, 9, 0x123456);
        imagecolortransparent($im, 0x123456);
    }
    check("transparent color, $kind", images(45, 17, "opaque"), $src, 3, 1, 2, 1, 37, 13);
}

$sides = ["left" => [1, 0, 39, 14], "top" => [0, 1, 39, 14], "right" => [0, 0, 38, 14], "bottom" => [0, 0, 39, 13]];
foreach ($sides as $side => $clip) {
    foreach (["source", "destination"] as $i => $name) {
        $both = [images(40, 15, "opaque"), images(40, 15, "opaque")];
        foreach ($both[$i] as $im) {
            imagesetclip($im, ...$clip);
        }
        check("$name clipped, $side", $both[1], $both[0], 0, 0, 0, 0, 40, 15);
    }
}

$areas = [[-5, -3, 0, 0, 40, 15], [20, 9, 0, 0, 40, 15], [0, 0, -3, -2, 40, 15], [0, 0, 9, 5, 40, 15], [-9, 0, -9, 0, 60, 15]];
foreach ($areas as $area) {
    check("partly outside, " . implode(" ", $area), images(45, 17, "opaque"), images(40, 15, "opaque"), ...$area);
}

/* pixels written early are read again later */
foreach ([[1, 0], [9, 0], [0, 1], [-3, 0], [-1, -2]] as [$dx, $dy]) {
    $im = images(45, 17, "opaque");
    check("same image, moved by $dx $dy", $im, $im, 10 + $dx, 4 + $dy, 10, 4, 30, 9);
}

/* imagecrop() uses the same code */
[$src] = images(40, 15, "alpha");
$crop = imagecrop($src, ["x" => 3, "y" => 2, "width" => 29, "height" => 11]);
$expected = imagecreatetruecolor(29, 11);
imagealphablending($expected, false);
for ($y = 0; $y < 11; $y++) {
    for ($x = 0; $x < 29; $x++) {
        imagesetpixel($expected, $x, $y, imagecolorat($src, 3 + $x, 2 + $y));
    }
}
echo "crop: ", wrong_pixels($crop, $expected) ? "wrong pixels" : "ok", "\n";
?>
--CLEAN--
<?php
@unlink(__DIR__ . "/imagecopy_reference.gd");
?>
--EXPECT--
1x1: ok
7x3: ok
8x2: ok
9x2: ok
16x1: ok
31x9: ok
replace, opaque: ok
replace, alpha: ok
replace, holes: ok
replace, negative: ok
alpha blend, opaque: ok
alpha blend, alpha: ok
alpha blend, holes: ok
alpha blend, negative: ok
normal, opaque: ok
normal, alpha: ok
normal, holes: ok
normal, negative: ok
overlay, opaque: ok
overlay, alpha: ok
overlay, holes: ok
overlay, negative: ok
multiply, opaque: ok
multiply, alpha: ok
multiply, holes: ok
multiply, negative: ok
transparent color, opaque: ok
transparent color, alpha: ok
source clipped, left: ok
destination clipped, left: ok
source clipped, top: ok
destination clipped, top: ok
source clipped, right: ok
destination clipped, right: ok
source clipped, bottom: ok
destination clipped, bottom: ok
partly outside, -5 -3 0 0 40 15: ok
partly outside, 20 9 0 0 40 15: ok
partly outside, 0 0 -3 -2 40 15: ok
partly outside, 0 0 9 5 40 15: ok
partly outside, -9 0 -9 0 60 15: ok
same image, moved by 1 0: ok
same image, moved by 9 0: ok
same image, moved by 0 1: ok
same image, moved by -3 0: ok
same image, moved by -1 -2: ok
crop: ok
