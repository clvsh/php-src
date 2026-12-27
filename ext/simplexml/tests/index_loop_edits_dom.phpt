--TEST--
SimpleXML: reading a list by index between changes made through DOM
--EXTENSIONS--
simplexml
dom
--FILE--
<?php
/* Compares access by index with foreach. */
function check(string $what, SimpleXMLElement $x, ?string $ns = null, bool $isPrefix = false): void {
    $expected = $actual = [];
    foreach ($x->children($ns, $isPrefix)->item as $e) {
        $expected[] = (string) $e->attributes()['id'];
    }
    for ($i = 0; $i < count($x->children($ns, $isPrefix)->item); $i++) {
        $actual[] = (string) $x->children($ns, $isPrefix)->item[$i]->attributes()['id'];
    }
    /* The resulting namespaces depend on the libxml2 version. */
    echo $what, ': ', $ns === null ? count($expected) . ' ' : '', $expected === $actual ? 'ok' : 'WRONG', "\n";
}

function xml(string $tag = 'item'): string {
    $xml = '<r xmlns:p="urn:p" xmlns:q="urn:p">';
    for ($i = 0; $i < 30; $i++) {
        $xml .= "<$tag id='$i'><sub/></$tag>\n";
    }
    return $xml . '<list/></r>';
}

function element(DOMElement|Dom\Element $parent, string $id): DOMElement|Dom\Element {
    $e = $parent->ownerDocument->createElement('item');
    $e->setAttribute('id', $id);
    return $e;
}

function edits(SimpleXMLElement $x, callable $import, callable $newDocument): void {
    /* No document object exists while the changes are made. */
    $edit = function (string $what, callable $edit) use ($x, $import) {
        $x->item[25];
        count($x->item);
        $edit($import($x), $import($x->item[5]), $import($x->item[25]));
        check($what, $x);
    };
    $edit('removeChild()', fn($r, $a, $b) => $r->removeChild($a));
    $edit('remove() the last read one', fn($r, $a, $b) => $b->remove());
    $edit('appendChild()', fn($r, $a, $b) => $r->appendChild(element($r, 'append')));
    $edit('appendChild(), move', fn($r, $a, $b) => $r->appendChild($a));
    $edit('insertBefore()', fn($r, $a, $b) => $r->insertBefore(element($r, 'before'), $a));
    $edit('insertBefore(), move', fn($r, $a, $b) => $r->insertBefore($b, $a));
    $edit('replaceChild()', fn($r, $a, $b) => $r->replaceChild(element($r, 'replace'), $b));
    $edit('replaceWith()', fn($r, $a, $b) => $a->replaceWith(element($r, 'x'), 'text', element($r, 'y')));
    $edit('before()', fn($r, $a, $b) => $a->before(element($r, 'b')));
    $edit('after()', fn($r, $a, $b) => $b->after(element($r, 'a')));
    $edit('append()', fn($r, $a, $b) => $r->append(element($r, 'p1'), element($r, 'p2')));
    $edit('prepend()', fn($r, $a, $b) => $r->prepend(element($r, 'p3')));
    foreach (['BeforeBegin', 'AfterBegin', 'BeforeEnd', 'AfterEnd'] as $where) {
        $edit("insertAdjacentElement($where)", fn($r, $a, $b) => $a->insertAdjacentElement(
            $a instanceof DOMElement ? strtolower($where) : constant("Dom\\AdjacentPosition::$where"), $b));
    }
    $edit('fragment', function ($r, $a, $b) {
        $f = $r->ownerDocument->createDocumentFragment();
        $f->append(element($r, 'f1'), element($r, 'f2'));
        $r->insertBefore($f, $a);
    });
    $edit('normalize()', function ($r, $a, $b) {
        $a->before('x', 'y', '');
        $r->normalize();
    });
    $edit('adoptNode()', function ($r, $a, $b) use ($newDocument) {
        $d = $newDocument('<o/>');
        $d->documentElement->appendChild($d->adoptNode($a));
        $d->documentElement->appendChild($d->adoptNode($b));
    });
    $edit('adoptNode() into the same document', fn($r, $a, $b) => $r->ownerDocument->adoptNode($a));
    $edit('textContent', function ($r, $a, $b) {
        $r->textContent = '';
        for ($i = 0; $i < 25; $i++) {
            $r->appendChild(element($r, "t$i"));
        }
    });
    $x->list->item[20] ?? null;
}

echo "-- DOMDocument --\n";
edits(simplexml_load_string(xml()), 'dom_import_simplexml', function ($xml) {
    $d = new DOMDocument;
    $d->loadXML($xml);
    return $d;
});
echo "-- Dom\\XMLDocument --\n";
edits(simplexml_import_dom(Dom\XMLDocument::createFromString(xml())), 'Dom\import_simplexml', 'Dom\XMLDocument::createFromString');

echo "-- namespaces --\n";
$x = simplexml_load_string(xml('p:item'));
$read = function () use ($x) {
    $x->children('p', true)->item[25];
    $x->children('urn:p')->item[25];
};
$at = fn($i) => dom_import_simplexml($x->children('urn:p')->item[$i]);
$read(); $at(3)->prefix = 'q';
check('prefix', $x, 'p', true);
check('prefix', $x, 'urn:p');
$read(); $at(4)->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:q', 'urn:q');
check('new declaration', $x, 'p', true);
$read(); dom_import_simplexml($x)->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:p', 'urn:changed');
check('changed declaration', $x, 'p', true);
check('changed declaration', $x, 'urn:p');
check('changed declaration', $x, 'urn:changed');

