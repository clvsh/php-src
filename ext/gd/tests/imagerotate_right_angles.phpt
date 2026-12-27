--TEST--
imagerotate(): compare right angles with a pixel by pixel rotation
--EXTENSIONS--
gd
--FILE--
<?php
mt_srand(42);

function image(int $w, int $h, bool $alpha): GdImage
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            imagesetpixel($im, $x, $y, ($alpha ? mt_rand(0, 127) << 24 : 0) | mt_rand(0, 0xffffff));
        }
    }
    return $im;
}

function rotate(GdImage $im, int $angle): GdImage
{
    $w = imagesx($im);
    $h = imagesy($im);
    $rotated = $angle == 180 ? imagecreatetruecolor($w, $h) : imagecreatetruecolor($h, $w);
    imagealphablending($rotated, false);
    [$x1, $y1, $x2, $y2] = imagegetclip($im);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            /* pixels outside of the clipping rectangle are read as 0 */
            $c = $x < $x1 || $x > $x2 || $y < $y1 || $y > $y2 ? 0 : imagecolorat($im, $x, $y);
            if (!imageistruecolor($im)) {
                [$r, $g, $b, $a] = array_values(imagecolorsforindex($im, $c));
                $c = $a << 24 | $r << 16 | $g << 8 | $b;
            }
            match ($angle) {
                90 => imagesetpixel($rotated, $y, $w - 1 - $x, $c),
                180 => imagesetpixel($rotated, $w - 1 - $x, $h - 1 - $y, $c),
                270 => imagesetpixel($rotated, $h - 1 - $y, $x, $c),
            };
        }
    }
    imagealphablending($rotated, true);
    return $rotated;
}

function same(GdImage $a, GdImage $b): bool
{
    if (imagesx($a) != imagesx($b) || imagesy($a) != imagesy($b)) {
        return false;
    }
    for ($y = 0; $y < imagesy($a); $y++) {
        for ($x = 0; $x < imagesx($a); $x++) {
            if (imagecolorat($a, $x, $y) !== imagecolorat($b, $x, $y)) {
                return false;
            }
        }
    }
    return true;
}

function check(string $name, GdImage $im): void
{
    foreach ([90, 180, 270] as $angle) {
        $expected = rotate($im, $angle);
        foreach ([$angle, $angle - 360] as $degrees) {
            $rotated = imagerotate($im, $degrees, 0);
            if (!same($expected, $rotated)) {
                echo "$name, $degrees degrees: wrong pixels\n";
            }
            if (imagecolortransparent($im) !== imagecolortransparent($rotated)) {
                echo "$name, $degrees degrees: wrong transparent color\n";
            }
        }
        /* the result blends like any other new image */
        imagefilledrectangle($expected, 0, 0, 5, 5, 0x40123456);
        imagefilledrectangle($rotated, 0, 0, 5, 5, 0x40123456);
        if (!same($expected, $rotated)) {
            echo "$name, $degrees degrees: wrong blending\n";
        }
    }
    echo "$name: done\n";
}

foreach ([[1, 1], [2, 1], [1, 70], [70, 1], [31, 33], [32, 32], [33, 31], [64, 40], [65, 97]] as [$w, $h]) {
    check("{$w}x$h", image($w, $h, false));
}
check("alpha", image(45, 37, true));

$im = image(45, 37, true);
imagecolortransparent($im, imagecolorat($im, 40, 35));
check("transparent color", $im);

$im = image(45, 37, false);
imagetruecolortopalette($im, false, 32);
imagecolortransparent($im, imagecolorat($im, 40, 35));
check("palette", $im);

$im = image(45, 37, false);
foreach (["left" => [1, 0, 44, 36], "top" => [0, 1, 44, 36], "right" => [0, 0, 43, 36], "bottom" => [0, 0, 44, 35]] as $side => $clip) {
    imagesetclip($im, ...$clip);
    check("clipped $side", $im);
}

/* Files can contain negative pixels. Some of them mean something else to gdImageSetPixel(). */
$im = image(45, 37, false);
$file = __DIR__ . "/imagerotate_right_angles.gd";
imagegd($im, $file);
$data = file_get_contents($file);
foreach (range(-9, -1) as $i => $c) {
    $data = substr_replace($data, pack("N", $c), 11 + 4 * (45 * (4 * $i + 1) + 40 - 4 * $i), 4);
}
file_put_contents($file, $data);
$im = imagecreatefromgd($file);
var_dump(imagecolorat($im, 40, 1), imagecolorat($im, 8, 33));
check("negative pixels", $im);
?>
--CLEAN--
<?php
@unlink(__DIR__ . "/imagerotate_right_angles.gd");
?>
--EXPECT--
1x1: done
2x1: done
1x70: done
70x1: done
31x33: done
32x32: done
33x31: done
64x40: done
65x97: done
alpha: done
transparent color: done
palette: done
clipped left: done
clipped top: done
clipped right: done
clipped bottom: done
int(-9)
int(-1)
negative pixels: done
