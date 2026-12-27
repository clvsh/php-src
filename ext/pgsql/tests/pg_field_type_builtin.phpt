--TEST--
pg_field_type() with built-in and user-defined types
--EXTENSIONS--
pgsql
--SKIPIF--
<?php include("inc/skipif.inc"); ?>
--FILE--
<?php
include('inc/config.inc');

$db = pg_connect($conn_str);

function types(PgSql\Result $result): string {
    $types = [];
    for ($i = 0; $i < pg_num_fields($result); $i++) {
        $types[] = pg_field_type($result, $i);
    }
    return implode(', ', $types);
}

// No query is needed for a built-in type, so this works in a failed transaction
$result = pg_query($db, "SELECT 1, 'a'::text");
pg_query($db, 'BEGIN');
@pg_query($db, 'SELECT 1/0');
echo types($result), "\n";
pg_query($db, 'ROLLBACK');

// Every name that is known without a query must be the one the server uses
$oids = '16, 17, 18, 19, 20, 21, 23, 25, 26, 114, 142, 600, 650, 700, 701, 790, 829, 869, 1042, 1043, '
    . '1082, 1083, 1114, 1184, 1186, 1266, 1560, 1562, 1700, 2205, 2950, 3614, 3615, 3802';
$rows = pg_fetch_all(pg_query($db, "SELECT typname, format_type(oid, NULL) AS sql_name FROM pg_type WHERE oid IN ($oids)"));
foreach ($rows as $row) {
    $type = pg_field_type(pg_query($db, "SELECT NULL::{$row['sql_name']}"), 0);
    if ($type !== $row['typname']) {
        echo "Expected {$row['typname']}, got $type\n";
    }
}

// Other types are looked up on the server, after built-in ones are cached already
pg_query($db, 'BEGIN');
pg_query($db, "CREATE TYPE pg_field_type_enum AS ENUM ('a')");
pg_query($db, 'CREATE DOMAIN pg_field_type_domain AS int');
$result = pg_query($db, "SELECT 1, 'a'::pg_field_type_enum, 1::pg_field_type_domain, ARRAY[1], ARRAY['a'::pg_field_type_enum], 'a'::text");
echo types($result), "\n";
echo types($result), "\n";
pg_query($db, 'ROLLBACK');
?>
--EXPECT--
int4, text
int4, pg_field_type_enum, int4, _int4, _pg_field_type_enum, text
int4, pg_field_type_enum, int4, _int4, _pg_field_type_enum, text
