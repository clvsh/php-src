--TEST--
SOAP references are resolved in the right document if user code makes another call while decoding
--EXTENSIONS--
soap
--FILE--
<?php
class TestSoapClient extends SoapClient {
    public function __construct(private string $response) {
        parent::__construct(null, ['location' => 'test://', 'uri' => 'urn:test', 'classmap' => ['Struct' => Item::class]]);
    }

    public function __doRequest(string $request, string $location, string $action, int $version, bool $oneWay = false, ?string $uriParserClass = null): ?string {
        return $this->response;
    }
}

class Item {
    public static ?Closure $callback;
    public array $values = [];

    /* Runs for each property while the rest of the response is still to be decoded */
    public function __set(string $name, mixed $value): void {
        $this->values[] = $value;
        if (self::$callback && count($this->values) % 3 === 2) {
            (self::$callback)();
        }
    }
}

function response(string $value, int $count): string {
    $refs = $targets = '';
    for ($i = 0; $i < $count; $i++) {
        $refs .= "<v$i href=\"#id$i\"/>";
        $targets .= "<m id=\"id$i\">$value$i</m>";
    }
    return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" xmlns:e="http://schemas.xmlsoap.org/soap/encoding/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . "<s:Body><test><return xsi:type=\"e:Struct\">$refs</return></test>$targets</s:Body></s:Envelope>";
}

function run(string $name, string $response, ?Closure $callback = null): void {
    Item::$callback = $callback;
    try {
        $result = implode(' ', (new TestSoapClient($response))->test()->values);
    } catch (Exception $e) {
        $result = get_class($e) . ': ' . $e->getMessage();
    }
    echo "$name: $result\n";
}

function nested(string $response): Closure {
    return function () use ($response) {
        $callback = Item::$callback;
        run('  nested', $response);
        Item::$callback = $callback;
    };
}

run('nested call with the same ids', response('outer', 8), nested(response('inner', 5)));
run('nested call fails', response('outer', 8), nested(str_replace('id="id4"', '', response('inner', 5))));
run('callback throws', response('outer', 8), fn() => throw new Exception('thrown while decoding'));

/* Two responses that are decoded in turns */
$fibers = [];
foreach (['first', 'second'] as $value) {
    $fibers[] = $fiber = new Fiber(fn() => run($value, response($value, 8), fn() => Fiber::suspend()));
    $fiber->start();
}
while ($fibers = array_filter($fibers, fn($fiber) => !$fiber->isTerminated())) {
    foreach ($fibers as $fiber) {
        $fiber->resume();
    }
}

run('afterwards', response('value', 8));
?>
--EXPECT--
  nested: inner0 inner1 inner2 inner3 inner4
  nested: inner0 inner1 inner2 inner3 inner4
  nested: inner0 inner1 inner2 inner3 inner4
nested call with the same ids: outer0 outer1 outer2 outer3 outer4 outer5 outer6 outer7
  nested: SoapFault: SoapClient::__call(): Encoding: Unresolved reference '#id4'
  nested: SoapFault: SoapClient::__call(): Encoding: Unresolved reference '#id4'
  nested: SoapFault: SoapClient::__call(): Encoding: Unresolved reference '#id4'
nested call fails: outer0 outer1 outer2 outer3 outer4 outer5 outer6 outer7
callback throws: Exception: thrown while decoding
first: first0 first1 first2 first3 first4 first5 first6 first7
second: second0 second1 second2 second3 second4 second5 second6 second7
afterwards: value0 value1 value2 value3 value4 value5 value6 value7
