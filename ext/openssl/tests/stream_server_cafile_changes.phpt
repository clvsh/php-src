--TEST--
Changes to the cafile are seen by the next connection that a server accepts
--EXTENSIONS--
openssl
--SKIPIF--
<?php
if (!function_exists("proc_open")) die("skip no proc_open");
if (PHP_OS_FAMILY === 'Windows') die("skip parsed CA files are not cached on Windows");
?>
--FILE--
<?php
$prefix = __DIR__ . DIRECTORY_SEPARATOR . 'stream_server_cafile_changes';

$serverCode = <<<'CODE'
    $prefix = '%s';
    $right = file_get_contents("$prefix-right.pem.tmp");
    $other = file_get_contents("$prefix-other.pem.tmp");
    $server = stream_socket_server('tcp://127.0.0.1:0');
    phpt_notify_server_start($server);

    foreach ([$right, $right, $other, $other, $other . $right, '', $right, null] as $contents) {
        if ($contents === null) {
            unlink("$prefix-ca.pem.tmp");
        } else {
            file_put_contents("$prefix-ca.pem.tmp", $contents);
        }
        foreach ([[], ['SNI_server_certs' => ['sni.example' => "$prefix.pem.tmp"]]] as $sni) {
            $client = stream_socket_accept($server, 30);
            stream_context_set_options($client, ['ssl' => $sni + [
                'local_cert' => "$prefix.pem.tmp",
                'verify_peer' => true,
                'verify_peer_name' => false,
                'cafile' => "$prefix-ca.pem.tmp",
            ]]);
            $accepted = @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
            phpt_notify(message: $accepted ? 'accepted' : 'refused');
            fclose($client);
        }
    }
CODE;
$serverCode = sprintf($serverCode, $prefix);

$clientCode = <<<'CODE'
    foreach (['right CA', 'right CA', 'other CA', 'other CA', 'both CAs', 'empty', 'right CA', 'deleted'] as $label) {
        echo $label, ':';
        for ($i = 0; $i < 2; $i++) {
            $client = @stream_socket_client('tls://{{ ADDR }}', $errno, $errstr, 30, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => [
                'local_cert' => '%s.pem.tmp',
                'peer_name' => 'sni.example',
                'verify_peer' => false,
                'verify_peer_name' => false,
            ]]));
            echo ' ', trim(phpt_wait());
        }
        echo "\n";
    }
CODE;
$clientCode = sprintf($clientCode, $prefix);

include 'CertificateGenerator.inc';
$certificateGenerator = new CertificateGenerator(true);
$certificateGenerator->saveNewCertAndKey('other', "$prefix-other.pem.tmp", "$prefix-key.pem.tmp");
$certificateGenerator = new CertificateGenerator();
$certificateGenerator->saveCaCert("$prefix-right.pem.tmp");
$certificateGenerator->saveNewCertAsFileWithKey('sni.example', "$prefix.pem.tmp");

include 'ServerClientTestCase.inc';
ServerClientTestCase::getInstance()->run($clientCode, $serverCode);
?>
--CLEAN--
<?php
foreach (['', '-ca', '-right', '-other', '-key'] as $name) {
    @unlink(__DIR__ . DIRECTORY_SEPARATOR . "stream_server_cafile_changes$name.pem.tmp");
}
?>
--EXPECT--
right CA: accepted accepted
right CA: accepted accepted
other CA: refused refused
other CA: refused refused
both CAs: accepted accepted
empty: refused refused
right CA: accepted accepted
deleted: refused refused