/* Elements of another list join the list which was read last. */
function mixed(string $uri): SimpleXMLElement {
    $xml = "<r xmlns:p='urn:p' xmlns:q='$uri'><l xmlns:o='urn:o'>";
    for ($i = 0; $i < 30; $i++) {
        $xml .= "<q:item id='q$i'/><p:item id='p$i'/>";
    }
    return simplexml_load_string($xml . '</l></r>');
}
$x = mixed('urn:q');
$x->l->children('urn:p')->item[25];
dom_import_simplexml($x)->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:q', 'urn:p');
check('same namespace', $x->l, 'urn:p');
$x = mixed('urn:p');
$x->l->children('p', true)->item[25];
$l = dom_import_simplexml($x->l);
$l->setAttributeNode($l->ownerDocument->createAttributeNS('urn:other', 'o:a'));
check('setAttributeNode()', $x->l, 'p', true);
$x = mixed('urn:p');
$x->l->children('p', true)->item[25];
dom_import_simplexml($x->l)->setAttributeNS('urn:other', 'n:a', '1');
check('setAttributeNS()', $x->l, 'p', true);

echo "-- XInclude --\n";
$items = str_repeat('<item id="a"/>', 30);
$x = simplexml_load_string('<r xmlns:xi="http://www.w3.org/2001/XInclude"><xi:include href="does-not-exist.xml"><xi:fallback>' . $items . '</xi:fallback></xi:include></r>');
$e = dom_import_simplexml($x->children('xi', true)->include->fallback->children()->item[25]);
@$e->ownerDocument->xinclude();
unset($e);
check('xinclude()', $x);

echo "-- HTML --\n";
$d = Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><head>' . str_repeat('<meta name="a">', 20) . '</head><body>' . str_repeat('<p>a</p>', 20) . '</body></html>');
$x = simplexml_import_dom($d->documentElement);
var_dump(count($x->head->children()), $x->head->children()[18]->getName());
$d->title = 'new';
var_dump(count($x->head->children()), $x->head->children()[20]->getName());
var_dump(count($x->body->p), (string) $x->body->p[18]);
$body = $d->createElement('body');
$body->append(...array_map(function ($i) use ($d) { $p = $d->createElement('p'); $p->textContent = "b$i"; return $p; }, range(0, 17)));
$d->body = $body;
var_dump(count($x->body->p), (string) $x->body->p[17], isset($x->body->p[18]));

/* May add a meta element to the head. */
$d = new DOMDocument;
$d->loadHTML('<html><head>' . str_repeat('<link>', 30) . '</head><body></body></html>');
$x = simplexml_import_dom($d);
$x->head->children()[25];
$d->saveHTMLFile(__DIR__ . '/index_loop_edits_dom.html');
$names = [];
foreach ($x->head->children() as $e) {
    $names[] = $e->getName();
}
var_dump($x->head->children()[25]->getName() === $names[25], count($x->head->children()) === count($names), isset($x->head->children()[count($names)]));
?>
--CLEAN--
<?php
@unlink(__DIR__ . '/index_loop_edits_dom.html');
?>
--EXPECT--
-- DOMDocument --
removeChild(): 29 ok
remove() the last read one: 28 ok
appendChild(): 29 ok
appendChild(), move: 29 ok
insertBefore(): 30 ok
insertBefore(), move: 30 ok
replaceChild(): 30 ok
replaceWith(): 31 ok
before(): 32 ok
after(): 33 ok
append(): 35 ok
prepend(): 36 ok
insertAdjacentElement(BeforeBegin): 36 ok
insertAdjacentElement(AfterBegin): 35 ok
insertAdjacentElement(BeforeEnd): 34 ok
insertAdjacentElement(AfterEnd): 34 ok
fragment: 36 ok
normalize(): 36 ok
adoptNode(): 34 ok
adoptNode() into the same document: 33 ok
textContent: 25 ok
-- Dom\XMLDocument --
removeChild(): 29 ok
remove() the last read one: 28 ok
appendChild(): 29 ok
appendChild(), move: 29 ok
insertBefore(): 30 ok
insertBefore(), move: 30 ok
replaceChild(): 30 ok
replaceWith(): 31 ok
before(): 32 ok
after(): 33 ok
append(): 35 ok
prepend(): 36 ok
insertAdjacentElement(BeforeBegin): 36 ok
insertAdjacentElement(AfterBegin): 35 ok
insertAdjacentElement(BeforeEnd): 34 ok
insertAdjacentElement(AfterEnd): 34 ok
fragment: 36 ok
normalize(): 36 ok
adoptNode(): 34 ok
adoptNode() into the same document: 33 ok
textContent: 25 ok
-- namespaces --
prefix: ok
prefix: ok
new declaration: ok
changed declaration: ok
changed declaration: ok
changed declaration: ok
same namespace: ok
setAttributeNode(): ok
setAttributeNS(): ok
-- XInclude --
xinclude(): 30 ok
-- HTML --
int(20)
string(4) "meta"
int(21)
string(5) "title"
int(20)
string(1) "a"
int(18)
string(3) "b17"
bool(false)
bool(true)
bool(true)
bool(false)
