--TEST--
Locale::acceptFromHttp() gives the same results in the first and in later calls
--EXTENSIONS--
intl
--FILE--
<?php

$locales = ResourceBundle::getLocales('');

/* The first locale is a special case: ICU's matcher also returns it if nothing matches */
var_dump(Locale::acceptFromHttp('xx') === false);
var_dump(Locale::acceptFromHttp($locales[0]) === $locales[0]);

$headers = ['*', '', ',', 'none', 'xx, yy;q=0.5', 'en', 'en-US,en;q=0.9', 'fr-CH, fr;q=0.9, en;q=0.8, de;q=0.7, *;q=0.5',
    'zh-CN,zh;q=0.9,en;q=0.8', 'zh-TW', 'xx, ' . $locales[0] . ';q=0.5', $locales[0] . ';q=0', 'en;q=0, de', 'en;q=2', 'en;q=x',
    'x-private', 'i-klingon', 'sr-Latn-RS', 'de-DE-1996', 'en_US', 'EN-us', "de\0fr", 'root', 'und', 'iw', 'no', 'es-419',
    str_repeat('fr;q=0.1,', 100) . 'de'];
foreach ($locales as $i => $locale) {
    if ($i % 25 === 0) {
        $headers[] = strtr($locale, '_', '-');
    }
}

foreach ($headers as $header) {
    /* A list of locales is always passed to ICU, even if it is the list which is used by default */
    $expected = [Locale::acceptFromHttp($header, $locales), intl_get_error_code(), intl_get_error_message()];
    for ($i = 0; $i < 2; $i++) {
        $result = [Locale::acceptFromHttp($header), intl_get_error_code(), intl_get_error_message()];
        if ($result !== $expected) {
            echo 'Different result for ', json_encode($header), ': ', json_encode([$expected, $result]), "\n";
        }
    }
}

echo "== After an error and after a call with a list ==\n";
var_dump(Locale::acceptFromHttp(str_repeat('a', 200)), intl_get_error_message());
var_dump(Locale::acceptFromHttp('da, en-gb;q=0.8', ['en', 'fr']), Locale::acceptFromHttp('da, en-gb;q=0.8'), intl_get_error_message());

?>
--EXPECT--
bool(true)
bool(true)
== After an error and after a call with a list ==
bool(false)
string(74) "Locale::acceptFromHttp(): locale string too long: U_ILLEGAL_ARGUMENT_ERROR"
string(2) "en"
string(2) "da"
string(12) "U_ZERO_ERROR"
