<?php

require_once dirname(__FILE__).'/../IO/TTF.php';

$options = getopt("f:");

function usage() {
    fprintf(STDERR, "Usage: php ttfrebuild.php -f <ttf_file> > <output_file>\n");
    fprintf(STDERR, "ex) php ttfrebuild.php -f input.ttf > output.ttf\n");
}

if ((isset($options['f']) === false) || (($options['f'] !== "-") && is_readable($options['f']) === false)) {
    usage();
    exit(1);
}

$filename = $options['f'];
if ($filename === "-") {
    $filename = "php://stdin";
}
$ttfdata = file_get_contents($filename);

$ttf = new IO_TTF();
try {
    $ttf->parse($ttfdata);
    $out = $ttf->build();
} catch (Exception $e) {
    fprintf(STDERR, "%s\n", $e->getMessage());
    exit(1);
}
echo $out;
