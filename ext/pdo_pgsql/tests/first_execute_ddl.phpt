--TEST--
PDO PgSQL: the columns of a result change between the first and the second execution
--EXTENSIONS--
pdo_pgsql
--SKIPIF--
<?php
require __DIR__ . '/config.inc';
require __DIR__ . '/../../../ext/pdo/tests/pdo_test.inc';
PDOTest::skip();
?>
--FILE--
<?php
require __DIR__ . '/../../../ext/pdo/tests/pdo_test.inc';

$db = PDOTest::test_factory(__DIR__ . '/common.phpt');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
$db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);

class Row
{
    public $a = 'default';
}

function test(string $title, string $ddl, ?Closure $check = null, int $case = PDO::CASE_NATURAL): void
{
    global $db;

    echo "-- $title\n";
    $db->exec('DROP TABLE IF EXISTS first_execute_ddl; CREATE TEMPORARY TABLE first_execute_ddl (a int, b varchar(5))');
    $db->exec("INSERT INTO first_execute_ddl VALUES (1, 'x')");

    $db->setAttribute(PDO::ATTR_CASE, $case);
    $stmt = $db->prepare('SELECT * FROM first_execute_ddl');
    $stmt->execute();
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC)), "\n";

    $db->exec($ddl);
    $stmt->execute();

    /* before the first fetch */
    for ($i = 0; $i < $stmt->columnCount(); $i++) {
        $meta = $stmt->getColumnMeta($i);
        echo "$meta[name] $meta[native_type] $meta[len] $meta[precision]\n";
    }
    if ($check) {
        $check($stmt);
    } else {
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC)), "\n";
    }
    $db->setAttribute(PDO::ATTR_CASE, PDO::CASE_NATURAL);
}

test('nothing', 'SELECT 1');
test('more columns', "ALTER TABLE first_execute_ddl ADD c text DEFAULT 'new', ADD d bool DEFAULT true");
test('fewer columns', 'ALTER TABLE first_execute_ddl DROP a');
test('no columns', 'ALTER TABLE first_execute_ddl DROP a, DROP b', function (PDOStatement $stmt) {
    var_dump($stmt->columnCount(), $stmt->rowCount());
});
test('other type', "ALTER TABLE first_execute_ddl ALTER a TYPE text USING 'one'");
test('other length', 'ALTER TABLE first_execute_ddl ALTER b TYPE varchar(50)');
test('other name', 'ALTER TABLE first_execute_ddl RENAME a TO "A"');
test('other name, but not in the requested case', 'ALTER TABLE first_execute_ddl RENAME a TO "A"', null, PDO::CASE_UPPER);
test('bound column moves', 'ALTER TABLE first_execute_ddl DROP a, ADD a int DEFAULT 7', function (PDOStatement $stmt) {
    $stmt->bindColumn('a', $a);
    $stmt->fetch(PDO::FETCH_BOUND);
    var_dump($a);
});
test('FETCH_CLASS', 'ALTER TABLE first_execute_ddl DROP a, DROP b, ADD c int DEFAULT 7', function (PDOStatement $stmt) {
    set_error_handler(fn($no, $message) => print("$message\n"));
    var_dump($stmt->fetchObject(Row::class));
    restore_error_handler();
});

echo "-- column bound by name before the change\n";
$db->exec('CREATE TEMPORARY TABLE first_execute_bound (a int, b int); INSERT INTO first_execute_bound VALUES (1, 2)');
$stmt = $db->prepare('SELECT * FROM first_execute_bound');
$stmt->execute();
$stmt->bindColumn('b', $b);
$stmt->fetch(PDO::FETCH_BOUND);
var_dump($b);
$db->exec('ALTER TABLE first_execute_bound DROP a');
$stmt->execute();
$stmt->fetch(PDO::FETCH_BOUND);
var_dump($b);

echo "-- ambiguous names stay bound to the same column\n";
$stmt = $db->prepare('SELECT 1 AS a, 2 AS a');
for ($i = 0; $i < 3; $i++) {
    $stmt->execute();
    if ($i == 0) {
        $stmt->bindColumn('a', $ambiguous);
    }
    $stmt->fetch(PDO::FETCH_BOUND);
    var_dump($ambiguous);
}

echo "-- after the second execution\n";
$db->exec('CREATE TEMPORARY TABLE first_execute_late (a int); INSERT INTO first_execute_late VALUES (1)');
$stmt = $db->prepare('SELECT * FROM first_execute_late');
$stmt->execute();
$stmt->execute();
$db->exec('ALTER TABLE first_execute_late ADD b int');
try {
    $stmt->execute();
} catch (PDOException $e) {
    echo $e->getCode(), "\n";
}
?>
--EXPECTF--
-- nothing
[{"a":1,"b":"x"}]
a int4 4 -1
b varchar -1 9
[{"a":1,"b":"x"}]
-- more columns
[{"a":1,"b":"x"}]
a int4 4 -1
b varchar -1 9
c text -1 -1
d bool 1 -1
[{"a":1,"b":"x","c":"new","d":true}]
-- fewer columns
[{"a":1,"b":"x"}]
b varchar -1 9
[{"b":"x"}]
-- no columns
[{"a":1,"b":"x"}]
int(0)
int(1)
-- other type
[{"a":1,"b":"x"}]
a text -1 -1
b varchar -1 9
[{"a":"one","b":"x"}]
-- other length
[{"a":1,"b":"x"}]
a int4 4 -1
b varchar -1 54
[{"a":1,"b":"x"}]
-- other name
[{"a":1,"b":"x"}]
A int4 4 -1
b varchar -1 9
[{"A":1,"b":"x"}]
-- other name, but not in the requested case
[{"A":1,"B":"x"}]
A int4 4 -1
B varchar -1 9
[{"A":1,"B":"x"}]
-- bound column moves
[{"a":1,"b":"x"}]
b varchar -1 9
a int4 4 -1
string(1) "7"
-- FETCH_CLASS
[{"a":1,"b":"x"}]
c int4 4 -1
Creation of dynamic property Row::$c is deprecated
object(Row)#%d (2) {
  ["a"]=>
  string(7) "default"
  ["c"]=>
  int(7)
}
-- column bound by name before the change
string(1) "2"
string(1) "2"
-- ambiguous names stay bound to the same column
string(1) "1"
string(1) "1"
string(1) "1"
-- after the second execution
0A000
