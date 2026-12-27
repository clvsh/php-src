--TEST--
Changes to the cafile are seen by the next connection of the same process
--EXTENSIONS--
openssl
--SKIPIF--
<?php
if (!function_exists("proc_open")) die("skip no proc_open");
if (PHP_OS_FAMILY === 'Windows') die("skip parsed CA files are not cached on Windows");
?>
--FILE--
<?php
$certFile = __DIR__ . DIRECTORY_SEPARATOR . 'stream_cafile_changes.pem.tmp';
$cacertFile = __DIR__ . DIRECTORY_SEPARATOR . 'stream_cafile_changes-ca.pem.tmp';
$rightFile = __DIR__ . DIRECTORY_SEPARATOR . 'stream_cafile_changes-right.pem.tmp';
$otherFile = __DIR__ . DIRECTORY_SEPARATOR . 'stream_cafile_changes-other.pem.tmp';

$serverCode = <<<'CODE'
    $serverCtx = stream_context_create(['ssl' => ['local_cert' => '%s']]);
    $server = stream_socket_server('tls://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND|STREAM_SERVER_LISTEN, $serverCtx);
    phpt_notify_server_start($server);

    while (($client = @stream_socket_accept($server, 30)) === false || fgets($client) !== "quit\n");
CODE;
$serverCode = sprintf($serverCode, $certFile);

$peerName = 'stream_cafile_changes';
$clientCode = <<<'CODE'
    $file = '%s';
    $right = file_get_contents('%s');
    $other = file_get_contents('%s');
    $size = max(strlen($right), strlen($other)) + 1;

    $connect = function (array $options, string $message = "\n"): bool {
        $ctx = stream_context_create(['ssl' => $options + ['peer_name' => '%s']]);
        $client = @stream_socket_client('tls://{{ ADDR }}', $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $ctx);
        return $client && fwrite($client, $message);
    };
    $check = function (string $label) use ($connect, $file) {
        echo $label, ':';
        for ($i = 0; $i < 3; $i++) {
            echo $connect(['cafile' => $file]) ? ' ok' : ' refused';
        }
        echo "\n";
    };

    file_put_contents($file, $right);
    $check('right CA');
    file_put_contents($file, $other);
    $check('replaced by another CA');
    file_put_contents($file, $other . $right);
    $check('right CA added');
    file_put_contents($file, $other);
    $check('right CA removed');
    file_put_contents("$file.new", $right);
    rename("$file.new", $file);
    $check('right CA renamed over it');
    file_put_contents($file, substr($right, 0, 500));
    $check('truncated');
    file_put_contents($file, '');
    $check('empty');
    file_put_contents($file, $right);
    $check('right CA');
    unlink($file);
    $check('deleted');

    $wrong = 0;
    for ($i = 0; $i < 50; $i++) {
        file_put_contents($file, str_pad($i %% 2 ? $right : $other, $size, "\n"));
        touch($file, 1000000000);
        $wrong += $connect(['cafile' => $file]) !== (bool) ($i %% 2);
    }
    echo "wrong results after changes that keep size and mtime: $wrong\n";

    /* OpenSSL stops reading here */
    file_put_contents($file, "$other\0\n$right");
    $check('right CA after a line that starts with a NUL byte');
    file_put_contents($file, str_repeat("# comment\n", 200000) . $right);
    $check('large file');
    file_put_contents($file, str_repeat("# comment\n", 200000) . $other);
    $check('large file with another CA');

    /* The error in the certificate has to be part of the warning every time */
    $der = base64_decode(preg_replace('/-----.*-----/', '', $right));
    $der = str_replace("\x30\x03\x01\x01\xff", "\x30\x03\x01\x05\xff", $der, $count);
    file_put_contents($file, "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n");
    $warnings = ['', '', ''];
    foreach ($warnings as $i => $_) {
        set_error_handler(function ($errno, $message) use (&$warnings, $i) { $warnings[$i] .= $message; });
        $connect(['cafile' => $file]);
        restore_error_handler();
    }
    echo "CA with $count broken extension: ", count(array_unique($warnings)), " different warning(s)\n";

    /* More files than are kept */
    $result = '';
    for ($i = 0; $i < 40; $i++) {
        $n = $i %% 20;
        file_put_contents("$file.$n", $n %% 3 ? $right : $other);
        $result .= $connect(['cafile' => "$file.$n"]) ? '1' : '0';
    }
    echo $result, "\n";
    for ($i = 0; $i < 20; $i++) {
        unlink("$file.$i");
    }

    $connect(['verify_peer' => false, 'verify_peer_name' => false], "quit\n");
CODE;
$clientCode = sprintf($clientCode, $cacertFile, $rightFile, $otherFile, $peerName);

include 'CertificateGenerator.inc';
$certificateGenerator = new CertificateGenerator(true);
$certificateGenerator->saveNewCertAndKey('other', $otherFile, "$otherFile.key");
$certificateGenerator = new CertificateGenerator();
$certificateGenerator->saveCaCert($rightFile);
$certificateGenerator->saveNewCertAsFileWithKey($peerName, $certFile);

include 'ServerClientTestCase.inc';
ServerClientTestCase::getInstance()->run($clientCode, $serverCode);
?>
--CLEAN--
<?php
foreach (['', '-ca', '-right', '-other'] as $name) {
    @unlink(__DIR__ . DIRECTORY_SEPARATOR . "stream_cafile_changes$name.pem.tmp");
}
@unlink(__DIR__ . DIRECTORY_SEPARATOR . 'stream_cafile_changes-other.pem.tmp.key');
foreach (glob(__DIR__ . DIRECTORY_SEPARATOR . 'stream_cafile_changes-ca.pem.tmp.*') as $file) {
    @unlink($file);
}
?>
--EXPECT--
right CA: ok ok ok
replaced by another CA: refused refused refused
right CA added: ok ok ok
right CA removed: refused refused refused
right CA renamed over it: ok ok ok
truncated: refused refused refused
empty: refused refused refused
right CA: ok ok ok
deleted: refused refused refused
wrong results after changes that keep size and mtime: 0
right CA after a line that starts with a NUL byte: refused refused refused
large file: ok ok ok
large file with another CA: refused refused refused
CA with 1 broken extension: 1 different warning(s)
0110110110110110110101101101101101101101
