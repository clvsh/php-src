--TEST--
TCP_NODELAY is set for TLS clients unless the tcp_nodelay context option is false
--EXTENSIONS--
openssl
sockets
--SKIPIF--
<?php
if (!function_exists("proc_open")) die("skip no proc_open");
?>
--FILE--
<?php
$certFile = __DIR__ . DIRECTORY_SEPARATOR . 'stream_client_tcp_nodelay.pem.tmp';

$serverCode = <<<'CODE'
    $serverCtx = stream_context_create(['ssl' => ['local_cert' => '%s']]);
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND|STREAM_SERVER_LISTEN, $serverCtx);
    phpt_notify_server_start($server);

    for ($i = 0; $i < 10; $i++) {
        $client = stream_socket_accept($server, 30);
        if (fread($client, 1) === 'p') {
            continue;
        }
        fwrite($client, 'x');
        stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
        fgets($client);
    }
CODE;
$serverCode = sprintf($serverCode, $certFile);

$clientCode = <<<'CODE'
    /* The socket can only be imported while TLS is not active */
    $connect = function (?array $options, bool $crypto = true): array {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]
            + ($options === null ? [] : ['socket' => $options]));
        $client = stream_socket_client('tcp://{{ ADDR }}', $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $ctx);
        $socket = socket_import_stream($client);
        $nodelay = fn() => socket_get_option($socket, SOL_TCP, TCP_NODELAY) ? 'on' : 'off';
        $result = [$nodelay()];
        if ($crypto) {
            fwrite($client, 's');
            fread($client, 1);
            $result[] = stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) ? 'TLS' : 'failed';
            $result[] = $nodelay();
            fwrite($client, "\n");
        } else {
            fwrite($client, 'p');
        }
        return $result;
    };

    echo 'no option: ', implode(' ', $connect(null)), "\n";
    echo 'other option: ', implode(' ', $connect(['backlog' => 5])), "\n";
    foreach ([true, 1, false, 0, null] as $value) {
        echo 'tcp_nodelay=', json_encode($value), ': ', implode(' ', $connect(['tcp_nodelay' => $value])), "\n";
    }
    echo 'without TLS: ', implode(' ', $connect(null, false)), "\n";
    echo 'without TLS, tcp_nodelay=true: ', implode(' ', $connect(['tcp_nodelay' => true], false)), "\n";
    echo 'no option: ', implode(' ', $connect(null)), "\n";
CODE;

include 'CertificateGenerator.inc';
$certificateGenerator = new CertificateGenerator();
$certificateGenerator->saveNewCertAsFileWithKey('stream_client_tcp_nodelay', $certFile);

include 'ServerClientTestCase.inc';
ServerClientTestCase::getInstance()->run($clientCode, $serverCode);
?>
--CLEAN--
<?php
@unlink(__DIR__ . DIRECTORY_SEPARATOR . 'stream_client_tcp_nodelay.pem.tmp');
?>
--EXPECT--
no option: off TLS on
other option: off TLS on
tcp_nodelay=true: on TLS on
tcp_nodelay=1: on TLS on
tcp_nodelay=false: off TLS off
tcp_nodelay=0: off TLS off
tcp_nodelay=null: off TLS off
without TLS: off
without TLS, tcp_nodelay=true: on
no option: off TLS on
