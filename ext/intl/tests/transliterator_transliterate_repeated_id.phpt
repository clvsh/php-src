--TEST--
transliterator_transliterate() gives the same results if an ID is used again
--EXTENSIONS--
intl
--INI--
intl.error_level=0
intl.use_exceptions=0
--FILE--
<?php

/* More IDs than transliterator_transliterate() keeps, some of them differ only in case or space */
$ids = ['Any-Latin', 'any-latin', 'Any-Latin; Latin-ASCII', 'Any-Latin; Latin-ASCII; Lower()', 'Latin-ASCII', 'Latin-ASCII ',
    'NFD; [:Nonspacing Mark:] Remove; NFC', 'Any-Latin; Latin-ASCII; [\u0080-\u7fff] remove', 'Upper', 'Lower', 'Title', 'tr-Upper',
    'Any-Hex', 'Hex-Any', 'Null', 'Greek-Latin', 'Cyrillic-Latin', 'Hiragana-Katakana', 'Fullwidth-Halfwidth', '[aeiou] Upper',
    'Latin-ASCII' . str_repeat('; Null', 60)];
$strings = ['', 'abc istanbul', "Où est passé l'été ?", 'Привет, Γειά', 'ひらがな 日本', '\u0041', str_repeat('é ', 200)];

foreach ([1, 2] as $round) {
    foreach ($ids as $i => $id) {
        $transliterator = Transliterator::create($id);
        foreach ($strings as $string) {
            for ($n = 0; $n < 2; $n++) {
                if (transliterator_transliterate($id, $string) !== $transliterator->transliterate($string)) {
                    echo "Different result for '$id' and '$string'\n";
                }
            }
        }
        /* The other default locale must not matter */
        Locale::setDefault($i % 2 ? 'tr_TR' : 'en_US');
    }
}

echo "== Start and end ==\n";
var_dump(transliterator_transliterate('Upper', 'abcdef', 2, 4), transliterator_transliterate('Upper', 'abcdef'));
try {
    transliterator_transliterate('Upper', 'abcdef', 4, 2);
} catch (ValueError $e) {
    echo $e->getMessage(), "\n";
}
var_dump(transliterator_transliterate('Upper', 'abcdef', 7), intl_get_error_message());

echo "== Errors do not stay ==\n";
var_dump(transliterator_transliterate('Upper', "a\xFF"), intl_get_error_message());
var_dump(transliterator_transliterate('Upper', 'a'), intl_get_error_code());

echo "== Unknown IDs ==\n";
for ($n = 0; $n < 2; $n++) {
    var_dump(transliterator_transliterate('No-Such-ID', 'a'));
}
var_dump(@transliterator_transliterate("Upper\0", 'a'), transliterator_transliterate('Upper', 'a'));

echo "== Objects ==\n";
$transliterator = Transliterator::create('Upper');
var_dump($transliterator->id, (clone $transliterator)->transliterate('a'));
unset($transliterator);
var_dump(transliterator_transliterate('Upper', 'a'));

?>
--EXPECTF--
== Start and end ==
string(6) "abCDef"
string(6) "ABCDEF"
transliterator_transliterate(): Argument #3 ($start) must be less than or equal to argument #4 ($end)
bool(false)
string(158) "transliterator_transliterate(): Neither "start" nor the "end" arguments can exceed the number of UTF-16 code units (in this case, 6): U_ILLEGAL_ARGUMENT_ERROR"
== Errors do not stay ==
bool(false)
string(98) "transliterator_transliterate(): String conversion of string to UTF-16 failed: U_INVALID_CHAR_FOUND"
string(1) "A"
int(0)
== Unknown IDs ==

Warning: transliterator_transliterate(): Could not create transliterator with ID "No-Such-ID" (transliterator_transliterate(): unable to open ICU transliterator with id "No-Such-ID": U_INVALID_ID) in %s on line %d
bool(false)

Warning: transliterator_transliterate(): Could not create transliterator with ID "No-Such-ID" (transliterator_transliterate(): unable to open ICU transliterator with id "No-Such-ID": U_INVALID_ID) in %s on line %d
bool(false)
bool(false)
string(1) "A"
== Objects ==
string(5) "Upper"
string(1) "A"
string(1) "A"
