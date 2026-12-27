--TEST--
SimpleXML: reading several lists by index, and the lifetime of their elements
--EXTENSIONS--
simplexml
dom
--FILE--
<?php
$xml = '<r xmlns:p="urn:p" xmlns:q="urn:p">';
for ($i = 0; $i < 25; $i++) {
    $xml .= "<row id='$i' a='1' b='2'>";
    for ($j = 0; $j < 20; $j++) {
        $xml .= "<c>$i.$j</c><p:c>p$i.$j</p:c>";
    }
    $xml .= "</row><q:row/><x>x$i</x>";
}
$xml .= '</r>';
$x = simplexml_load_string($xml);

echo "-- nested loops --\n";
$n = $wrong = 0;
for ($i = 0; $i < count($x->row); $i++) {
    for ($j = 0; $j < count($x->row[$i]->c); $j++) {
        $n++;
        $wrong += (string) $x->row[$i]->c[$j] !== "$i.$j";
        $wrong += (string) $x->row[$i]->children('p', true)->c[$j] !== "p$i.$j";
        $wrong += (string) $x->x[$i] !== "x$i";
    }
}
var_dump($n, $wrong);

echo "-- the same loop twice, and in the other direction --\n";
for ($i = 0, $k = count($x->row) - 1; $k >= 0; $i++, $k--) {
    $wrong += (string) $x->row[$i]['id'] !== "$i";
    $wrong += (string) $x->row[$k]['id'] !== "$k";
    $wrong += $i > 0 && (string) $x->row[$i - 1]['id'] !== (string) ($i - 1);
}
var_dump($wrong);

echo "-- lists which only differ in the filter --\n";
var_dump(count($x->row), count($x->children()), count($x), count($x->children('p', true)), count($x->children('q', true)), count($x->children('urn:p')), count($x->nope));
var_dump($x->children()[41]->getName(), $x->row[20]->getName(), (string) $x->x[20], isset($x->row[25]), isset($x->x[24]), isset($x->children()[50]));
var_dump($x->children('q', true)[20]->getName(), $x->children('urn:p')->row[20]->getName(), isset($x->children('p', true)[20]));

echo "-- attributes --\n";
$attributes = '';
for ($i = 0; $i < 20; $i++) {
    $attributes .= " a$i='$i'";
}
$a = simplexml_load_string("<r$attributes>" . str_repeat('<a18/>', 20) . '</r>');
var_dump(count($a->a18), count($a->attributes()), (string) $a->attributes()[18], (string) $a->attributes()->a18, $a->a18[18]->getName(), count($a->attributes()));

echo "-- the elements outlive the root object --\n";
$row = $x->row[20];
count($x->row);
unset($x);
gc_collect_cycles();
var_dump((string) $row->c[18], (string) $row->c[19], count($row->c));
$dom = dom_import_simplexml($row);
unset($row);
var_dump($dom->getAttribute('id'), $dom->parentNode->nodeName);
unset($dom);

echo "-- copies are freed without a change of the document --\n";
$x = simplexml_load_string('<r><l>' . str_repeat('<i>a</i>', 20) . '</l><l>' . str_repeat('<i>b</i>', 30) . '</l><l>' . str_repeat('<i>c</i>', 18) . '</l></r>');
for ($k = 0; $k < 3; $k++) {
    foreach ([0, 1, 2] as $l) {
        $copy = clone $x->l[$l];
        echo count($copy->i), $copy->i[17], $copy->i[16], isset($copy->i[18]) ? '+' : '-', ' ';
        unset($copy);
    }
}
echo "\n";
$copy = clone $x->l[1];
$i = dom_import_simplexml($copy->i[18]);
$text = $i->firstChild;
unset($i);
count($copy->i);
unset($copy);
var_dump($text->parentNode);

echo "-- subclass with count() --\n";
class Counted extends SimpleXMLElement {
    public function count(): int {
        return parent::count() + 1000;
    }
}
$x = simplexml_load_string('<r>' . str_repeat('<i>a</i>', 20) . '</r>', Counted::class);
var_dump(count($x->i), (string) $x->i[19], count($x->i), isset($x->i[20]));
?>
--EXPECT--
-- nested loops --
int(500)
int(0)
-- the same loop twice, and in the other direction --
int(0)
-- lists which only differ in the filter --
int(25)
int(50)
int(50)
int(0)
int(25)
int(25)
int(0)
string(1) "x"
string(3) "row"
string(3) "x20"
bool(false)
bool(true)
bool(false)
string(3) "row"
string(3) "row"
bool(false)
-- attributes --
int(20)
int(20)
string(2) "18"
string(2) "18"
string(3) "a18"
int(20)
-- the elements outlive the root object --
string(5) "20.18"
string(5) "20.19"
int(20)
string(2) "20"
string(1) "r"
-- copies are freed without a change of the document --
20aa+ 30bb+ 18cc- 20aa+ 30bb+ 18cc- 20aa+ 30bb+ 18cc- 
NULL
-- subclass with count() --
int(1020)
string(1) "a"
int(1020)
bool(false)
