--TEST--
PDO PgSQL: a statement is prepared on the server from its second execution on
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

$prepared = $db->prepare(
    "SELECT count(*) FROM pg_prepared_statements WHERE statement LIKE '%first_execute%'",
    [PDO::ATTR_EMULATE_PREPARES => true]
);

function executeAndCount(PDOStatement $stmt, array $values, bool $close = false): void
{
    global $prepared;

    foreach ($values as $value) {
        try {
            $stmt->execute([$value]);
            $result = json_encode($stmt->fetchAll(PDO::FETCH_COLUMN));
            if ($close) {
                $stmt->closeCursor();
            }
        } catch (PDOException $e) {
            $result = $e->getCode();
        }
        $prepared->execute();
        echo $result, ', prepared: ', $prepared->fetchColumn(), "\n";
    }
}

echo "query():\n";
$stmt = $db->query('SELECT 1 /* first_execute */');
executeAndCount($stmt, []);
$prepared->execute();
echo json_encode($stmt->fetchAll(PDO::FETCH_COLUMN)), ', prepared: ', $prepared->fetchColumn(), "\n";

echo "prepare() and execute():\n";
$stmt = $db->prepare('SELECT ?::int /* first_execute */');
executeAndCount($stmt, [1, 2, 3]);
$stmt = null;
$prepared->execute();
echo 'freed, prepared: ', $prepared->fetchColumn(), "\n";

echo "with closeCursor():\n";
$stmt = $db->prepare('SELECT ?::int /* first_execute */');
executeAndCount($stmt, [1, 2, 3], true);

echo "failures before the first success:\n";
$stmt = $db->prepare('SELECT 10 / ?::int /* first_execute */');
executeAndCount($stmt, [0, 0, 5, 0, 2]);

echo "deallocated behind PDO's back:\n";
$stmt = $db->prepare('SELECT ?::int /* first_execute */');
executeAndCount($stmt, [1]);
$db->exec('DEALLOCATE ALL');
executeAndCount($stmt, [2]);
$db->exec('DEALLOCATE ALL');
executeAndCount($stmt, [3]);
?>
--EXPECT--
query():
[1], prepared: 0
prepare() and execute():
[1], prepared: 0
[2], prepared: 1
[3], prepared: 1
freed, prepared: 0
with closeCursor():
[1], prepared: 0
[2], prepared: 1
[3], prepared: 1
failures before the first success:
22012, prepared: 0
22012, prepared: 0
[2], prepared: 0
22012, prepared: 1
[5], prepared: 1
deallocated behind PDO's back:
[1], prepared: 0
[2], prepared: 1
26000, prepared: 0
