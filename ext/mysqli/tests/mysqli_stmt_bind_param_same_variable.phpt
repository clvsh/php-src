--TEST--
mysqli_stmt_bind_param() - binding the same variable more than once
--EXTENSIONS--
mysqli
--SKIPIF--
<?php
require_once 'skipifconnectfailure.inc';
?>
--FILE--
<?php
require_once 'connect.inc';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$link = new my_mysqli($host, $user, $passwd, $db, $port, $socket);

function run(mysqli $link, string $label, string $types, array $vars, int $times = 1): void {
    $stmt = $link->prepare('SELECT ' . implode(', ', array_fill(0, count($vars), '?')));
    $stmt->bind_param($types, ...$vars);
    for ($i = 0; $i < $times; $i++) {
        $stmt->execute();
        echo $label, ': ', json_encode($stmt->get_result()->fetch_row()), "\n";
    }
    echo '  after: ', json_encode($vars), "\n";
}

$a = '12abc';
run($link, 'string, int', 'si', [&$a, &$a], 2);
$a = '12abc';
run($link, 'int, string', 'is', [&$a, &$a], 2);
$a = '12abc';
run($link, 'int, string, double, string', 'isds', [&$a, &$a, &$a, &$a], 2);

$a = 7;
run($link, 'long three times', 'sis', [&$a, &$a, &$a], 2);
$a = 1.5;
run($link, 'double three times', 'did', [&$a, &$a, &$a]);
$a = null;
run($link, 'null twice', 'is', [&$a, &$a]);

$a = '5x';
$b = 'q';
run($link, 'two interleaved', 'ssissi', [&$a, &$b, &$a, &$b, &$a, &$a]);

// Values that change between two executions
$stmt = $link->prepare('SELECT ?, ?, ?');
$stmt->bind_param('sis', $a, $b, $a);
foreach ([[1, 2], ['x', null], [null, '3'], [2.5, 4]] as [$a, $b]) {
    $stmt->execute();
    echo 'changed: ', json_encode($stmt->get_result()->fetch_row()), "\n";
}

// Long data
$a = 'not sent';
$stmt = $link->prepare('SELECT CONCAT(?), CONCAT(?), CONCAT(?)');
$stmt->bind_param('bsb', $a, $a, $a);
$stmt->send_long_data(0, 'long ');
$stmt->send_long_data(0, 'data');
$stmt->execute();
echo 'long data: ', json_encode($stmt->get_result()->fetch_row()), "\n";

// References in the array passed to execute()
$a = 5;
$stmt = $link->prepare('SELECT ?, ?, ?');
$stmt->execute([&$a, 6, &$a]);
echo 'execute(array): ', json_encode($stmt->get_result()->fetch_row()), ' ', json_encode($a), "\n";

// An exception during the conversion
class Fails {
    public function __toString(): string {
        throw new Exception('no string');
    }
}
$a = new Fails;
$b = 3;
$stmt = $link->prepare('SELECT ?, ?, ?, ?');
$stmt->bind_param('ssss', $b, $a, $b, $a);
try {
    $stmt->execute();
} catch (Exception $e) {
    echo $e->getMessage(), "\n";
}
$a = 'fine';
$stmt->bind_param('ssss', $b, $a, $b, $a);
$stmt->execute();
echo 'after the exception: ', json_encode($stmt->get_result()->fetch_row()), "\n";

// More parameters than fit in one word of a bitset, every variable is bound twice
$vars = $refs = [];
for ($i = 0; $i < 150; $i++) {
    $vars[$i] = $i;
}
for ($i = 0; $i < 300; $i++) {
    $refs[] = &$vars[$i % 150];
}
$stmt = $link->prepare('SELECT CONCAT_WS(",", ' . implode(', ', array_fill(0, 300, '?')) . ')');
$stmt->bind_param(str_repeat('s', 150) . str_repeat('i', 150), ...$refs);
$stmt->execute();
var_dump($stmt->get_result()->fetch_row()[0] === implode(',', [...range(0, 149), ...range(0, 149)]));
var_dump($vars === range(0, 149));
?>
--EXPECT--
string, int: ["12abc",12]
string, int: ["12abc",12]
  after: ["12abc","12abc"]
int, string: [12,"12abc"]
int, string: [12,"12abc"]
  after: ["12abc","12abc"]
int, string, double, string: [12,"12abc",12,"12abc"]
int, string, double, string: [12,"12abc",12,"12abc"]
  after: ["12abc","12abc","12abc","12abc"]
long three times: ["7",7,"7"]
long three times: ["7",7,"7"]
  after: [7,7,7]
double three times: [1.5,1,1.5]
  after: [1.5,1.5,1.5]
null twice: [null,null]
  after: [null,null]
two interleaved: ["5x","q",5,"q","5x",5]
  after: ["5x","q","5x","q","5x","5x"]
changed: ["1",2,"1"]
changed: ["x",null,"x"]
changed: [null,3,null]
changed: ["2.5",4,"2.5"]
long data: ["long data","not sent",""]
execute(array): ["5","6","5"] 5
no string
after the exception: ["3","fine","3","fine"]
bool(true)
bool(true)
