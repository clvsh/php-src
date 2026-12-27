--TEST--
Time zone abbreviation lookup: "Z", military letters, and every abbreviation in the table
--FILE--
<?php
date_default_timezone_set('America/New_York');

function show(string $s) {
    try {
        $d = new DateTimeImmutable($s);
        echo str_pad($s, 28), $d->format('Y-m-d H:i:s.v T e P p U'), ' type ', ((array) $d)['timezone_type'], "\n";
    } catch (DateMalformedStringException $e) {
        echo $e->getMessage(), "\n";
    }
}

echo "-- Z --\n";
show('2024-05-06T07:08:09Z');
show('2024-05-06T07:08:09z');
show('2024-05-06T07:08:09.123Z');
show('2024-05-06 07:08:09 (Z)');
show('2024-05-06T07:08:09Zz');
show('2024-05-06T07:08:09Zulu');
echo serialize(DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sP', '2024-05-06T07:08:09Z')), "\n";
var_dump(date_parse('2024-05-06T07:08:09Z') === date_parse('2024-05-06T07:08:09z'));
var_dump(timezone_name_from_abbr('Z'), timezone_name_from_abbr('Z', 3600, 0));
var_dump((new DateTimeZone('z'))->getName());

echo "-- Letters --\n";
foreach (range('A', 'Z') as $letter) {
    $upper = date_parse("2024-05-06 07:08:09 $letter");
    $lower = date_parse('2024-05-06 07:08:09 ' . strtolower($letter));
    echo $letter, ' ', $upper['zone'] ?? 'not found', $upper == $lower ? '' : ' MISMATCH', "\n";
}

echo "-- Whole table --\n";
foreach (timezone_abbreviations_list() as $abbr => $rows) {
    if ($abbr === 'utc' || $abbr === 'gmt') {
        /* Always reported as "UTC" */
        $rows = [['offset' => 0, 'timezone_id' => 'UTC']];
    }
    foreach ([$abbr, strtoupper($abbr), ucfirst($abbr)] as $word) {
        /* The first row wins, or the first one with the given offset */
        $expected = [-1 => $rows[0]['timezone_id'] ?? false];
        foreach ($rows as $row) {
            $expected[$row['offset']] ??= $row['timezone_id'] ?? false;
        }
        foreach ($expected as $offset => $id) {
            if (timezone_name_from_abbr($word, $offset) !== $id) {
                echo "$word, $offset: expected ", var_export($id, true), "\n";
            }
        }
    }
}
echo "Done\n";

echo "-- Not in the table --\n";
foreach (['', 'j', 'zz', 'zzz', "\xDAst", "\xFA", '[', '{', '0'] as $word) {
    var_dump(timezone_name_from_abbr($word));
}
var_dump(timezone_name_from_abbr('zz', 3600, 0));
?>
--EXPECT--
-- Z --
2024-05-06T07:08:09Z        2024-05-06 07:08:09.000 Z Z +00:00 Z 1714979289 type 2
2024-05-06T07:08:09z        2024-05-06 07:08:09.000 Z Z +00:00 Z 1714979289 type 2
2024-05-06T07:08:09.123Z    2024-05-06 07:08:09.123 Z Z +00:00 Z 1714979289 type 2
2024-05-06 07:08:09 (Z)     2024-05-06 07:08:09.000 Z Z +00:00 Z 1714979289 type 2
Failed to parse time string (2024-05-06T07:08:09Zz) at position 19 (Z): The timezone could not be found in the database
2024-05-06T07:08:09Zulu     2024-05-06 07:08:09.000 UTC Zulu +00:00 Z 1714979289 type 3
O:17:"DateTimeImmutable":3:{s:4:"date";s:26:"2024-05-06 07:08:09.000000";s:13:"timezone_type";i:2;s:8:"timezone";s:1:"Z";}
bool(true)
bool(false)
bool(false)
string(1) "Z"
-- Letters --
A 3600
B 7200
C 10800
D 14400
E 18000
F 21600
G 25200
H 28800
I 32400
J not found
K 36000
L 39600
M 43200
N -3600
O -7200
P -10800
Q -14400
R -18000
S -21600
T -25200
U -28800
V -32400
W -36000
X -39600
Y -43200
Z 0
-- Whole table --
Done
-- Not in the table --
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
string(12) "Europe/Paris"
