--TEST--
Changes to SSL_CERT_FILE, SSL_CERT_DIR and capath are seen by the next connection of the same process
--EXTENSIONS--
openssl
--SKIPIF--
<?php
if (!function_exists("proc_open")) die("skip no proc_open");
if (PHP_OS_FAMILY === 'Windows') die("skip Windows has its own certificate store");
if (str_contains(OPENSSL_VERSION_TEXT, 'LibreSSL')) die("skip LibreSSL ignores the environment");
?>
--FILE--
<?php
$certFile = __DIR__ . DIRECTORY_SEPARATOR . 'stream_default_ca_changes.pem.tmp';
$dir = __DIR__ . DIRECTORY_SEPARATOR . 'stream_default_ca_changes.tmp';

$serverCode = <<<'CODE'
    $serverCtx = stream_context_create(['ssl' => ['local_cert' => '%s']]);
    $server = stream_socket_server('tls://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND|STREAM_SERVER_LISTEN, $serverCtx);
    phpt_notify_server_start($server);

    while (($client = @stream_socket_accept($server, 30)) === false || fgets($client) !== "quit\n");
CODE;
$serverCode = sprintf($serverCode, $certFile);

$peerName = 'stream_default_ca_changes';
$clientCode = <<<'CODE'
    $dir = '%s';
    $right = "$dir/right.pem";
    $other = "$dir/other.pem";
    $hash = openssl_x509_parse(file_get_contents($right))['hash'];
    $link = "$dir/certs/$hash.0";

    $connect = function (array $options, string $message = "\n"): bool {
        $ctx = stream_context_create(['ssl' => $options + ['peer_name' => '%s']]);
        $client = @stream_socket_client('tls://{{ ADDR }}', $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $ctx);
        return $client && fwrite($client, $message);
    };
    $check = function (string $label, array $options = []) use ($connect) {
        echo $label, ':';
        for ($i = 0; $i < 3; $i++) {
            echo $connect($options) ? ' ok' : ' refused';
        }
        echo "\n";
    };

    echo "== default file and directory\n";
    putenv("SSL_CERT_DIR=$dir/certs");
    putenv("SSL_CERT_FILE=$right");
    $check('right file');
    putenv("SSL_CERT_FILE=$other");
    $check('other file');
    symlink($right, $link);
    $check('other file, right CA in the directory');
    unlink($link);
    $check('other file, right CA removed from the directory');
    putenv("SSL_CERT_FILE=$dir/current.pem");
    symlink($right, "$dir/current.pem");
    $check('symlink to the right file');
    unlink("$dir/current.pem");
    symlink($other, "$dir/current.pem");
    $check('symlink to the other file');
    putenv("SSL_CERT_FILE=$right");
    $check('right file');
    $check('right file, but cafile is set', ['cafile' => $other]);
    putenv("SSL_CERT_FILE=");
    $check('empty name');

    echo "== cafile and capath\n";
    $options = ['cafile' => $other, 'capath' => "$dir/certs"];
    $check('other file', $options);
    copy($right, "$dir/target.pem");
    symlink("$dir/target.pem", $link);
    $check('right CA in the directory', $options);
    copy($other, "$dir/target.pem");
    $check('target of the symlink overwritten', $options);
    copy($right, "$dir/target.pem");
    $check('right CA in the directory', $options);
    unlink($link);
    $check('right CA removed from the directory', $options);

    $connect(['verify_peer' => false, 'verify_peer_name' => false], "quit\n");
CODE;
$clientCode = sprintf($clientCode, $dir, $peerName);

mkdir($dir);
mkdir("$dir/certs");
include 'CertificateGenerator.inc';
$certificateGenerator = new CertificateGenerator(true);
$certificateGenerator->saveNewCertAndKey('other', "$dir/other.pem", "$dir/other-key.pem");
$certificateGenerator = new CertificateGenerator();
$certificateGenerator->saveCaCert("$dir/right.pem");
$certificateGenerator->saveNewCertAsFileWithKey($peerName, $certFile);

include 'ServerClientTestCase.inc';
ServerClientTestCase::getInstance()->run($clientCode, $serverCode);
?>
--CLEAN--
<?php
$dir = __DIR__ . DIRECTORY_SEPARATOR . 'stream_default_ca_changes.tmp';
@unlink(__DIR__ . DIRECTORY_SEPARATOR . 'stream_default_ca_changes.pem.tmp');
foreach (array_merge(glob("$dir/certs/*"), glob("$dir/*.pem")) as $file) {
    @unlink($file);
}
@unlink("$dir/current.pem");
@rmdir("$dir/certs");
@rmdir($dir);
?>
--EXPECT--
== default file and directory
right file: ok ok ok
other file: refused refused refused
other file, right CA in the directory: ok ok ok
other file, right CA removed from the directory: refused refused refused
symlink to the right file: ok ok ok
symlink to the other file: refused refused refused
right file: ok ok ok
right file, but cafile is set: refused refused refused
empty name: refused refused refused
== cafile and capath
other file: refused refused refused
right CA in the directory: ok ok ok
target of the symlink overwritten: refused refused refused
right CA in the directory: ok ok ok
right CA removed from the directory: refused refused refused
