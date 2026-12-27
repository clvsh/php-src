--TEST--
SplDoublyLinkedList: access by offset finds the right element after every kind of change
--FILE--
<?php

/* The list remembers the element that was last accessed by offset. Only the first access after a change can
 * show that it was not updated, so every combination of last access, change and next access gets its own list. */

class CallOnDestruct
{
    public function __construct(private Closure $callback) {}
    public function __destruct()
    {
        ($this->callback)();
    }
}

foreach ([SplDoublyLinkedList::class, SplQueue::class, SplStack::class] as $class) {
    // $model has the same elements from the bottom to the top. The offsets of an SplStack count from the top.
    $index = fn(array $model, int $offset) => $class === SplStack::class ? count($model) - 1 - $offset : $offset;

    $changes = [
        'nothing' => function ($list, &$model) {},
        'push' => function ($list, &$model) {
            $list->push(100);
            $model[] = 100;
        },
        'unshift' => function ($list, &$model) {
            $list->unshift(100);
            array_unshift($model, 100);
        },
        'pop' => function ($list, &$model) {
            $list->pop();
            array_pop($model);
        },
        'shift' => function ($list, &$model) {
            $list->shift();
            array_shift($model);
        },
        'pop and push' => function ($list, &$model) use (&$other) {
            $other = new SplQueue; // gets the memory of the removed elements
            for ($i = 0; $i < 4; $i++) {
                $list->pop();
                array_pop($model);
                $other->push(200 + $i);
            }
            for ($i = 0; $i < 8; $i++) {
                $list->push(100 + $i);
                $model[] = 100 + $i;
            }
        },
        'offsetUnset' => function ($list, &$model) use ($index) {
            unset($list[5]);
            array_splice($model, $index($model, 5), 1);
        },
        'offsetUnset of the last offset' => function ($list, &$model) use ($index) {
            unset($list[11]);
            array_splice($model, $index($model, 11), 1);
        },
        'offsetSet' => function ($list, &$model) use ($index) {
            $list[5] = 100;
            $model[$index($model, 5)] = 100;
        },
        'add' => function ($list, &$model) use ($index) {
            $list->add(5, 100);
            array_splice($model, $index($model, 5), 0, [100]);
        },
        'add after the last offset' => function ($list, &$model) {
            $list->add(12, 100);
            $model[] = 100;
        },
        'unserialize' => function ($list, &$model) {
            $new = new SplQueue;
            for ($i = 0; $i < 9; $i++) {
                $new->push(100 + $i);
            }
            $mode = $list->getIteratorMode();
            $list->unserialize(preg_replace('/^i:\d+/', "i:$mode", $new->serialize()));
            $model = range(100, 108);
        },
        'foreach that deletes' => function ($list, &$model) use ($class) {
            $mode = $list->getIteratorMode();
            $list->setIteratorMode($mode | SplDoublyLinkedList::IT_MODE_DELETE);
            foreach ($list as $value) {
                // The current element is deleted when foreach moves on
                if (count($list) === 8) {
                    break;
                }
                $class === SplStack::class ? array_pop($model) : array_shift($model);
                $list[4];
            }
            $list->setIteratorMode($mode);
        },
        'offsetUnset with a destructor' => function ($list, &$model) use ($index) {
            $list[5] = new CallOnDestruct(function () use ($list) {
                unset($list[5]);
                $list->push(100);
            });
            unset($list[5]);
            array_splice($model, $index($model, 5), 1);
            array_splice($model, $index($model, 5), 1);
            $model[] = 100;
        },
        'offsetSet with a destructor' => function ($list, &$model) use ($index) {
            $list[5] = new CallOnDestruct(function () use ($list) {
                unset($list[5]);
                $list->add(4, 100);
            });
            $list[5] = 101;
            array_splice($model, $index($model, 5), 1);
            array_splice($model, $index($model, 4), 0, [100]);
        },
        'pop with a destructor' => function ($list, &$model) use ($index) {
            $list->push(new CallOnDestruct(function () use ($list) {
                $list[6];
                $list->shift();
            }));
            $list->pop();
            array_shift($model);
        },
    ];

    foreach ($changes as $name => $change) {
        $wrong = 0;
        for ($last = 0; $last < 12; $last++) {
            for ($next = 0; ; $next++) {
                $list = new $class;
                $model = range(0, 11);
                foreach ($model as $value) {
                    $list->push($value);
                }
                $list[$last];
                $change($list, $model);
                if (count($list) !== count($model)) {
                    $wrong++;
                }
                if ($next >= count($model)) {
                    break;
                }
                // The access itself, and one that starts from it
                $second = ($next + 2) % count($model);
                if ($list[$next] !== $model[$index($model, $next)] || $list[$second] !== $model[$index($model, $second)]) {
                    $wrong++;
                }
            }
        }
        if ($wrong) {
            echo "$class, $name: $wrong wrong results\n";
        }
    }
}

echo "done\n";

?>
--EXPECT--
done
