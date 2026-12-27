--TEST--
mb_trim(), mb_ltrim() and mb_rtrim() with the default characters
--EXTENSIONS--
mbstring
--FILE--
<?php

mb_internal_encoding('UTF-8');

function show(string $label, string $string, string $encoding = 'UTF-8'): void {
    $results = [];
    foreach (['mb_trim', 'mb_ltrim', 'mb_rtrim'] as $function) {
        /* The first call may check the string and mark it as valid UTF-8, the second one then uses the mark */
        $copy = substr($string . 'x', 0, -1);
        $result = $function($copy, null, $encoding);
        if ($result !== $function($copy, null, $encoding) || $copy !== $string) {
            echo "$label: $function() is not stable\n";
        }
        $results[] = '"' . bin2hex($result) . '"';
    }
    echo "$label: ", implode(' ', $results), "\n";
}

echo "== Which characters are trimmed ==\n";
foreach (['UTF-8', 'UTF-16LE'] as $encoding) {
    $a = mb_convert_encoding('a', $encoding, 'UTF-8');
    $trimmed = [];
    for ($c = 0; $c <= 0x10FFFF; $c += $c < 0xFFFF ? 1 : 0x3FFF) {
        if ($c >= 0xD800 && $c <= 0xDFFF) {
            continue;
        }
        $char = mb_chr($c, 'UTF-8');
        if ($encoding !== 'UTF-8') {
            $char = mb_convert_encoding($char, $encoding, 'UTF-8');
        }
        $s = $char . $a . $char;
        $result = [mb_trim($s, null, $encoding), mb_ltrim($s, null, $encoding), mb_rtrim($s, null, $encoding)];
        if ($result === [$a, $a . $char, $char . $a]) {
            $trimmed[] = sprintf('%04X', $c);
        } elseif ($result !== [$s, $s, $s]) {
            printf("Unexpected result for U+%04X\n", $c);
        }
    }
    echo $encoding, ': ', implode(' ', $trimmed), "\n";
}

echo "== Valid UTF-8 ==\n";
show('empty', '');
show('nothing to trim', 'é a é');
show('one character', 'é');
show('one trim character', "\u{3000}");
show('only trim characters', " \0\u{85}\u{3000}\u{2003}\n");
show('zero bytes', "\0\0a\0b\0\0");
show('mixed lengths', "\u{3000} \u{A0}日本\u{A0} \u{3000}語\u{2028}\t\u{85}");
show('zero width space, BOM', "\u{200B}a\u{FEFF}");
show('4 byte characters', " \u{1F600} \u{1F600} ");
show('same last byte as U+3000', "\u{3000}\u{1000}\u{3000}");

echo "== Invalid UTF-8 ==\n";
show('continuation byte first', "\x80 a ");
show('continuation bytes only', "\x80\x80");
show('continuation byte last', " a \x80");
show('cut off U+3000 last', " a \xE3\x80");
show('lead byte last', " a \xC2");
show('overlong space', "\xC0\xA0a\xC0\xA0");
show('invalid byte in the middle', " a\xFFb ");
show('nothing to trim', "a\xFFb");

echo "== Other encodings ==\n";
show('SJIS', "\x81\x40\x82\xA0\x81\x40", 'SJIS');
show('ISO-8859-1', "\xA0\x85a\xE9\x85 ", 'ISO-8859-1');
show('UTF-16BE', "\x30\x00\x00\x61\x20\x03", 'UTF-16BE');
show('UTF-8-Mobile#DOCOMO', "\u{3000}a\u{A0}", 'UTF-8-Mobile#DOCOMO');

echo "== The result does not share a mark with later changes ==\n";
$s = str_repeat("\u{3000}é ", 3);
$copy = $s;
$result = mb_trim($s);
$result .= "\xFF";
var_dump(mb_check_encoding($result), mb_check_encoding($s), $copy === "\u{3000}é \u{3000}é \u{3000}é ");
$same = mb_trim($s, '');
$same[0] = "\xFF";
var_dump(mb_check_encoding($same), mb_check_encoding($s));

echo "== Strings which are not created at run time ==\n";
var_dump(mb_trim("\u{3000}é\u{3000}") === 'é', mb_trim('é') === 'é', mb_trim(' a ') === 'a', mb_trim(' ') === '');
var_dump(mb_trim(12.5), mb_trim(' ' . 7));

?>
--EXPECT--
== Which characters are trimmed ==
UTF-8: 0000 0009 000A 000B 000C 000D 0020 0085 00A0 1680 180E 2000 2001 2002 2003 2004 2005 2006 2007 2008 2009 200A 2028 2029 202F 205F 3000
UTF-16LE: 0000 0009 000A 000B 000C 000D 0020 0085 00A0 1680 180E 2000 2001 2002 2003 2004 2005 2006 2007 2008 2009 200A 2028 2029 202F 205F 3000
== Valid UTF-8 ==
empty: "" "" ""
nothing to trim: "c3a9206120c3a9" "c3a9206120c3a9" "c3a9206120c3a9"
one character: "c3a9" "c3a9" "c3a9"
one trim character: "" "" ""
only trim characters: "" "" ""
zero bytes: "610062" "6100620000" "0000610062"
mixed lengths: "e697a5e69cacc2a020e38080e8aa9e" "e697a5e69cacc2a020e38080e8aa9ee280a809c285" "e3808020c2a0e697a5e69cacc2a020e38080e8aa9e"
zero width space, BOM: "e2808b61efbbbf" "e2808b61efbbbf" "e2808b61efbbbf"
4 byte characters: "f09f988020f09f9880" "f09f988020f09f988020" "20f09f988020f09f9880"
same last byte as U+3000: "e18080" "e18080e38080" "e38080e18080"
== Invalid UTF-8 ==
continuation byte first: "3f2061" "80206120" "3f2061"
continuation bytes only: "8080" "8080" "8080"
continuation byte last: "61203f" "61203f" "20612080"
cut off U+3000 last: "61203f" "61203f" "206120e380"
lead byte last: "61203f" "61203f" "206120c2"
overlong space: "c0a061c0a0" "c0a061c0a0" "c0a061c0a0"
invalid byte in the middle: "613f62" "613f6220" "20613f62"
nothing to trim: "61ff62" "61ff62" "61ff62"
== Other encodings ==
SJIS: "82a0" "82a08140" "814082a0"
ISO-8859-1: "61e9" "61e98520" "a08561e9"
UTF-16BE: "0061" "00612003" "30000061"
UTF-8-Mobile#DOCOMO: "61" "61c2a0" "e3808061"
== The result does not share a mark with later changes ==
bool(false)
bool(true)
bool(true)
bool(false)
bool(true)
== Strings which are not created at run time ==
bool(true)
bool(true)
bool(true)
bool(true)
string(4) "12.5"
string(1) "7"
