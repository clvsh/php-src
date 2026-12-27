--TEST--
Stacks of finished fibers are reused
--FILE--
<?php

function run(int $live, int $rounds): int
{
    $sum = 0;
    for ($i = 0; $i < $rounds; $i++) {
        $fibers = [];
        for ($j = 0; $j < $live; $j++) {
            $fibers[] = $fiber = new Fiber(function (int $x): int {
                $local = range(1, 10);
                $y = Fiber::suspend($x);
                return array_sum($local) + $y;
            });
            $sum += $fiber->start($j);
        }
        foreach ($fibers as $j => $fiber) {
            $fiber->resume($j);
            $sum += $fiber->getReturn();
        }
    }
    return $sum;
}

function nest(int $depth): string
{
    if ($depth === 0) {
        return "bottom";
    }
    $fiber = new Fiber(nest(...));
    $fiber->start($depth - 1);
    return $fiber->getReturn();
}

echo "One, some and more live fibers than are kept:\n";
var_dump(run(1, 100), run(10, 10), run(40, 3), run(5, 3));

echo "Nested, destroyed and throwing fibers:\n";
for ($i = 0; $i < 2; $i++) {
    echo nest(10), "\n";

    $fiber = new Fiber(function (): void {
        try {
            Fiber::suspend();
        } finally {
            echo "destroyed\n";
        }
    });
    $fiber->start();
    unset($fiber);

    try {
        (new Fiber(fn() => throw new Exception("thrown")))->start();
    } catch (Exception $e) {
        echo $e->getMessage(), "\n";
    }
}

echo "Different stack sizes:\n";
foreach (["1M", "2M", "1M"] as $size) {
    ini_set("fiber.stack_size", $size);
    var_dump(run(5, 2));
}
$fiber = new Fiber(function (): void {
    ini_set("fiber.stack_size", "2M");
    var_dump(run(5, 2));
});
$fiber->start();
var_dump(run(5, 2));

$fiber = new Fiber(function (): void {
    try {
        Fiber::suspend();
    } finally {
        (new Fiber(function (): void {
            echo "started during shutdown\n";
        }))->start();
    }
});
$fiber->start();

echo "Done\n";

?>
--EXPECT--
One, some and more live fibers than are kept:
int(5500)
int(6400)
int(11280)
int(885)
Nested, destroyed and throwing fibers:
bottom
destroyed
thrown
bottom
destroyed
thrown
Different stack sizes:
int(590)
int(590)
int(590)
int(590)
int(590)
Done
started during shutdown
