<?php
require_once __DIR__ . '/includes/app_bootstrap.php';

$supported_languages = [
    'en' => 'English',
    'sw' => 'Kiswahili',
    'es' => 'Espanol',
    'ko' => '한국어',
    'zh' => '中文',
];

if (isset($_GET['lang']) && array_key_exists($_GET['lang'], $supported_languages)) {
    $_SESSION['lang'] = $_GET['lang'];
}

$lang_code = $_SESSION['lang'] ?? 'en';
if (!array_key_exists($lang_code, $supported_languages)) {
    $lang_code = 'en';
    $_SESSION['lang'] = $lang_code;
}

$fallback_lang = include __DIR__ . '/lang/en.php';
$lang_file = __DIR__ . "/lang/{$lang_code}.php";
$selected_lang = file_exists($lang_file) ? include $lang_file : [];

if (!is_array($fallback_lang)) {
    $fallback_lang = [];
}

if (!is_array($selected_lang)) {
    $selected_lang = [];
}

$lang = array_merge($fallback_lang, $selected_lang);

if (!function_exists('__')) {
    function __(string $key, ?string $fallback = null): string
    {
        global $lang;

        if (isset($lang[$key]) && $lang[$key] !== '') {
            return (string) $lang[$key];
        }

        return $fallback ?? $key;
    }
}
