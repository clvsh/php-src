--TEST--
PDO PgSQL: a failed COPY doesn't keep the connection busy after its statement is freed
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

$db->exec('CREATE TEMPORARY TABLE first_execute_copy (a int); INSERT INTO first_execute_copy VALUES (1), (2)');

foreach (['TO STDOUT', 'FROM STDIN'] as $direction) {
    foreach ([1, 2] as $executions) {
        $stmt = $db->prepare("COPY first_execute_copy $direction");
        for ($i = 0; $i < $executions; $i++) {
            try {
                $stmt->execute();
            } catch (PDOException $e) {
                echo $e->getCode(), "\n";
            }
        }
        unset($stmt, $e);

        var_dump($db->inTransaction());
        $db->beginTransaction();
        echo $db->query('SELECT count(*) FROM first_execute_copy')->fetchColumn(), " rows\n";
        $db->commit();
    }
}

echo "in a transaction:\n";
$db->beginTransaction();
$db->exec('INSERT INTO first_execute_copy SELECT generate_series(3, 100000)');
try {
    $db->query('COPY first_execute_copy TO STDOUT');
} catch (PDOException $e) {
    echo $e->getCode(), "\n";
}
unset($e);
echo $db->query('SELECT count(*) FROM first_execute_copy')->fetchColumn(), " rows\n";
$db->commit();
?>
--EXPECT--
HY000
bool(false)
2 rows
HY000
HY000
bool(false)
2 rows
HY000
bool(false)
2 rows
HY000
HY000
bool(false)
2 rows
in a transaction:
HY000
100000 rows
