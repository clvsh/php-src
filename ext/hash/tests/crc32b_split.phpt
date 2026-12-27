--TEST--
Hash: crc32b gives the same result for every length and every way of feeding the data
--FILE--
<?php
function reference(string $data): string
{
    /* Only values that fit into 32-bit integers; the upper half of 64-bit integers is ignored. */
    $crc = -1;
    for ($i = 0; $i < strlen($data); $i++) {
        $crc ^= ord($data[$i]);
        for ($bit = 0; $bit < 8; $bit++) {
            $crc = (($crc >> 1) & 0x7fffffff) ^ ($crc & 1 ? -0x12477ce0 /* 0xedb88320 */ : 0);
        }
    }
    return bin2hex(pack('N', ~$crc));
}

$data = '';
for ($i = 0; $i < 10; $i++) {
    $data .= md5("block $i", true);
}

$file = __DIR__ . '/crc32b_split.tmp';
for ($length = 0; $length <= strlen($data); $length++) {
    $input = substr($data, 0, $length);
    $expected = reference($input);
    if (hash('crc32b', $input) !== $expected) {
        echo "hash() differs at length $length\n";
    }

    file_put_contents($file, $input);
    if (hash_file('crc32b', $file) !== $expected) {
        echo "hash_file() differs at length $length\n";
    }

    for ($split = 0; $split <= $length; $split++) {
        $context = hash_init('crc32b');
        hash_update($context, substr($input, 0, $split));
        $copy = hash_copy($context);
        $restored = unserialize(serialize($context));
        foreach (['update' => $context, 'copy' => $copy, 'unserialize' => $restored] as $name => $ctx) {
            hash_update($ctx, substr($input, $split));
            if (hash_final($ctx) !== $expected) {
                echo "$name differs at length $length, split $split\n";
            }
        }
    }
}

echo "done\n";
?>
--CLEAN--
<?php
@unlink(__DIR__ . '/crc32b_split.tmp');
?>
--EXPECT--
done
