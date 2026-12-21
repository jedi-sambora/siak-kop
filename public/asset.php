<?php

$files = array(
    '/fa/css/all.min.css' => array('fontawesome/css/all.min.css', 'text/css; charset=utf-8'),
    '/fa/webfonts/fa-solid-900.woff2' => array('fontawesome/webfonts/fa-solid-900.woff2', 'font/woff2'),
    '/kendo/js/jquery.min.js' => array('jqe1115/jquery-3.6.4.min.js', 'text/javascript; charset=utf-8'),
    '/kendo/js/kendo.web.min.js' => array('kendoui/js/kendo.web.min.js', 'text/javascript; charset=utf-8'),
    '/kendo/styles/kendo.common.min.css' => array('kendoui/styles/kendo.common.min.css', 'text/css; charset=utf-8'),
    '/kendo/styles/kendo.default.min.css' => array('kendoui/styles/kendo.default.min.css', 'text/css; charset=utf-8'),
    '/kendo/styles/fonts/glyphs/WebComponentsIcons.ttf' => array('kendoui/styles/fonts/glyphs/WebComponentsIcons.ttf', 'font/ttf'),
    '/kendo/styles/fonts/glyphs/WebComponentsIcons.woff' => array('kendoui/styles/fonts/glyphs/WebComponentsIcons.woff', 'font/woff')
);
$key = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '';
if (!isset($files[$key])) {
    http_response_code(404);
    exit;
}
list($file, $type) = $files[$key];
header('Content-Type: ' . $type);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
readfile(dirname(__DIR__, 2) . '/library/' . $file);
