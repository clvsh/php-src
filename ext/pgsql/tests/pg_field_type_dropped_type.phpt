--TEST--
pg_field_type() with a type that was dropped after the query
--EXTENSIONS--
pgsql
--SKIPIF--
<?php include("inc/skipif.inc"); ?>
--FILE--
<?php
include('inc/config.inc');

$db = pg_connect($conn_str);

function result_with_type(PgSql\Connection $db, string $type): PgSql\Result {
    pg_query($db, "CREATE TYPE $type AS ENUM ('a')");
    return pg_query($db, "SELECT 1, 'a'::$type");
}

pg_query($db, 'BEGIN');

echo "Dropped before the first lookup:\n";
$result = result_with_type($db, 'pg_field_type_dropped1');
pg_query($db, 'DROP TYPE pg_field_type_dropped1');
var_dump(pg_field_type($result, 1));

echo "Dropped after the lookup of a built-in type:\n";
$result = result_with_type($db, 'pg_field_type_dropped2');
var_dump(pg_field_type($result, 0));
pg_query($db, 'DROP TYPE pg_field_type_dropped2');
var_dump(pg_field_type($result, 1));

echo "Dropped after its own lookup:\n";
$result = result_with_type($db, 'pg_field_type_dropped3');
var_dump(pg_field_type($result, 1));
pg_query($db, 'DROP TYPE pg_field_type_dropped3');
var_dump(pg_field_type($result, 1));

pg_query($db, 'ROLLBACK');
?>
--EXPECT--
Dropped before the first lookup:
string(0) ""
Dropped after the lookup of a built-in type:
string(4) "int4"
string(0) ""
Dropped after its own lookup:
string(22) "pg_field_type_dropped3"
string(22) "pg_field_type_dropped3"
