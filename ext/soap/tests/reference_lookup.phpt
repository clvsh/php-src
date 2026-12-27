--TEST--
SOAP references are resolved to the first element with the id, however many there are
--EXTENSIONS--
soap
--FILE--
<?php
class TestSoapClient extends SoapClient {
    public string $response;

    public function __doRequest(string $request, string $location, string $action, int $version, bool $oneWay = false, ?string $uriParserClass = null): ?string {
        return $this->response;
    }
}

/* {id} and {ref} are the attributes that the SOAP version uses, {other} is the id of the other version. */
function envelope(int $version, string $header, string $function, string $targets): string {
    [$env, $enc, $attributes] = $version === SOAP_1_1
        ? ['http://schemas.xmlsoap.org/soap/envelope/', 'http://schemas.xmlsoap.org/soap/encoding/', ['{id}' => 'id', '{ref}' => 'href', '{other}' => 'x:id']]
        : ['http://www.w3.org/2003/05/soap-envelope', 'http://www.w3.org/2003/05/soap-encoding', ['{id}' => 'e:id', '{ref}' => 'e:ref', '{other}' => 'id']];

    return strtr("<s:Envelope xmlns:s=\"$env\" xmlns:e=\"$enc\" xmlns:x=\"http://www.w3.org/2003/05/soap-encoding\"><s:Header>$header</s:Header>"
        . "<s:Body><test>$function</test>$targets</s:Body></s:Envelope>", $attributes);
}

$cases = [
    'forwards and backwards' => ['<v {ref}="#c"/><v {ref}="#a"/><v {ref}="#b"/><v {ref}="#a"/>', '<m {id}="a">A</m><m {id}="b">B</m><m {id}="c">C</m>'],
    'nested' => ['<v {ref}="#a"/>', '<m {id}="c">C</m><m {id}="b"><w {ref}="#c"/></m><m {id}="a"><w {ref}="#b"/></m>'],
    'cyclic' => ['<v {ref}="#a"/>', '<m {id}="a"><w {ref}="#b"/></m><m {id}="b"><w {ref}="#a"/></m>'],
    'duplicate' => ['<v {ref}="#b"/><v {ref}="#a"/>', '<m {id}="a">first</m><m {id}="a">second</m><m {id}="b">B</m>'],
    'duplicate in the element' => ['<v {ref}="#a"/>', '<m {id}="a"><w {id}="a">inner</w></m>'],
    'duplicate deeper but earlier' => ['<v {ref}="#a"/>', '<m><w {id}="a">inner</w></m><m {id}="a">outer</m>'],
    'other kind of id' => ['<v {ref}="#b"/><v {ref}="#a"/>', '<m {other}="a">wrong</m><m {id}="a">right</m><m {id}="b" {other}="a">B</m>'],
    'only the other kind of id' => ['<v {ref}="#a"/>', '<m {other}="a">wrong</m>'],
    'missing' => ['<v {ref}="#b"/><v {ref}="#a"/>', '<m {id}="b">B</m><m {id}="aa">AA</m>'],
    'empty' => ['<v {ref}="#"/>', '<m {id}="a">A</m><m {id}="">empty</m>'],
    'numeric' => ['<v {ref}="#01"/><v {ref}="#1"/>', '<m {id}="1">1</m><m {id}="01">01</m>'],
    'entities' => ['<v {ref}="#a&amp;b"/><v {ref}="#&#97;"/>', '<m {id}="a">A</m><m {id}="&#x61;&#38;b">AB</m>'],
    'whitespace' => ["<v {ref}=\"# a\tb \"/><v {ref}=\"#a\"/>", "<m {id}=\" a\nb \">spaces</m><m {id}=\"a\">A</m>"],
];

/* More references and ids, in front of those that are tested */
$manyRefs = $manyIds = '';
for ($i = 0; $i < 50; $i++) {
    $manyRefs .= '<many {ref}="#many' . (49 - $i) . '"/>';
    $manyIds .= "<m {id}=\"many$i\">$i</m>";
}

function test(...$args) {
    $GLOBALS['decoded']['parameters'] = $args;
}

function head(...$args) {
    $GLOBALS['decoded']['header'] = $args;
}

$server = new SoapServer(null, ['uri' => 'urn:test']);
$server->addFunction(['test', 'head']);

foreach ([SOAP_1_1, SOAP_1_2] as $version) {
    echo $version === SOAP_1_1 ? "SOAP 1.1\n" : "SOAP 1.2\n";
    $client = new TestSoapClient(null, ['location' => 'test://', 'uri' => 'urn:test', 'soap_version' => $version]);

    foreach ($cases as $name => [$refs, $targets]) {
        $results = [];
        foreach (['<many>none</many>' => '', $manyRefs => $manyIds] as $moreRefs => $moreIds) {
            $client->response = envelope($version, '', $moreRefs . $refs, $moreIds . $targets);
            try {
                $result = $client->test();
                if ($moreIds && $result['many'] !== array_map(strval(...), range(49, 0))) {
                    echo "Wrong values for the other references\n";
                }
                $results[] = json_encode($result['v'], JSON_PARTIAL_OUTPUT_ON_ERROR);
            } catch (SoapFault $e) {
                $results[] = $e->getMessage();
            }
        }
        echo "$name: ", implode(' | ', array_unique($results)), "\n";
    }

    ob_start();
    $server->handle(envelope($version, '<head><v {ref}="#b"/><v {ref}="#a"/></head>', '<v {ref}="#a"/><v {ref}="#c"/>', '<m {id}="a">A</m><m {id}="b">B</m><m {id}="c">C</m>'));
    ob_end_clean();
    echo "server: ", json_encode($decoded), "\n";
}
?>
--EXPECT--
SOAP 1.1
forwards and backwards: ["C","A","B","A"]
nested: {"w":{"w":"C"}}
cyclic: {"w":{"w":null}}
duplicate: ["B","first"]
duplicate in the element: {"w":"inner"}
duplicate deeper but earlier: "inner"
other kind of id: ["B","right"]
only the other kind of id: SoapClient::__call(): Encoding: Unresolved reference '#a'
missing: SoapClient::__call(): Encoding: Unresolved reference '#a'
empty: "empty"
numeric: ["01","1"]
entities: ["AB","A"]
whitespace: ["spaces","A"]
server: {"header":[{"v":["B","A"]}],"parameters":["A","C"]}
SOAP 1.2
forwards and backwards: ["C","A","B","A"]
nested: {"w":{"w":"C"}}
cyclic: {"w":{"w":null}}
duplicate: ["B","first"]
duplicate in the element: {"w":"inner"}
duplicate deeper but earlier: "inner"
other kind of id: ["B","right"]
only the other kind of id: SoapClient::__call(): Encoding: Unresolved reference '#a'
missing: SoapClient::__call(): Encoding: Unresolved reference '#a'
empty: "empty"
numeric: ["01","1"]
entities: ["AB","A"]
whitespace: ["spaces","A"]
server: {"header":[{"v":["B","A"]}],"parameters":["A","C"]}
