--TEST--
Hash: SHA-1 and SHA-2 for all lengths around several blocks, in one call and in parts
--FILE--
<?php
$data = '';
for ($i = 0; $i < 40; $i++) {
    $data .= md5("block $i", true);
}

/* The expected values were made with OpenSSL. */
foreach (['sha1', 'sha224', 'sha256', 'sha384', 'sha512/224', 'sha512/256', 'sha512'] as $algo) {
    $all = hash_init('md5');
    for ($length = 0; $length <= strlen($data); $length++) {
        $input = substr($data, 0, $length);
        $digest = hash($algo, $input);
        hash_update($all, $digest);

        /* Parts of odd sizes also put the blocks at every alignment. */
        $context = hash_init($algo);
        foreach (str_split($input, 1 + $length % 203) as $part) {
            hash_update($context, $part);
        }
        $copy = unserialize(serialize($context));
        if (hash_final($context) !== $digest || hash_final($copy) !== $digest) {
            echo "$algo in parts differs at length $length\n";
        }
        if ($algo === 'sha1' && sha1($input) !== $digest) {
            echo "sha1() differs at length $length\n";
        }
    }
    echo "$algo: ", hash_final($all), "\n";
}
?>
--EXPECT--
sha1: d54cfdffc99f12b3e0c4a920f6584e95
sha224: 4f26c4ac9721df8c4c2fb255e0d62404
sha256: 936a037be709a4cf949b09373886aa55
sha384: 5c043bb35771d0af12170a4973abc1f2
sha512/224: c52e6e1a3c580466e31916f9016dad1d
sha512/256: 6c181f24c5bfe0c2c71d32dd1c325276
sha512: 23ae7cae35646f65f0383aa13388e2dd
